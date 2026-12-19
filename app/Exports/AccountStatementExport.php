<?php

namespace App\Exports;

use App\Models\Company;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Carbon\Carbon;

class AccountStatementExport implements WithMultipleSheets
{
    protected $company;
    protected $fromDate;
    protected $toDate;
    protected $carriedForwardBalance;
    protected $totalInvoices;
    protected $totalPayments;
    protected $finalBalance;
    protected $invoices;
    protected $payments;
    protected $transactions;
    protected $mode;

    public function __construct($company, $fromDate, $toDate, $carriedForwardBalance, $totalInvoices, $totalPayments, $finalBalance, $invoices, $payments, $transactions, string $mode = 'combined')
    {
        $this->company = $company;
        $this->fromDate = $fromDate;
        $this->toDate = $toDate;
        // Accept scalar (legacy) or ['EGP'=>x,'USD'=>y] pairs.
        $this->carriedForwardBalance = $carriedForwardBalance;
        $this->totalInvoices = $totalInvoices;
        $this->totalPayments = $totalPayments;
        $this->finalBalance = $finalBalance;
        $this->invoices = $invoices;
        $this->payments = $payments;
        $this->transactions = $transactions;
        $this->mode = $mode;
    }

    public function sheets(): array
    {
        $finalEgp = is_array($this->finalBalance) ? ($this->finalBalance['EGP'] ?? 0) : $this->finalBalance;

        return [
            new AccountStatementTransactionsSheet($this->company, $this->fromDate, $this->toDate, $this->transactions, $finalEgp, $this->mode),
            new AccountStatementSummarySheet($this->company, $this->fromDate, $this->toDate, $this->carriedForwardBalance, $this->totalInvoices, $this->totalPayments, $this->finalBalance, $this->mode),
        ];
    }
}

class AccountStatementTransactionsSheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle
{
    protected $company;
    protected $fromDate;
    protected $toDate;
    protected $transactions;
    protected $finalBalance;
    protected $mode;

    public function __construct($company, $fromDate, $toDate, $transactions, $finalBalance, string $mode = 'combined')
    {
        $this->company = $company;
        $this->fromDate = $fromDate;
        $this->toDate = $toDate;
        $this->transactions = $transactions;
        $this->finalBalance = $finalBalance;
        $this->mode = $mode;
    }

    public function collection()
    {
        $data = collect();
        $modeTitle = $this->mode === 'detailed' ? 'كشف حساب تفصيلي' : 'كشف حساب مجمّع';

        $data->push([
            $this->company->name,
            '',
            '',
            $modeTitle,
            '',
            '',
            '',
            '',
            '',
            '',
            "من {$this->fromDate} الى {$this->toDate}",
        ]);

        $data->push([
            '', '', '', '', '', '', '', '', '', '', '',
        ]);

        foreach ($this->transactions as $transaction) {
            $date = $transaction['date'] instanceof \Carbon\Carbon ? $transaction['date'] : \Carbon\Carbon::parse($transaction['date']);
            $settledAt = $transaction['payment_settled_at'] ?? null;
            if ($settledAt && ! ($settledAt instanceof \Carbon\Carbon)) {
                $settledAt = \Carbon\Carbon::parse($settledAt);
            }
            $egp = (float) ($transaction['total_egp'] ?? (($transaction['type'] ?? '') === 'payment' ? 0 : ($transaction['total'] ?? 0)));
            $usd = (float) ($transaction['total_usd'] ?? 0);

            $remainEgp = (float) ($transaction['remaining_egp'] ?? 0);
            $remainUsd = (float) ($transaction['remaining_usd'] ?? 0);
            $isInvoice = in_array($transaction['type'] ?? '', ['invoice', 'invoice_tax', 'invoice_receipt', 'invoice_additional'], true);

            $data->push([
                $date->format('Y-m-d'),
                $transaction['booking_number'] ?: '',
                $transaction['invoice_number'] ?: '',
                $transaction['type_label'] ?? '',
                $transaction['currency'] ?? '',
                $egp != 0.0 ? number_format($egp, 2) : '',
                $usd != 0.0 ? number_format($usd, 2) : '',
                $isInvoice ? number_format($remainEgp, 2) : '',
                $isInvoice ? number_format($remainUsd, 2) : '',
                $transaction['attention'] ?? '',
                $transaction['certificate_number'] ?? '',
                $settledAt ? $settledAt->format('Y-m-d') : '',
                $transaction['notes'] ?: '',
            ]);
        }

        if ($this->transactions->count() > 0) {
            $remainingEgp = (float) $this->transactions->sum(fn ($row) => (float) ($row['remaining_egp'] ?? 0));
            $remainingUsd = (float) $this->transactions->sum(fn ($row) => (float) ($row['remaining_usd'] ?? 0));

            $data->push([
                '', '', '', '', '', '', '', '', '', '', '', '', '',
            ]);

            $data->push([
                "الحساب النهائي يوم {$this->toDate}",
                '',
                '',
                '',
                '',
                number_format((float) $this->finalBalance, 2),
                '',
                number_format($remainingEgp, 2),
                number_format($remainingUsd, 2),
                '',
                '',
                '',
                'المتبقي على الفواتير غير المسددة/المسددة جزئياً',
            ]);

            $data->push([
                'الرصيد النهائي المستحق',
                '',
                '',
                '',
                '',
                number_format(abs($this->finalBalance), 2),
                '',
                '',
                '',
                '',
                '',
                '',
                '',
            ]);
        }

        return $data;
    }

