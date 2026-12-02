<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\CmsBanner;
use App\Models\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MediaLibraryController extends Controller
{
    public function index(Request $request): View
    {
        $query = MediaAsset::query()->latest();
        if ($request->filled('collection')) {
            $query->where('collection', $request->string('collection')->toString());
        }
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('original_name', 'like', $term)->orWhere('alt_text', 'like', $term));
        }

        return view('admin.media.index', [
            'assets' => $query->paginate(30)->withQueryString(),
            'collections' => MediaAsset::query()->select('collection')->distinct()->orderBy('collection')->pluck('collection'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'files' => ['required','array','min:1','max:12'],
            'files.*' => ['required','image','mimes:jpg,jpeg,png,webp,gif','max:5120'],
            'collection' => ['required','alpha_dash:ascii','max:60'],
            'alt_text' => ['nullable','string','max:190'],
        ]);

        $directory = public_path('uploads/media');
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('امکان ایجاد پوشه بارگذاری رسانه وجود نداشت.');
        }

        $stored = [];
        $createdIds = [];
        try {
            DB::transaction(function () use ($request, $data, $directory, &$stored): void {
                foreach ($request->file('files', []) as $file) {
                $mime = $file->getMimeType() ?: 'application/octet-stream';
                $extension = match ($mime) {
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                    default => throw new \RuntimeException('نوع تصویر پشتیبانی نمی‌شود.'),
                };
                $filename = (string) Str::uuid().'.'.$extension;
                $file->move($directory, $filename);
                $path = 'uploads/media/'.$filename;
                $stored[] = $path;
                $absolutePath = $directory.DIRECTORY_SEPARATOR.$filename;
                $dimensions = @getimagesize($absolutePath);

                $asset = MediaAsset::create([
                    'uploaded_by' => $request->user()->id,
                    'disk' => 'public',
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $mime,
                    'size_bytes' => (int) filesize($absolutePath),
                    'width' => $dimensions[0] ?? null,
                    'height' => $dimensions[1] ?? null,
                    'alt_text' => $data['alt_text'] ?? null,
                    'collection' => $data['collection'],
                    'sha256' => hash_file('sha256', $absolutePath),
                ]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($stored as $path) {
                $absolutePath = public_path($path);
                if (is_file($absolutePath)) @unlink($absolutePath);
            }
            throw $exception;
        }

        return back()->with('status', count($stored).' تصویر بارگذاری شد.');
    }

    public function update(Request $request, MediaAsset $media): RedirectResponse
    {
        $data = $request->validate([
            'alt_text' => ['nullable','string','max:190'],
            'collection' => ['required','alpha_dash:ascii','max:60'],
        ]);
        $media->update($data);

        return back()->with('status', 'جزئیات رسانه ذخیره شد.');
    }

    public function destroy(MediaAsset $media): RedirectResponse
    {
        abort_unless(str_starts_with($media->path, 'uploads/media/'), 404);

        $isReferenced = CmsBanner::query()->where('image_path', $media->path)->exists()
            || ProductImage::query()->where('path', $media->path)->exists()
            || DB::table('cms_page_translations')->where('content_blocks', 'like', '%'.$media->path.'%')->exists();

        if ($isReferenced) {
            return back()->withErrors(['media' => 'این فایل در فهرست محصولات یا محتوای مدیریت سایت استفاده شده و فعلاً قابل حذف نیست.']);
        }

        $path = public_path($media->path);
        DB::transaction(fn () => $media->delete());
        if (is_file($path)) @unlink($path);

        return back()->with('status', 'فایل رسانه حذف شد.');
    }
}
