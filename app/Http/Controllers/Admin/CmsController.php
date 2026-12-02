<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CmsBanner;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CmsController extends Controller
{
    public function index(): View
    {
        return view('admin.cms.index', [
            'pages' => CmsPage::with('translations')->orderBy('sort_order')->paginate(20),
            'banners' => CmsBanner::with('translations')->orderBy('placement')->orderBy('sort_order')->paginate(20, ['*'], 'banners_page'),
            'menus' => CmsMenuItem::orderBy('menu_location')->orderBy('sort_order')->paginate(30, ['*'], 'menus_page'),
        ]);
    }

    public function storePage(Request $request): RedirectResponse
    {
        $data = $this->pageData($request);
        DB::transaction(function () use ($request, $data): void {
            $page = CmsPage::create([
                'slug' => Str::slug($data['slug']),
                'status' => $data['status'],
                'show_in_footer' => $request->boolean('show_in_footer'),
                'sort_order' => $data['sort_order'],
                'created_by' => $request->user()->id,
            ]);
            $page->translations()->create($this->translationData($data));
            $this->audit($request, 'cms.page.created', $page);
        });
        return back()->with('status', 'صفحه ایجاد شد.');
    }

    public function updatePage(Request $request, CmsPage $page): RedirectResponse
    {
        $data = $this->pageData($request, $page);
        DB::transaction(function () use ($request, $page, $data): void {
            $page->update([
                'status' => $data['status'],
                'show_in_footer' => $request->boolean('show_in_footer'),
                'sort_order' => $data['sort_order'],
            ]);
            $page->translations()->updateOrCreate(
                ['locale' => $data['locale']],
                $this->translationData($data)
            );
            $this->audit($request, 'cms.page.updated', $page);
        });
        return back()->with('status', 'صفحه و ترجمه آن ذخیره شد.');
    }

    public function storeBanner(Request $request): RedirectResponse
    {
        $data = $this->bannerData($request);
        DB::transaction(function () use ($request, $data): void {
            $banner = CmsBanner::create(collect($data)->only(['placement','image_path','target_url','status','sort_order'])->all());
            $banner->translations()->create(collect($data)->only(['locale','title','subtitle','button_label'])->all());
            $this->audit($request, 'cms.banner.created', $banner);
        });
        return back()->with('status', 'بنر ایجاد شد.');
    }

    public function updateBanner(Request $request, CmsBanner $banner): RedirectResponse
    {
        $data = $this->bannerData($request);
        DB::transaction(function () use ($request, $banner, $data): void {
            $banner->update(collect($data)->only(['placement','image_path','target_url','status','sort_order'])->all());
            $banner->translations()->updateOrCreate(
                ['locale' => $data['locale']],
                collect($data)->only(['title','subtitle','button_label'])->all()
            );
            $this->audit($request, 'cms.banner.updated', $banner);
        });
        return back()->with('status', 'بنر به‌روزرسانی شد.');
    }

    public function storeMenuItem(Request $request): RedirectResponse
    {
        $data = $this->menuData($request);
        $item = CmsMenuItem::create($data + ['is_active' => $request->boolean('is_active', true)]);
        $this->audit($request, 'cms.menu.created', $item);
        return back()->with('status', 'مورد منو ایجاد شد.');
    }

    public function updateMenuItem(Request $request, CmsMenuItem $menuItem): RedirectResponse
    {
        $data = $this->menuData($request, $menuItem);
        $menuItem->update($data + ['is_active' => $request->boolean('is_active')]);
        $this->audit($request, 'cms.menu.updated', $menuItem);
        return back()->with('status', 'مورد منو به‌روزرسانی شد.');
    }

    private function pageData(Request $request, ?CmsPage $page = null): array
    {
        $data = $request->validate([
            'slug' => ['required','string','max:190','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $page ? 'unique:cms_pages,slug,'.$page->id : 'unique:cms_pages,slug'],
            'status' => ['required','in:draft,published,archived'],
            'sort_order' => ['required','integer','min:0','max:100000'],
            'locale' => ['required','string','max:12','exists:platform_locales,code'],
            'title' => ['required','string','max:190'],
            'meta_title' => ['nullable','string','max:190'],
            'meta_description' => ['nullable','string','max:320'],
            'content_blocks_json' => ['nullable','string','max:30000'],
        ]);
        try {
            $blocks = json_decode($data['content_blocks_json'] ?? '[]', true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages(['content_blocks_json' => 'بلوک‌های محتوا باید JSON معتبر باشند.']);
        }
        if (!is_array($blocks) || count($blocks) > 80) {
            throw ValidationException::withMessages(['content_blocks_json' => 'یک آرایه شامل حداکثر ۸۰ بلوک ارائه کنید.']);
        }
        foreach ($blocks as $block) {
            if (!is_array($block) || !in_array($block['type'] ?? null, ['heading','paragraph','image','button'], true)) {
                throw ValidationException::withMessages(['content_blocks_json' => 'انواع مجاز بلوک: عنوان، پاراگراف، تصویر و دکمه هستند.']);
            }
            if (isset($block['text']) && (!is_string($block['text']) || mb_strlen($block['text']) > 5000)) {
                throw ValidationException::withMessages(['content_blocks_json' => 'متن بلوک نباید بیشتر از ۵۰۰۰ نویسه باشد.']);
            }
            if (isset($block['url']) && (!is_string($block['url']) || !$this->isSafePublicUrl($block['url']))) {
                throw ValidationException::withMessages(['content_blocks_json' => 'نشانی بلوک‌ها باید مسیر محلی یا نشانی HTTPS باشد.']);
            }
        }
        $data['content_blocks'] = $blocks;
        unset($data['content_blocks_json']);
        return $data;
    }

    private function translationData(array $data): array
    {
        return collect($data)->only(['locale','title','meta_title','meta_description','content_blocks'])->all();
    }

    private function bannerData(Request $request): array
    {
        $data = $request->validate([
            'placement' => ['required','alpha_dash:ascii','max:60'],
            'image_path' => ['nullable','string','max:500'],
            'target_url' => ['nullable','string','max:1000'],
            'status' => ['required','in:draft,active,inactive'],
            'sort_order' => ['required','integer','min:0','max:100000'],
            'locale' => ['required','string','max:12','exists:platform_locales,code'],
            'title' => ['nullable','string','max:190'],
            'subtitle' => ['nullable','string','max:320'],
            'button_label' => ['nullable','string','max:80'],
        ]);

        foreach (['image_path', 'target_url'] as $urlField) {
            if (! empty($data[$urlField]) && ! $this->isSafePublicUrl($data[$urlField])) {
                throw ValidationException::withMessages([$urlField => 'از مسیر محلی یا نشانی HTTPS استفاده کنید.']);
            }
        }

        return $data;
    }

    private function menuData(Request $request, ?CmsMenuItem $item = null): array
    {
        $data = $request->validate([
            'menu_location' => ['required','alpha_dash:ascii','max:60'],
            'parent_id' => ['nullable','integer','exists:cms_menu_items,id', $item ? 'not_in:'.$item->id : ''],
            'label' => ['required','string','max:120'],
            'url' => ['required','string','max:1000'],
            'locale' => ['nullable','string','max:12'],
            'sort_order' => ['required','integer','min:0','max:100000'],
        ]);

        if (! $this->isSafePublicUrl($data['url'])) {
            throw ValidationException::withMessages(['url' => 'از مسیر محلی یا نشانی HTTPS استفاده کنید.']);
        }

        return $data;
    }

    private function isSafePublicUrl(string $url): bool
    {
        return str_starts_with($url, 'https://')
            || (str_starts_with($url, '/') && ! str_starts_with($url, '//'));
    }

    private function audit(Request $request, string $action, object $subject): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'metadata' => [],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
