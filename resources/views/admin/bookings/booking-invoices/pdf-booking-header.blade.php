{{-- Info boxes: مصنع LEFT, عناية RIGHT. mPDF mirrors RTL, so this table stays LTR. --}}
<table class="layout" style="border-collapse: separate; border-spacing: 4px 0; margin-bottom: 5px; direction: ltr;">
    <tr>
        <td style="width: 50%; border: 1px solid #1E5A8C; padding: 4px 8px; vertical-align: top; text-align: right;">
            <div><span class="muted">اسم المصنع:</span> <span class="val">{{ $factoryName }}</span></div>
            <div><span class="muted">رقم الحجز:</span> <span class="val" style="font-weight: bold;">{{ $booking->booking_number ?? '' }}</span></div>
            <div><span class="muted">رقم الشهادة:</span> <span class="val">{{ $booking->certificate_number ?? '' }}</span></div>
        </td>
        <td style="width: 50%; border: 1px solid #1E5A8C; padding: 4px 8px; vertical-align: top; text-align: right;">
            <div><span class="muted">عناية:</span> <span class="val">{{ $booking->employee?->name ?? $clientName }}</span></div>
            @if($clientTaxNo)
                <div><span class="muted">الرقم الضريبي:</span> <span class="val">{{ $clientTaxNo }}</span></div>
            @endif
            <div><span class="muted">الخط الملاحي:</span> <span class="val">{{ $booking->shippingAgent->title ?? '' }}</span></div>
        </td>
    </tr>
</table>
