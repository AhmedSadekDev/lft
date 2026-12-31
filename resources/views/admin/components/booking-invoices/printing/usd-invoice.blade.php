@php
    $usdInvoice = $usdInvoice ?? ($printData['usd_invoice'] ?? ['items' => collect(), 'total' => 0, 'number' => 'USD']);
    $usdItems = collect($usdInvoice['items'] ?? []);
    $usdTotal = (float) ($usdInvoice['total'] ?? 0);
    $usdNumber = (string) ($usdInvoice['number'] ?? (($invoice->invoice_number ?? '') . '-USD'));
@endphp
@if($usdItems->isNotEmpty() && $usdTotal > 0)
    <div class="usd-invoice-print-page" style="width: 100%; margin: 0; padding: 12px 16px; border: 1px solid #1E5A8C; border-radius: 6px; background: #fff;">
        @include('admin.components.booking-invoices.printing.letterhead', [
            'document_title' => 'فاتورة دولار',
            'document_number' => $usdNumber,
        ])

        <div style="margin: 8px 0 10px; border: 1px solid #1E5A8C; padding: 8px 12px;">
            <div style="font-weight: 700; font-size: 13px;">فاتورة دولار مستقلة</div>
            <div style="font-size: 11px; color: #495057; margin-top: 3px;">
                بنود الدولار مفصولة عن فاتورة الجنيه رقم
                <span dir="ltr">{{ $invoice->invoice_number ?? '' }}</span>
            </div>
        </div>

        @include('admin.components.booking-invoices.printing.table.layout', [
            'items' => $usdItems,
            'table_title_override' => 'بنود الدولار',
            'bw' => true,
            'empty_message' => false,
            'row_context' => null,
        ])

        <div style="margin-top: 10px; border: 1px solid #1E5A8C; padding: 10px 12px; display: flex; justify-content: space-between; align-items: center;">
            <span style="font-weight: 700; font-size: 14px;">إجمالي فاتورة الدولار</span>
            <span style="font-weight: 700; font-size: 16px;">{{ number_format($usdTotal, 2) }} $</span>
        </div>
    </div>
@endif
