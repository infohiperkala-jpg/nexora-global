<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cms_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 190)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('show_in_footer')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('cms_page_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('cms_pages')->cascadeOnDelete();
            $table->string('locale', 12);
            $table->string('title', 190);
            $table->string('meta_title', 190)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->json('content_blocks')->nullable();
            $table->timestamps();
            $table->unique(['page_id', 'locale']);
        });
        Schema::create('cms_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('placement', 60)->default('home.hero')->index();
            $table->string('image_path', 500)->nullable();
            $table->string('target_url', 1000)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
        Schema::create('cms_banner_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('banner_id')->constrained('cms_banners')->cascadeOnDelete();
            $table->string('locale', 12);
            $table->string('title', 190)->nullable();
            $table->string('subtitle', 320)->nullable();
            $table->string('button_label', 80)->nullable();
            $table->timestamps();
            $table->unique(['banner_id', 'locale']);
        });
        Schema::create('cms_menu_items', function (Blueprint $table): void {
            $table->id();
            $table->string('menu_location', 60)->default('header')->index();
            $table->foreignId('parent_id')->nullable()->constrained('cms_menu_items')->nullOnDelete();
            $table->string('label', 120);
            $table->string('url', 1000);
            $table->string('locale', 12)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['menu_location', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_menu_items');
        Schema::dropIfExists('cms_banner_translations');
        Schema::dropIfExists('cms_banners');
        Schema::dropIfExists('cms_page_translations');
        Schema::dropIfExists('cms_pages');
    }
};
