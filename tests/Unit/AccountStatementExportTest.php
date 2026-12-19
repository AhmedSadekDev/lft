<?php

namespace Tests\Unit;

use App\Exports\AccountStatementExport;
use App\Models\Company;
use Carbon\Carbon;
use Tests\TestCase;

class AccountStatementExportTest extends TestCase
{
    public function test_combined_excel_remaining_covers_partially_paid_invoices(): void
    {
        $company = new Company(['name' => 'تيفاني']);
        $transactions = collect([
            [
                'date' => Carbon::parse('2026-12-01'),
                'type' => 'invoice',
                'type_label' => 'فاتورة',
                'booking_number' => 'B-1',
                'invoice_number' => 'INV-1',
                'currency' => 'ج.م',
                'total_egp' => 1000.00,
                'total_usd' => 0.0,
                'remaining_egp' => 1000.00,
                'remaining_usd' => 0.0,
                'payment_settled_at' => null,
                'notes' => '',
            ],
            [
                'date' => Carbon::parse('2026-12-02'),
                'type' => 'invoice',
                'type_label' => 'فاتورة',
                'booking_number' => 'B-2',
                'invoice_number' => 'INV-2',
                'currency' => 'ج.م',
                'total_egp' => 500.00,
                'total_usd' => 0.0,
                'remaining_egp' => 137.00,
                'remaining_usd' => 0.0,
                'payment_settled_at' => Carbon::parse('2026-12-16'),
                'notes' => '',
            ],
            [
                'date' => Carbon::parse('2026-12-16'),
                'type' => 'payment',
                'type_label' => 'سداد',
                'booking_number' => '',
                'invoice_number' => 'INV-2',
                'currency' => 'ج.م',
                'total_egp' => -363.00,
                'total_usd' => 0.0,
                'remaining_egp' => 0,
                'remaining_usd' => 0,
                'payment_settled_at' => Carbon::parse('2026-12-16'),
                'notes' => 'سداد',
            ],
        ]);

        $export = new AccountStatementExport(
            $company,
            '2026-01-01',
            '2026-12-19',
            ['EGP' => 0, 'USD' => 0],
            ['EGP' => 1500, 'USD' => 0],
            ['EGP' => 363, 'USD' => 0],
            ['EGP' => 1137, 'USD' => 0],
            collect(),
            collect(),
            $transactions,
            'combined'
        );

        $sheet = $export->sheets()[0];

        $this->assertSame(
            ['التاريخ', 'رقم الطلب', 'رقم الفاتورة', 'نوع العملية', 'العملة', 'ج.م', '$', 'متبقي ج.م', 'متبقي $', 'عناية', 'رقم الشهادة', 'تاريخ السداد', 'ملاحظات'],
            $sheet->headings()
        );

        $rows = $sheet->collection()->values();
        $this->assertSame('1,000.00', $rows[2][7]);
        $this->assertSame('', $rows[2][11]);
        $this->assertSame('137.00', $rows[3][7]);
        $this->assertSame('2026-12-16', $rows[3][11]);
        $this->assertSame('', $rows[4][7]);

        $footer = $rows->first(fn ($row) => is_string($row[0] ?? null) && str_starts_with($row[0], 'الحساب النهائي'));
        $this->assertNotNull($footer);
        $this->assertSame('1,137.00', $footer[5]);
        $this->assertSame('1,137.00', $footer[7]);
        $this->assertSame('0.00', $footer[8]);
    }
}
