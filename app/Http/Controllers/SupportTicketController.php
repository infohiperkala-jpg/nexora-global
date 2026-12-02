<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.tickets.index', [
            'tickets' => $request->user()->tickets()->latest('updated_at')->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'category' => ['required', 'string', 'max:60'],
            'priority' => ['required', 'in:low,normal,high,urgent'],
            'message' => ['required', 'string', 'min:5', 'max:10000'],
        ]);

        $ticket = DB::transaction(function () use ($request, $data): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'ticket_number' => 'NX-TK-'.strtoupper(Str::random(10)),
                'user_id' => $request->user()->id,
                'subject' => $data['subject'],
                'category' => $data['category'],
                'priority' => $data['priority'],
                'status' => 'open',
                'last_reply_at' => now(),
            ]);
            $ticket->messages()->create(['sender_user_id' => $request->user()->id, 'body' => $data['message'], 'is_internal' => false]);
            return $ticket;
        }, 3);

        return redirect()->route('account.tickets.show', $ticket)->with('status', __('Support ticket created.'));
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 404);
        $ticket->load(['messages' => fn ($query) => $query->where('is_internal', false)->with('sender')->orderBy('created_at')]);
        $documents = DB::table('documents')->where('documentable_type', 'support_ticket')->where('documentable_id', $ticket->id)->where('visibility', 'customer_shared')->latest()->get();
        return view('account.tickets.show', compact('ticket', 'documents'));
    }

    public function attachDocument(Request $request, SupportTicket $ticket): RedirectResponse
    {
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);
        $file = $request->file('file');
        $path = $file->store('documents/support/'.date('Y/m'), 'local');
        abort_unless($path, 500, __('Document storage failed.'));
        try {
            Document::query()->create([
                'documentable_type' => 'support_ticket', 'documentable_id' => $ticket->id,
                'uploaded_by' => $request->user()->id, 'title' => $data['title'],
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'storage_disk' => 'local', 'storage_path' => $path,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'extension' => strtolower($file->getClientOriginalExtension()),
                'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                'category' => 'support', 'visibility' => 'customer_shared',
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        return back()->with('status', __('File attached to the support ticket.'));
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 404);
        abort_if(in_array($ticket->status, ['closed'], true), 422, __('This ticket is closed.'));
        $data = $request->validate(['message' => ['required', 'string', 'min:2', 'max:10000']]);
        DB::transaction(function () use ($request, $ticket, $data): void {
            $locked = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            abort_if($locked->status === 'closed', 422, __('This ticket is closed.'));
            $locked->messages()->create(['sender_user_id' => $request->user()->id, 'body' => $data['message'], 'is_internal' => false]);
            $locked->forceFill(['status' => 'open', 'last_reply_at' => now(), 'resolved_at' => null, 'closed_at' => null])->save();
        }, 3);
        return back()->with('status', __('Reply sent.'));
    }
}
