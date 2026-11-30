<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_locales', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('native_name', 100);
            $table->string('english_name', 100);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_currencies', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 3)->unique();
            $table->string('name', 100);
            $table->string('symbol', 12)->nullable();
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->decimal('manual_rate_to_base', 24, 12)->nullable();
            $table->string('rate_source', 30)->default('manual');
            $table->timestamp('rate_updated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });
    }


        DB::table('platform_locales')->insert([
            'code' => 'en',
            'native_name' => 'English',
            'english_name' => 'English',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('platform_currencies')->insert([
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
            'decimal_places' => 2,
            'manual_rate_to_base' => '1.000000000000',
            'rate_source' => 'base',
            'rate_updated_at' => now(),
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

    public function down(): void
    {
        Schema::dropIfExists('platform_currencies');
        Schema::dropIfExists('platform_locales');
    }
};
