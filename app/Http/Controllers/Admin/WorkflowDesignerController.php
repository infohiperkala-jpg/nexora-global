<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStatus;
use App\Models\WorkflowTransition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkflowDesignerController extends Controller
{
    public function index(): View
    {
        return view('admin.workflows.index', [
            'workflows' => WorkflowDefinition::query()->with(['statuses', 'transitions.fromStatus', 'transitions.toStatus'])->orderBy('name')->get(),
            'roles' => DB::table('roles')->orderBy('name')->get(),
        ]);
    }

    public function storeWorkflow(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/', 'unique:workflow_definitions,code'],
            'entity_type' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $workflow = DB::transaction(function () use ($request, $data): WorkflowDefinition {
            $workflow = WorkflowDefinition::query()->create($data + ['created_by' => $request->user()->id]);
            AuditLog::create([
                'actor_user_id' => $request->user()->id, 'action' => 'workflow.created',
                'subject_type' => WorkflowDefinition::class, 'subject_id' => $workflow->id,
                'metadata' => ['code' => $workflow->code, 'entity_type' => $workflow->entity_type],
                'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
            return $workflow;
        });

        return back()->with('status', 'گردش کار '.$workflow->name.' ایجاد شد. برای فعال‌سازی، وضعیت‌ها و انتقال‌ها را اضافه کنید.');
    }

    public function storeStatus(Request $request, WorkflowDefinition $workflow): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/', 'unique:workflow_statuses,code,NULL,id,workflow_definition_id,'.$workflow->id],
            'label' => ['required', 'string', 'max:120'],
            'color' => ['required', 'in:gray,blue,green,orange,red,purple,teal'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_initial' => ['nullable', 'boolean'],
            'is_terminal' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $workflow, $data): void {
            $locked = WorkflowDefinition::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();
            if (($data['is_initial'] ?? false) && $locked->instances()->exists()) {
                throw ValidationException::withMessages(['is_initial' => 'پس از ایجاد نمونه‌های گردش کار، وضعیت اولیه قابل تغییر نیست.']);
            }
            if ($data['is_initial'] ?? false) {
                WorkflowStatus::query()->where('workflow_definition_id', $locked->id)->update(['is_initial' => false]);
            }
            $status = $locked->statuses()->create($data + ['is_initial' => false, 'is_terminal' => false]);
            AuditLog::create([
                'actor_user_id' => $request->user()->id, 'action' => 'workflow.status.created',
                'subject_type' => WorkflowStatus::class, 'subject_id' => $status->id,
                'metadata' => ['workflow_id' => $locked->id, 'code' => $status->code],
                'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
        });

        return back()->with('status', 'وضعیت گردش کار ایجاد شد.');
    }

    public function storeTransition(Request $request, WorkflowDefinition $workflow): RedirectResponse
    {
        $data = $request->validate([
            'from_status_id' => ['required', 'integer', 'exists:workflow_statuses,id'],
            'to_status_id' => ['required', 'integer', 'different:from_status_id', 'exists:workflow_statuses,id'],
            'label' => ['nullable', 'string', 'max:120'],
            'allowed_role' => ['nullable', 'string', 'max:80', 'exists:roles,slug'],
            'requires_note' => ['nullable', 'boolean'],
        ]);

        $from = $workflow->statuses()->whereKey($data['from_status_id'])->exists();
        $to = $workflow->statuses()->whereKey($data['to_status_id'])->exists();
        if (! $from || ! $to) {
            throw ValidationException::withMessages(['from_status_id' => 'هر دو وضعیت باید متعلق به همین گردش کار باشند.']);
        }

        $transition = WorkflowTransition::query()->create($data + ['workflow_definition_id' => $workflow->id, 'requires_note' => false]);
        AuditLog::create([
            'actor_user_id' => $request->user()->id, 'action' => 'workflow.transition.created',
            'subject_type' => WorkflowTransition::class, 'subject_id' => $transition->id,
            'metadata' => ['workflow_id' => $workflow->id, 'from' => $data['from_status_id'], 'to' => $data['to_status_id']],
            'ip_address' => $request->ip(), 'created_at' => now(),
        ]);

        return back()->with('status', 'انتقال مجاز ایجاد شد.');
    }

    public function updateStatus(Request $request, WorkflowDefinition $workflow, WorkflowStatus $status): RedirectResponse
    {
        abort_unless((int) $status->workflow_definition_id === (int) $workflow->id, 404);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'color' => ['required', 'in:gray,blue,green,orange,red,purple,teal'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_terminal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $workflow, $status, $data): void {
            $locked = WorkflowDefinition::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();
            $lockedStatus = WorkflowStatus::query()->whereKey($status->id)->lockForUpdate()->firstOrFail();
            if (! ($data['is_active'] ?? false) && $locked->instances()->where('current_status_id', $lockedStatus->id)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'وضعیتی که در نمونه‌های فعال گردش کار استفاده می‌شود، قابل غیرفعال‌سازی نیست.']);
            }
            $lockedStatus->update([
                'label' => $data['label'],
                'color' => $data['color'],
                'sort_order' => $data['sort_order'],
                'is_terminal' => $data['is_terminal'] ?? false,
                'is_active' => $data['is_active'] ?? false,
            ]);
            AuditLog::create([
                'actor_user_id' => $request->user()->id, 'action' => 'workflow.status.updated',
                'subject_type' => WorkflowStatus::class, 'subject_id' => $lockedStatus->id,
                'metadata' => ['workflow_id' => $locked->id],
                'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
        });

        return back()->with('status', 'وضعیت گردش کار به‌روزرسانی شد.');
    }

    public function toggleTransition(Request $request, WorkflowDefinition $workflow, WorkflowTransition $transition): RedirectResponse
    {
        abort_unless((int) $transition->workflow_definition_id === (int) $workflow->id, 404);
        $transition->update(['is_active' => ! $transition->is_active]);
        AuditLog::create([
            'actor_user_id' => $request->user()->id, 'action' => 'workflow.transition.toggled',
            'subject_type' => WorkflowTransition::class, 'subject_id' => $transition->id,
            'metadata' => ['workflow_id' => $workflow->id, 'is_active' => $transition->is_active],
            'ip_address' => $request->ip(), 'created_at' => now(),
        ]);
        return back()->with('status', 'وضعیت دسترسی انتقال به‌روزرسانی شد.');
    }

    public function toggleWorkflow(Request $request, WorkflowDefinition $workflow): RedirectResponse
    {
        $workflow->update(['is_active' => ! $workflow->is_active]);
        AuditLog::create([
            'actor_user_id' => $request->user()->id, 'action' => 'workflow.toggled',
            'subject_type' => WorkflowDefinition::class, 'subject_id' => $workflow->id,
            'metadata' => ['is_active' => $workflow->is_active],
            'ip_address' => $request->ip(), 'created_at' => now(),
        ]);
        return back()->with('status', 'وضعیت دسترسی گردش کار به‌روزرسانی شد.');
    }
}
