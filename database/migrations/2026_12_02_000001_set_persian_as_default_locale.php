<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_locales')->where('is_default', true)->update(['is_default' => false]);

        DB::table('platform_locales')->updateOrInsert(
            ['code' => 'fa'],
            [
                'native_name' => 'فارسی',
                'english_name' => 'Persian',
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 0,
                'updated_at' => now(),
                'created_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)'),
            ]
        );
    }

    public function down(): void
    {
        DB::table('platform_locales')->where('code', 'fa')->update(['is_default' => false]);
        DB::table('platform_locales')->where('code', 'en')->update(['is_default' => true]);
    }
};
