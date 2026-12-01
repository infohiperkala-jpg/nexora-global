<div class="archive-attachment"><form class="archive-form" method="post" enctype="multipart/form-data" action="{{ route('admin.documents.store') }}">@csrf
<input type="hidden" name="documentable_type" value="{{ $entityType }}"><input type="hidden" name="documentable_id" value="{{ $entityId }}">
<label>Document title<input name="title" maxlength="190" required></label>
<label>Folder<select name="folder_id"><option value="">Unfiled / record root</option>@foreach(($folders ?? collect()) as $folder)<option value="{{ $folder->id }}">{{ $folder->parent ? $folder->parent->name.' / ' : '' }}{{ $folder->name }}</option>@endforeach</select></label>
<label>Category<input name="category" value="general" maxlength="60" required></label>
<label>Visibility<select name="visibility"><option value="private">Private / staff only</option><option value="customer_shared">Customer may view</option></select></label>
<label>Document date<input type="date" name="document_date"></label>
<label>File<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"></label>
<button>Attach document</button></form>
@forelse(($attachedDocuments ?? collect()) as $doc)<div class="archive-file"><strong>{{ $doc->title }}</strong><span>{{ $doc->category }} · {{ $doc->original_name }} · {{ $doc->visibility }}</span><a href="{{ route('admin.documents.download', $doc->id) }}">Secure download</a></div>@empty<p class="archive-hint">No documents attached to this record.</p>@endforelse</div>