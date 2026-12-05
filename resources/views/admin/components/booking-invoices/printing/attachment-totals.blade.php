@php
    $symbol = isset($invoice) ? $invoice->currencySymbol() : 'ج.م';
    $discount = (float) ($printData['commercial_discount'] ?? 0);
    $addition = (float) ($printData['commercial_addition'] ?? 0);
    $attachmentsSubtotal = (float) ($receiptGroup['total'] ?? 0) + (float) ($additionalGroup['total'] ?? 0);
    $taxTotal = (float) ($taxGroup['total'] ?? $invoice->invoice_total_after_tax ?? 0);
    $payable = (float) ($combinedTotal ?? max(0, $taxTotal + $attachmentsSubtotal - $discount + $addition));
@endphp
<div style="background: #fff; padding: 20px; border-radius: 8px; margin-top: 20px; border: 1px solid #1E5A8C;">
    <h3 style="font-family: 'Cairo', sans-serif; font-size: 18px; font-weight: 700; color: #212529; margin: 0 0 20px 0; text-align: center; padding-bottom: 10px; border-bottom: 1px solid #1E5A8C;">ملخص الملحقات</h3>

    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
        <div style="background: #fff; padding: 12px 15px; border-radius: 6px; border-right: 3px solid #0d6efd;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; color: #495057; font-size: 13px;">إجمالي الملحقات:</span>
                <span style="font-weight: 700; color: #212529; font-size: 14px;">{{ number_format($attachmentsSubtotal, 2) }} {{ $symbol }}</span>
            </div>
        </div>

        @if($discount > 0)
            <div style="background: #fff; padding: 12px 15px; border-radius: 6px; border-right: 3px solid #ffc107;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-weight: 700; color: #495057; font-size: 13px;">خصم تجاري (على الإجمالي):</span>
                    <span style="font-weight: 700; color: #dc3545; font-size: 14px;">− {{ number_format($discount, 2) }} {{ $symbol }}</span>
                </div>
            </div>
        @endif

        @if($addition > 0)
            <div style="background: #fff; padding: 12px 15px; border-radius: 6px; border-right: 3px solid #198754;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-weight: 700; color: #495057; font-size: 13px;">إضافة (على الإجمالي):</span>
                    <span style="font-weight: 700; color: #198754; font-size: 14px;">+ {{ number_format($addition, 2) }} {{ $symbol }}</span>
                </div>
            </div>
        @endif

        <div style="background: #fff; border: 1px solid #1E5A8C; padding: 18px 20px; border-radius: 8px; grid-column: 1 / -1;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; color: #000; font-size: 18px;">المطلوب سداده (بعد التسوية):</span>
                <span style="font-weight: 700; color: #000; font-size: 22px; padding: 8px 20px; border-radius: 6px;">{{ number_format(max(0, $payable), 2) }} {{ $symbol }}</span>
            </div>
        </div>
    </div>
</div>
