<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب - {{ $company->name }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            direction: rtl;
            text-align: right;
            font-size: 10pt;
            padding: 8px;
        }
        .header {
            text-align: center;
            margin-bottom: 15px;
            padding: 10px 0;
        }
        .header h1 {
            font-size: 18px;
            margin-bottom: 5px;
            color: #333;
        }
        .header .company-name {
            font-size: 14px;
            font-weight: bold;
            color: #555;
            margin-bottom: 5px;
        }
        .header .period {
            font-size: 12px;
            color: #666;
        }
        table.main-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 8.5pt;
            table-layout: fixed;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 6px 5px;
            text-align: center;
            vertical-align: middle;
            line-height: 1.35;
        }
        td.text-wrap {
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: normal;
            font-size: 8pt;
        }
        td.num, th.num {
            white-space: nowrap;
            font-size: 8.5pt;
        }
        td.date-cell {
            white-space: nowrap;
            font-size: 8.5pt;
        }
        th {
            background-color: #4CAF50;
            color: white;
            font-weight: bold;
            font-size: 8pt;
            padding: 8px 5px;
        }
        tbody tr {
            background-color: #fff;
        }
        tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .text-danger {
            color: #d32f2f;
            font-weight: bold;
        }
        .text-success {
            color: #388e3c;
            font-weight: bold;
        }
        .summary-row {
            background-color: #e3f2fd !important;
            font-weight: bold;
            color: #1976d2;
        }
        .final-balance-row {
            background-color: #fff3cd !important;
            font-weight: bold;
        }
        .final-balance-amount {
            color: #d32f2f;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ ($mode ?? 'combined') === 'detailed' ? 'كشف حساب تفصيلي' : 'كشف حساب مجمّع' }}</h1>
        <div class="company-name">الاسم: {{ $company->name }}</div>
        <div class="period">الحساب في الفترة من {{ $fromDate }} الى {{ $toDate }}</div>
        @if($company->opening_balance && $company->opening_balance != 0)
        <div style="font-size: 11px; color: #555; margin-top: 5px;">
            <strong>الرصيد الافتتاحي:</strong>
            <span style="color: {{ $company->opening_balance >= 0 ? '#d32f2f' : '#388e3c' }}; font-weight: bold;">
                {{ number_format($company->opening_balance, 2) }}
            </span>
        </div>
        @endif
    </div>

    <table class="main-table">
        <thead>
            <tr>
                <th class="date-cell">التاريخ</th>
                <th>رقم الطلب</th>
                <th>رقم الفاتورة</th>
                <th>نوع العملية</th>
                <th>العملة</th>
                <th class="num">ج.م</th>
                <th class="num">$</th>
                <th class="num">متبقي ج.م</th>
                <th class="num">متبقي $</th>
                <th>عناية</th>
                <th>رقم الشهادة</th>
                <th>تاريخ السداد</th>
                <th>ملاحظات</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transactions ?? [] as $transaction)
                @php
                    $date = $transaction['date'] instanceof \Carbon\Carbon ? $transaction['date'] : \Carbon\Carbon::parse($transaction['date']);
                    $settledAt = $transaction['payment_settled_at'] ?? null;
                    if ($settledAt && !($settledAt instanceof \Carbon\Carbon)) {
                        $settledAt = \Carbon\Carbon::parse($settledAt);
                    }
                    $egp = (float) ($transaction['total_egp'] ?? (($transaction['type'] ?? '') === 'payment' ? 0 : ($transaction['total'] ?? 0)));
                    $usd = (float) ($transaction['total_usd'] ?? 0);
                    $isInvoiceRow = in_array($transaction['type'] ?? '', ['invoice', 'invoice_tax', 'invoice_receipt', 'invoice_additional'], true);
                    $remainEgp = (float) ($transaction['remaining_egp'] ?? 0);
                    $remainUsd = (float) ($transaction['remaining_usd'] ?? 0);
                @endphp
                <tr>
                    <td class="date-cell">{{ $date->format('Y-m-d') }}</td>
                    <td class="text-wrap">{{ $transaction['booking_number'] ?: '-' }}</td>
                    <td class="text-wrap">{{ $transaction['invoice_number'] ?: '-' }}</td>
                    <td class="text-wrap">{{ $transaction['type_label'] }}</td>
                    <td>{{ $transaction['currency'] ?? '-' }}</td>
                    <td class="num {{ $egp < 0 ? 'text-success' : 'text-danger' }}">{{ $egp != 0.0 ? number_format($egp, 2) : '-' }}</td>
                    <td class="num {{ $usd < 0 ? 'text-success' : 'text-danger' }}">{{ $usd != 0.0 ? number_format($usd, 2) : '-' }}</td>
                    <td class="num">{{ $isInvoiceRow ? number_format($remainEgp, 2) : '-' }}</td>
                    <td class="num">{{ $isInvoiceRow ? number_format($remainUsd, 2) : '-' }}</td>
                    <td class="text-wrap">{{ $transaction['attention'] ?? '-' }}</td>
                    <td class="text-wrap">{{ $transaction['certificate_number'] ?? '-' }}</td>
                    <td class="date-cell">{{ $settledAt ? $settledAt->format('Y-m-d') : '-' }}</td>
                    <td class="text-wrap">{{ $transaction['notes'] ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="13" style="text-align: center; padding: 20px;">لا توجد حركات في هذه الفترة</td>
                </tr>
            @endforelse

            @if(isset($transactions) && $transactions->count() > 0)
                @php
                    $fb = $finalBalances ?? ['EGP' => $finalBalance ?? 0, 'USD' => 0];
                    $ti = $totalInvoicesBalances ?? ['EGP' => $totalInvoices ?? 0, 'USD' => 0];
                    $tp = $totalPaymentsBalances ?? ['EGP' => $totalPayments ?? 0, 'USD' => 0];
                @endphp
                <tr class="summary-row">
                    <td colspan="5" style="text-align: right; padding-right: 10px; font-size: 9pt;">ملخص الفترة</td>
                    <td colspan="8" style="text-align: center; font-size: 8.5pt;">
                        فواتير ج.م: {{ number_format($ti['EGP'] ?? 0, 2) }} / $: {{ number_format($ti['USD'] ?? 0, 2) }}
                        —
                        سداد ج.م: {{ number_format($tp['EGP'] ?? 0, 2) }} / $: {{ number_format($tp['USD'] ?? 0, 2) }}
                    </td>
                </tr>
                <tr class="final-balance-row">
                    <td colspan="5" style="text-align: right; padding-right: 10px; font-size: 9.5pt;">الرصيد النهائي (يوم {{ $toDate }})</td>
                    <td colspan="8" class="num final-balance-amount" style="text-align: center; font-size: 10pt;">
                        {{ number_format(abs($fb['EGP'] ?? 0), 2) }} ج.م
                        +
                        {{ number_format(abs($fb['USD'] ?? 0), 2) }} $
                    </td>
                </tr>
            @endif
        </tbody>
    </table>
</body>
</html>
