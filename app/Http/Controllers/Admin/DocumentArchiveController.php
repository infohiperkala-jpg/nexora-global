<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Documents\DocumentEntityResolver;
use App\Models\DocumentFolder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentArchiveController extends Controller
{
    public function index(Request $request): View
    {
        $query = Document::query()->with('uploader')->latest();
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($builder) => $builder->where('title', 'like', $term)->orWhere('original_name', 'like', $term));
        }
        if ($request->filled('documentable_type')) $query->where('documentable_type', $request->string('documentable_type')->toString());
        if ($request->filled('category')) $query->where('category', $request->string('category')->toString());
        return view('admin.documents.index', ['documents' => $query->paginate(40)->withQueryString()]);
    }

    public function store(Request $request, DocumentEntityResolver $resolver): RedirectResponse
    {
        $data = $request->validate([
            'documentable_type' => ['required', 'string', 'in:customer,order,return_request,support_ticket,credit_application,credit_contract,credit_transaction,payment_attempt,vendor_profile,vendor_withdrawal,accounting_journal,supplier_invoice_payment'],
            'documentable_id' => ['required', 'integer', 'min:1'],
            'folder_id' => ['nullable', 'integer', 'exists:document_folders,id'],
            'title' => ['required', 'string', 'max:190'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document_date' => ['nullable', 'date'],
            'visibility' => ['required', 'in:private,customer_shared'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);

        $entity = $resolver->resolve($data['documentable_type'], (int) $data['documentable_id']);
        if (! empty($data['folder_id'])) {
            $folder = DocumentFolder::query()->findOrFail($data['folder_id']);
            abort_unless(($folder->owner_user_id === null ? null : (int) $folder->owner_user_id) === $entity['owner_user_id'], 422, 'Folder owner does not match the record owner.');
        }
        $file = $request->file('file');
        $path = $file->store('documents/'.date('Y/m'), 'local');
        abort_unless($path, 500, 'Document storage failed.');

        try {
            Document::query()->create([
                'folder_id' => $data['folder_id'] ?? null,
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

    public function createCustomerFolder(Request $request, User $customer): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:500'], 'parent_id' => ['nullable', 'integer', 'exists:document_folders,id']]);
        if (! empty($data['parent_id'])) {
            $parent = DocumentFolder::query()->findOrFail($data['parent_id']);
            abort_unless((int) $parent->owner_user_id === (int) $customer->id, 422, 'Parent folder belongs to another customer.');
        }
        DocumentFolder::query()->create(['owner_user_id' => $customer->id, 'parent_id' => $data['parent_id'] ?? null, 'created_by' => $request->user()->id, 'name' => $data['name'], 'description' => $data['description'] ?? null, 'access_scope' => 'private']);
        return back()->with('status', 'Digital archive folder created.');
    }

    public function customerDownload(Request $request, Document $document, DocumentEntityResolver $resolver): StreamedResponse
    {
        abort_unless($document->visibility === 'customer_shared', 404);
        $entity = $resolver->resolve($document->documentable_type, (int) $document->documentable_id);
        abort_unless((int) $entity['owner_user_id'] === (int) $request->user()->id, 403);
        abort_unless($document->storage_disk === 'local' && Storage::disk('local')->exists($document->storage_path), 404);
        return Storage::disk('local')->download($document->storage_path, $document->original_name, ['Content-Type' => $document->mime_type, 'X-Content-Type-Options' => 'nosniff']);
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
