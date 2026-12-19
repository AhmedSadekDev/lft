<?php

namespace Tests\Unit;

use App\Exports\FinancialPositionExport;
use Tests\TestCase;

class FinancialPositionExportTest extends TestCase
{
    public function test_excel_export_includes_usd_balances_and_totals(): void
    {
        $companies = collect([
            [
                'name' => 'شركة دولار',
                'email' => 'usd@example.com',
                'phone' => '0100',
                'balance' => 1000.5,
                'balance_usd' => 250.25,
            ],
            [
                'name' => 'شركة جنيه',
                'email' => 'egp@example.com',
                'phone' => '0101',
                'balance' => 50,
                'balance_usd' => 0,
            ],
        ]);

        $export = new FinancialPositionExport($companies, '2026-12-19', 1050.5, 250.25);

        $this->assertSame(
            ['#', 'اسم الشركة', 'البريد الإلكتروني', 'الهاتف', 'مستحق ج.م', 'مستحق $'],
            $export->headings()
        );

        $rows = $export->collection()->values();

        $this->assertSame('1,000.50', $rows[0][4]);
        $this->assertSame('250.25', $rows[0][5]);
        $this->assertSame('50.00', $rows[1][4]);
        $this->assertSame('0.00', $rows[1][5]);
        $this->assertSame('الإجمالي', $rows[2][1]);
        $this->assertSame('1,050.50', $rows[2][4]);
        $this->assertSame('250.25', $rows[2][5]);
    }
}
