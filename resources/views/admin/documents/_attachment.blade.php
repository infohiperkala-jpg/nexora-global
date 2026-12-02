<div class="archive-attachment"><form class="archive-form" method="post" enctype="multipart/form-data" action="{{ route('admin.documents.store') }}">@csrf
<input type="hidden" name="documentable_type" value="{{ $entityType }}"><input type="hidden" name="documentable_id" value="{{ $entityId }}">
<label>عنوان سند<input name="title" maxlength="190" required></label>
<label>پوشه<select name="folder_id"><option value="">بدون پوشه / ریشه پرونده</option>@foreach(($folders ?? collect()) as $folder)<option value="{{ $folder->id }}">{{ $folder->parent ? $folder->parent->name.' / ' : '' }}{{ $folder->name }}</option>@endforeach</select></label>
<label>دسته‌بندی<input name="category" value="general" maxlength="60" required></label>
<label>سطح دسترسی<select name="visibility"><option value="private">خصوصی / فقط کارکنان</option><option value="customer_shared">قابل مشاهده برای مشتری</option></select></label>
<label>تاریخ سند<input type="date" name="document_date"></label>
<label>فایل<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"></label>
<button>پیوست سند</button></form>
@forelse(($attachedDocuments ?? collect()) as $doc)<div class="archive-file"><strong>{{ $doc->title }}</strong><span>{{ $doc->category }} · {{ $doc->original_name }} · {{ $doc->visibility }}</span><a href="{{ route('admin.documents.download', $doc->id) }}">دریافت امن</a></div>@empty<p class="archive-hint">سندی به این پرونده پیوست نشده است.</p>@endforelse</div>