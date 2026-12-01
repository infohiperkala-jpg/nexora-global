<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStatus;
use App\Models\WorkflowTransition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowEngine
{
    /**
     * Start a configured workflow for an application-owned entity.
     * The caller must authorize access to the underlying entity before calling.
     */
    public function start(string $workflowCode, string $entityType, int $entityId, ?int $actorId = null): WorkflowInstance
    {
        return DB::transaction(function () use ($workflowCode, $entityType, $entityId, $actorId): WorkflowInstance {
            $workflow = WorkflowDefinition::query()->where('code', $workflowCode)->where('entity_type', $entityType)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $existing = WorkflowInstance::query()->where('workflow_definition_id', $workflow->id)->where('entity_type', $entityType)->where('entity_id', $entityId)->first();
            if ($existing) {
                return $existing->load(['currentStatus', 'workflow']);
            }

            $initial = $workflow->statuses()->where('is_active', true)->where('is_initial', true)->first();
            if (! $initial) {
                throw ValidationException::withMessages(['workflow' => 'The workflow must have one active initial status before it can be started.']);
            }

            $instance = WorkflowInstance::query()->create([
                'workflow_definition_id' => $workflow->id,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'current_status_id' => $initial->id,
                'version' => 1,
                'started_by' => $actorId,
                'started_at' => now(),
                'completed_at' => $initial->is_terminal ? now() : null,
            ]);
            $instance->logs()->create([
                'from_status_id' => null,
                'to_status_id' => $initial->id,
                'actor_user_id' => $actorId,
                'transition_label' => 'workflow.started',
                'created_at' => now(),
            ]);

            return $instance->load(['currentStatus', 'workflow']);
        }, 3);
    }

    public function transition(WorkflowInstance $instance, int $targetStatusId, ?User $actor, ?string $note = null): WorkflowInstance
    {
        return DB::transaction(function () use ($instance, $targetStatusId, $actor, $note): WorkflowInstance {
            $locked = WorkflowInstance::query()->whereKey($instance->id)->lockForUpdate()->firstOrFail();
            if ($locked->completed_at) {
                throw ValidationException::withMessages(['status' => 'A completed workflow instance cannot be changed.']);
            }

            $target = WorkflowStatus::query()->whereKey($targetStatusId)
                ->where('workflow_definition_id', $locked->workflow_definition_id)
                ->where('is_active', true)->firstOrFail();

            $transition = WorkflowTransition::query()
                ->where('workflow_definition_id', $locked->workflow_definition_id)
                ->where('from_status_id', $locked->current_status_id)
                ->where('to_status_id', $target->id)
                ->where('is_active', true)
                ->first();

            if (! $transition) {
                throw ValidationException::withMessages(['status' => 'This status transition is not configured.']);
            }
            if ($transition->requires_note && trim((string) $note) === '') {
                throw ValidationException::withMessages(['note' => 'A note is required for this transition.']);
            }
            if ($transition->allowed_role) {
                if (! $actor || ! $actor->roles()->where('slug', $transition->allowed_role)->exists()) {
                    throw ValidationException::withMessages(['status' => 'Your role is not allowed to perform this transition.']);
                }
            }

            $fromId = $locked->current_status_id;
            $locked->update([
                'current_status_id' => $target->id,
                'version' => $locked->version + 1,
                'completed_at' => $target->is_terminal ? now() : null,
            ]);
            $locked->logs()->create([
                'from_status_id' => $fromId,
                'to_status_id' => $target->id,
                'actor_user_id' => $actor?->id,
                'transition_label' => $transition->label,
                'note' => $note,
                'created_at' => now(),
            ]);

            return $locked->fresh(['currentStatus', 'workflow']);
        }, 3);
    }
}
