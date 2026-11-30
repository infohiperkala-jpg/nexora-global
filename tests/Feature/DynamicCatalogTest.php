<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryAttributeDefinition;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DynamicCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_defined_attribute_filter_is_applied_to_public_catalog(): void
    {
        [$category, $store] = $this->createCatalogBase();

        CategoryAttributeDefinition::create([
            'category_id' => $category->id,
            'code' => 'color',
            'label' => 'Color',
            'field_type' => 'select',
            'options' => ['Black', 'White'],
            'is_filterable' => true,
            'is_visible' => true,
            'sort_order' => 1,
        ]);

        $black = $this->createProduct($store, $category, 'Black Shirt', ['color' => 'Black']);
        $white = $this->createProduct($store, $category, 'White Shirt', ['color' => 'White']);

        $response = $this->get(route('catalog.index', [
            'category' => $category->id,
            'attributes' => ['color' => 'Black'],
        ]));

        $response->assertOk();
        $response->assertSee($black->name);
        $response->assertDontSee($white->name);
        $response->assertSee('Color');
    }

    public function test_parent_category_filter_includes_products_from_child_categories(): void
    {
        [$parent, $store] = $this->createCatalogBase();
        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Shirts',
            'slug' => 'shirts',
            'status' => 'active',
            'sort_order' => 1,
        ]);

        $product = $this->createProduct($store, $child, 'Child Category Shirt', []);

        $this->get(route('catalog.index', ['category' => $parent->id]))
            ->assertOk()
            ->assertSee($product->name);
    }

    private function createCatalogBase(): array
    {
        $user = User::create([
            'name' => 'Catalog Vendor',
            'email' => 'catalog-vendor@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);

        $profile = VendorProfile::create([
            'user_id' => $user->id,
            'business_name' => 'Catalog Vendor Ltd',
            'verification_status' => 'approved',
        ]);

        $store = Store::create([
            'vendor_profile_id' => $profile->id,
            'name' => 'Catalog Store',
            'slug' => 'catalog-store',
            'status' => 'active',
        ]);

        $category = Category::create([
            'name' => 'Apparel',
            'slug' => 'apparel',
            'status' => 'active',
        ]);

        return [$category, $store];
    }

    private function createProduct(Store $store, Category $category, string $name, array $attributes): Product
    {
        $product = Product::create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'product_type' => 'physical',
            'condition' => 'new',
            'attributes' => $attributes,
            'stock_quantity' => 5,
            'track_inventory' => true,
            'status' => 'active',
            'visibility' => 'public',
            'published_at' => now(),
        ]);

        ProductPrice::create([
            'product_id' => $product->id,
            'currency_code' => 'USD',
            'amount' => 25.00,
            'is_default' => true,
        ]);

        return $product;
    }
}
