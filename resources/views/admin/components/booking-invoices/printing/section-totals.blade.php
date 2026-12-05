@php
    $showVat = !empty($show_vat);
    $borderColor = $border_color ?? '#1E5A8C';
    $accent = $accent_color ?? '#1E5A8C';
    $invoiceCurrency = $invoice->currency ?? ($printData['currency'] ?? 'EGP');
    $symbol = $printData['currency_symbol'] ?? \App\Support\InvoiceCurrency::symbol($invoiceCurrency);
    $usdSubtotal = (float) ($group['usd_subtotal'] ?? 0);
    $showUsd = ! \App\Support\InvoiceCurrency::isUsd($invoiceCurrency) && $usdSubtotal > 0;
@endphp
<div style="background: #fff; padding: 8px; border-radius: 6px; margin-top: 6px; border: 1px solid {{ $borderColor }};">
    <div style="display: grid; grid-template-columns: {{ $showVat ? 'repeat(2, 1fr)' : '1fr' }}; gap: 4px; margin-bottom: 4px;">
        <div style="background: #fff; padding: 4px 6px; border-radius: 4px; border: 1px solid {{ $borderColor }};">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 700; color: #495057; font-size: 9px;">الإجمالي الفرعي:</span>
                <span style="font-weight: 700; color: #212529; font-size: 10px;">{{ number_format($group['subtotal'] ?? 0, 2) }} {{ $symbol }}</span>
            </div>
        </div>

        @if($showVat)
            {{-- Commercial discount is shown on the annex only, never on the tax paper --}}
            <div style="background: #fff; padding: 4px 6px; border-radius: 4px; border: 1px solid {{ $borderColor }};">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-weight: 700; color: #495057; font-size: 9px;">ضريبة القيمة المضافة ({{ $invoice->value_added_tax ?? 0 }}%):</span>
                    <span style="font-weight: 700; color: #1E5A8C; font-size: 10px;">{{ number_format($group['vat'] ?? 0, 2) }} {{ $symbol }}</span>
                </div>
            </div>
        @endif
        @if(! $showVat && ($group['discount'] ?? 0) > 0)
            <div style="background: #fff; padding: 4px 6px; border-radius: 4px; border: 1px solid {{ $borderColor }};">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-weight: 700; color: #495057; font-size: 9px;">الخصم:</span>
                    <span style="font-weight: 700; color: #212529; font-size: 10px;">{{ number_format($group['discount'] ?? 0, 2) }} {{ $symbol }}</span>
                </div>
            </div>
        @endif
    </div>

    <div style="background: #fff; border: 1px solid {{ $accent }}; padding: 8px 12px; border-radius: 6px; margin-top: 4px;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <span style="font-weight: 700; color: #000; font-size: 12px;">{{ $total_label ?? 'الإجمالي' }}:</span>
            <span style="font-weight: 700; color: #000; font-size: 14px;">{{ number_format($group['total'] ?? 0, 2) }} {{ $symbol }}</span>
        </div>
        @if($showUsd)
            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                <span style="font-weight: 700; color: #000; font-size: 11px;">بنود الدولار في هذا القسم:</span>
                <span style="font-weight: 700; color: #000; font-size: 12px;">{{ number_format($usdSubtotal, 2) }} $</span>
            </div>
        @endif
    </div>
</div>