    public function headings(): array
    {
        return [
            'التاريخ',
            'رقم الطلب',
            'رقم الفاتورة',
            'نوع العملية',
            'العملة',
            'ج.م',
            '$',
            'متبقي ج.م',
            'متبقي $',
            'عناية',
            'رقم الشهادة',
            'تاريخ السداد',
            'ملاحظات',
        ];
    }

    public function title(): string
    {
        return $this->mode === 'detailed' ? 'كشف تفصيلي' : 'كشف مجمّع';
    }
}

class AccountStatementSummarySheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle
{
    protected $company;
    protected $fromDate;
    protected $toDate;
    protected $carriedForwardBalance;
    protected $totalInvoices;
    protected $totalPayments;
    protected $finalBalance;
    protected $mode;

    public function __construct($company, $fromDate, $toDate, $carriedForwardBalance, $totalInvoices, $totalPayments, $finalBalance, string $mode = 'combined')
    {
        $this->company = $company;
        $this->fromDate = $fromDate;
        $this->toDate = $toDate;
        $this->carriedForwardBalance = $carriedForwardBalance;
        $this->totalInvoices = $totalInvoices;
        $this->totalPayments = $totalPayments;
        $this->finalBalance = $finalBalance;
        $this->mode = $mode;
    }

    public function collection()
    {
        $data = [
            ['معلومات الشركة', ''],
            ['الاسم', $this->company->name],
            ['البريد الإلكتروني', $this->company->email ?? '-'],
            ['الهاتف', $this->company->phone ?? '-'],
            ['نوع الكشف', $this->mode === 'detailed' ? 'تفصيلي (I / R / S)' : 'مجمّع'],
            ['', ''],
            ['ملخص الحساب', ''],
            ['من تاريخ', $this->fromDate],
            ['إلى تاريخ', $this->toDate],
        ];

        $pair = function ($value, string $key = 'EGP') {
            if (is_array($value)) {
                return (float) ($value[$key] ?? 0);
            }

            return $key === 'EGP' ? (float) $value : 0.0;
        };

        $data[] = ['الرصيد الافتتاحي ج.م', number_format((float) ($this->company->opening_balance ?? 0), 2)];
        $data[] = ['الرصيد الافتتاحي $', number_format((float) ($this->company->opening_balance_usd ?? 0), 2)];
        $data[] = ['الرصيد المرحّل ج.م', number_format($pair($this->carriedForwardBalance, 'EGP'), 2)];
        $data[] = ['الرصيد المرحّل $', number_format($pair($this->carriedForwardBalance, 'USD'), 2)];
        $data[] = ['إجمالي الفواتير ج.م', number_format($pair($this->totalInvoices, 'EGP'), 2)];
        $data[] = ['إجمالي الفواتير $', number_format($pair($this->totalInvoices, 'USD'), 2)];
        $data[] = ['إجمالي السداد ج.م', number_format($pair($this->totalPayments, 'EGP'), 2)];
        $data[] = ['إجمالي السداد $', number_format($pair($this->totalPayments, 'USD'), 2)];
        $data[] = ['الرصيد النهائي ج.م', number_format($pair($this->finalBalance, 'EGP'), 2)];
        $data[] = ['الرصيد النهائي $', number_format($pair($this->finalBalance, 'USD'), 2)];

        return collect($data);
    }

