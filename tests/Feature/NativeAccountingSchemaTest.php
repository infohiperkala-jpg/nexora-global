<?php

declare(strict_types=1);

namespace Tests\\Feature;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

class NativeAccountingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_accounting_tables_are_available_and_hierarchical(): void
    {
        $year = DB::table('accounting_fiscal_years')->insertGetId([
            'code' => 'FY-2026', 'name' => 'Fiscal year 2026',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $period = DB::table('accounting_periods')->insertGetId([
            'fiscal_year_id' => $year, 'code' => '2026-12', 'name' => 'December 2026',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $parent = DB::table('accounting_accounts')->insertGetId([
            'code' => '1', 'name' => 'Assets', 'account_class' => 'asset',
            'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => 0,
            'is_system' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $child = DB::table('accounting_accounts')->insertGetId([
            'parent_id' => $parent, 'code' => '101', 'name' => 'Cash',
            'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 2,
            'allows_posting' => 1, 'is_system' => 0, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertDatabaseHas('accounting_periods', ['id' => $period, 'fiscal_year_id' => $year]);
        $this->assertDatabaseHas('accounting_accounts', ['id' => $child, 'parent_id' => $parent]);
    }
}
