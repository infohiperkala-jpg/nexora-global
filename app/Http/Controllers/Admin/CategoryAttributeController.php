<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryAttributeDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryAttributeController extends Controller
{
    public function index(Category $category): View
    {
        return view('admin.categories.attributes', [
            'category' => $category,
            'definitions' => $category->attributeDefinitions()->get(),
        ]);
    }

    public function store(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);
        $category->attributeDefinitions()->create($data);

        return back()->with('status', 'Dynamic field added to category.');
    }

    public function update(Request $request, Category $category, CategoryAttributeDefinition $attribute): RedirectResponse
    {
        abort_unless((int) $attribute->category_id === (int) $category->id, 404);
        $data = $this->validated($request, $category, $attribute);
        $attribute->update($data);

        return back()->with('status', 'Dynamic field updated.');
    }

    public function destroy(Category $category, CategoryAttributeDefinition $attribute): RedirectResponse
    {
        abort_unless((int) $attribute->category_id === (int) $category->id, 404);
        $attribute->delete();

        return back()->with('status', 'Dynamic field deleted. Existing product values are retained as stored JSON.');
    }

    private function validated(Request $request, Category $category, ?CategoryAttributeDefinition $attribute = null): array
    {
        $uniqueCode = Rule::unique('category_attribute_definitions', 'code')->where('category_id', $category->id);
        if ($attribute) {
            $uniqueCode->ignore($attribute->id);
        }

        $validator = Validator::make($request->all(), [
            'code' => [
                'required', 'alpha_dash', 'max:80',
                $uniqueCode,
            ],
            'label' => ['required', 'string', 'max:160'],
            'field_type' => ['required', Rule::in(['text', 'number', 'select', 'multiselect', 'boolean'])],
            'options_text' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $data = $validator->validate();
        $options = collect(preg_split('/\r\n|\r|\n|,/', (string) ($data['options_text'] ?? '')))
            ->map(fn ($value) => trim($value))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (in_array($data['field_type'], ['select', 'multiselect'], true) && count($options) === 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'options_text' => 'Select fields require at least one option.',
            ]);
        }

        return [
            'code' => $data['code'],
            'label' => $data['label'],
            'field_type' => $data['field_type'],
            'options' => in_array($data['field_type'], ['select', 'multiselect'], true) ? $options : null,
            'is_required' => $request->boolean('is_required'),
            'is_filterable' => $request->boolean('is_filterable'),
            'is_visible' => $request->boolean('is_visible', true),
            'sort_order' => $data['sort_order'],
        ];
    }
}
