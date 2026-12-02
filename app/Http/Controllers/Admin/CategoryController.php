<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => Category::query()->with('parent')->orderBy('sort_order')->orderBy('name')->paginate(30),
            'parents' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Category::create([
            ...$data,
            'slug' => $this->uniqueSlug($data['name']),
        ]);

        return back()->with('status', 'دسته‌بندی ایجاد شد.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);
        $this->assertNoParentCycle($category, isset($data['parent_id']) ? (int) $data['parent_id'] : null);
        $category->update([
            ...$data,
            'slug' => $this->uniqueSlug($data['name'], $category->id),
        ]);

        return back()->with('status', 'دسته‌بندی به‌روزرسانی شد.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        abort_if($category->children()->exists(), 409, 'ابتدا دسته‌بندی‌های زیرمجموعه را جابه‌جا یا حذف کنید.');
        $category->delete();

        return back()->with('status', 'دسته‌بندی حذف شد. محصولات باقی می‌مانند اما بدون دسته‌بندی خواهند بود.');
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('status', 'active'))],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:active,inactive'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    private function assertNoParentCycle(Category $category, ?int $parentId): void
    {
        while ($parentId) {
            if ($parentId === $category->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A category cannot be nested under itself or one of its descendants.',
                ]);
            }

            $parentId = Category::query()->whereKey($parentId)->value('parent_id');
        }
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $counter = 2;

        while (Category::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
