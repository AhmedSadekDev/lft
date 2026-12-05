<div style="background: #fff; padding: 8px; border-radius: 6px; margin-top: 6px; border: 1px solid #1E5A8C;">
    <h3 style="font-family: 'Cairo', sans-serif; font-size: 12px; font-weight: 700; color: #212529; margin: 0 0 6px 0; text-align: center; padding-bottom: 4px; border-bottom: 1px solid #1E5A8C;">ملخص الفاتورة</h3>

    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 4px; margin-bottom: 4px;">
        <div style="background: #fff; padding: 4px 6px; border-radius: 4px; border: 1px solid #1E5A8C;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; color: #495057; font-size: 9px;">إجمالي الفاتورة قبل الضريبة:</span>
                <span style="font-weight: 700; color: #212529; font-size: 10px;">{{ number_format($invoice->invoice_total_before_tax ?? 0, 2) }} {{ $invoice->currencySymbol() }}</span>
            </div>
        </div>

        <div style="background: #fff; padding: 4px 6px; border-radius: 4px; border: 1px solid #1E5A8C;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; color: #495057; font-size: 9px;">ضريبة القيمة المضافة ({{$invoice->value_added_tax ?? 0}}%):</span>
                <span style="font-weight: 700; color: #1E5A8C; font-size: 10px;">{{ number_format($invoice->value_added_tax_amount ?? 0, 2) }} {{ $invoice->currencySymbol() }}</span>
            </div>
        </div>
    </div>

    <div style="background: #fff; border: 1px solid #1E5A8C; padding: 8px 12px; border-radius: 6px; margin-top: 4px;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <span style="font-weight: 700; color: #000; font-size: 12px;">إجمالي الورقة الضريبية ({{ $invoice->currencyLabel() }}):</span>
            <span style="font-weight: 700; color: #000; font-size: 16px; padding: 4px 12px; border-radius: 4px;">{{ number_format($invoice->invoice_total_after_tax ?? 0, 2) }} {{ $invoice->currencySymbol() }}</span>
        </div>
        @php
            $usdSummary = (float) ($invoice->usd_amount ?? 0);
            if ($usdSummary <= 0 && isset($printData['usd_total'])) {
                $usdSummary = (float) $printData['usd_total'];
            }
        @endphp
        @if(! $invoice->isUsd() && $usdSummary > 0)
            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 6px;">
                <span style="font-weight: 700; color: #000; font-size: 12px;">إجمالي بنود الدولار:</span>
                <span style="font-weight: 700; color: #000; font-size: 14px; padding: 4px 12px; border-radius: 4px;">{{ number_format($usdSummary, 2) }} $</span>
            </div>
        @endif
    </div>
</div>
