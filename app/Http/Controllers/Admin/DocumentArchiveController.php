<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Documents\DocumentEntityResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentArchiveController extends Controller
{
    public function store(Request $request, DocumentEntityResolver $resolver): RedirectResponse
    {
        $data = $request->validate([
            'documentable_type' => ['required', 'string', 'in:customer,order,return_request,payment_attempt,vendor_profile,vendor_withdrawal,accounting_journal'],
            'documentable_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:190'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document_date' => ['nullable', 'date'],
            'visibility' => ['required', 'in:private,customer_shared'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);

        $entity = $resolver->resolve($data['documentable_type'], (int) $data['documentable_id']);
        $file = $request->file('file');
        $path = $file->store('documents/'.date('Y/m'), 'local');
        abort_unless($path, 500, 'Document storage failed.');

        try {
            Document::query()->create([
                'documentable_type' => $data['documentable_type'],
                'documentable_id' => $data['documentable_id'],
                'uploaded_by' => $request->user()->id,
                'title' => $data['title'],
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'storage_disk' => 'local',
                'storage_path' => $path,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'extension' => strtolower($file->getClientOriginalExtension()),
                'size_bytes' => (int) $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'category' => $data['category'],
                'description' => $data['description'] ?? null,
                'document_date' => $data['document_date'] ?? null,
                'visibility' => $data['visibility'],
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Document saved in the digital archive.');
    }

    public function download(Document $document): StreamedResponse
    {
        abort_unless($document->storage_disk === 'local' && Storage::disk('local')->exists($document->storage_path), 404);
        return Storage::disk('local')->download($document->storage_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Document $document): RedirectResponse
    {
        Storage::disk($document->storage_disk)->delete($document->storage_path);
        $document->delete();
        return back()->with('status', 'Document removed from the archive.');
    }
}
