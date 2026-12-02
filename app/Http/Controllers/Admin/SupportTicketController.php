<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function index(Request $request): View
    {
        $query = SupportTicket::query()->with('user', 'assignee')->latest('updated_at');
        if ($request->filled('status')) $query->where('status', $request->string('status')->toString());
        if ($request->filled('priority')) $query->where('priority', $request->string('priority')->toString());
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($builder) => $builder->where('ticket_number', 'like', $term)->orWhere('subject', 'like', $term)
                ->orWhereHas('user', fn ($user) => $user->where('email', 'like', $term)->orWhere('name', 'like', $term)));
        }
        return view('admin.tickets.index', ['tickets' => $query->paginate(30)->withQueryString()]);
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user', 'assignee', 'messages.sender']);
        $documents = DB::table('documents')->where('documentable_type', 'support_ticket')->where('documentable_id', $ticket->id)->latest()->get();
        return view('admin.tickets.show', compact('ticket', 'documents'));
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:10000'],
            'is_internal' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $ticket, $data): void {
            $locked = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $internal = (bool) ($data['is_internal'] ?? false);
            $locked->messages()->create(['sender_user_id' => $request->user()->id, 'body' => $data['message'], 'is_internal' => $internal]);
            $locked->forceFill([
                'status' => $internal ? $locked->status : 'waiting_customer',
                'assigned_to' => $locked->assigned_to ?: $request->user()->id,
                'last_reply_at' => now(),
            ])->save();
        }, 3);
        return back()->with('status', 'پاسخ تیکت ذخیره شد.');
    }

    public function updateStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:open,in_progress,waiting_customer,resolved,closed']]);
        $ticket->forceFill([
            'status' => $data['status'],
            'resolved_at' => $data['status'] === 'resolved' ? now() : null,
            'closed_at' => $data['status'] === 'closed' ? now() : null,
            'assigned_to' => $ticket->assigned_to ?: $request->user()->id,
        ])->save();
        return back()->with('status', 'وضعیت تیکت به‌روزرسانی شد.');
    }
}