    public function headings(): array
    {
        return ['الوصف', 'القيمة'];
    }

    public function title(): string
    {
        return 'ملخص الحساب';
    }
}

class AccountStatementInvoicesSheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle
{
    protected $invoices;

    public function __construct($invoices)
    {
        $this->invoices = $invoices;
    }

    public function collection()
    {
        // التأكد من أن $invoices هي collection
        if (is_array($this->invoices)) {
            $invoicesCollection = collect($this->invoices);
        } elseif ($this->invoices instanceof Collection) {
            $invoicesCollection = $this->invoices;
        } else {
            $invoicesCollection = collect([]);
        }

        if ($invoicesCollection->isEmpty()) {
            return collect([
                [
                    'invoice_number' => 'لا توجد فواتير',
                    'booking_number' => '',
                    'date' => '',
                    'total' => '',
                    'paid' => '',
                    'remaining' => '',
                ]
            ]);
        }

        return $invoicesCollection->map(function ($invoice) {
            // التعامل مع array
            $invoiceNumber = $invoice['invoice_number'] ?? '-';
            $bookingNumber = $invoice['booking_number'] ?? '-';
            $date = $invoice['date'] ?? now();
            $total = $invoice['total'] ?? 0;
            $paid = $invoice['paid'] ?? 0;
            $remaining = $invoice['remaining'] ?? 0;

            // تحويل التاريخ إذا كان Carbon instance
            if ($date instanceof \Carbon\Carbon) {
                $dateFormatted = $date->format('Y-m-d');
            } elseif (is_string($date)) {
                $dateFormatted = $date;
            } else {
                $dateFormatted = now()->format('Y-m-d');
            }

            return [
                'invoice_number' => $invoiceNumber,
                'booking_number' => $bookingNumber,
                'date' => $dateFormatted,
                'total' => is_numeric($total) ? number_format($total, 2) : $total,
                'paid' => is_numeric($paid) ? number_format($paid, 2) : $paid,
                'remaining' => is_numeric($remaining) ? number_format($remaining, 2) : $remaining,
            ];
        });
    }

    public function headings(): array
    {
        return [
            'رقم الفاتورة',
            'رقم الشحنة',
            'التاريخ',
            'إجمالي الفاتورة',
            'المدفوع',
            'المتبقي',
        ];
    }

    public function title(): string
    {
        return 'الفواتير';
    }
}

class AccountStatementPaymentsSheet implements FromCollection, WithHeadings, ShouldAutoSize, WithTitle
{
    protected $payments;

    public function __construct($payments)
    {
        $this->payments = $payments;
    }

    public function collection()
    {
        return $this->payments->map(function ($payment) {
            return [
                'id' => $payment->id,
                'invoice_number' => $payment->invoice->invoice_number ?? '-',
                'value' => number_format($payment->value, 2),
                'date' => $payment->created_at->format('Y-m-d'),
                'has_image' => $payment->image ? 'نعم' : 'لا',
            ];
        });
    }

    public function headings(): array
    {
        return [
            '#',
            'رقم الفاتورة',
            'المبلغ',
            'التاريخ',
            'يوجد صورة',
        ];
    }

    public function title(): string
    {
        return 'السداد';
    }
}
