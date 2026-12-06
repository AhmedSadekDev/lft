@php
    $company = $booking->company ?? null;
    $privateCompany = $company->privateCompany ?? null;
    $displayName = $privateCompany ? $privateCompany->name : ($company->name ?? '');
    $clientName = $company->name ?? '';
    $clientTaxNo = $company->tax_no ?? '';
    $commercialRegister = $privateCompany->commercial_register ?? '';
    $privateTaxNo = $privateCompany->tax_no ?? '';
    $firstContainer = $booking->bookingContainers->first();
    $factoryName = $firstContainer?->branch?->factory?->name ?? '';
    $discount = (float) ($printData['commercial_discount'] ?? 0);
    $addition = (float) ($printData['commercial_addition'] ?? 0);
    $adjustmentReason = $printData['adjustment_reason'] ?? null;
    $dateText = optional($invoice->created_at)->format('d-m-Y');
    $num = (string) $invoice->invoice_number;
    $combinedRows = $combinedRows ?? [];
    $combinedTotal = (float) ($combinedTotal ?? 0);
@endphp
<style>
    body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #212529; }
    table { border-collapse: collapse; width: 100%; }
    .layout { direction: ltr; }
    .rowtbl { direction: rtl; }
    .rowtbl td { vertical-align: top; text-align: right; }
    .muted { color: #6c757d; font-size: 7.5pt; font-weight: bold; }
    .val { color: #212529; font-size: 8.5pt; }
    .title { font-weight: bold; font-size: 9.5pt; color: #212529; text-align: right; }
    .note { background-color: #fff3cd; color: #856404; font-size: 7.5pt; padding: 2px 5px; border-right: 2px solid #ffc107; text-align: right; }
    .rcpt { background-color: #ffe6e6; color: #8B0000; font-size: 7.5pt; padding: 2px 5px; border-right: 2px solid #DC143C; text-align: right; }
    .amount { white-space: nowrap; }
</style>

<div style="border: 1px solid #1E5A8C; border-radius: 6px; padding: 8px;">
    <table class="layout" style="border: 1px solid #1E5A8C; margin-bottom: 8px; direction: ltr;">
        <tr>
            <td style="width: 38%; text-align: left; vertical-align: middle; padding: 6px 10px;">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" style="height: 30mm;" />
                @endif
            </td>
            <td style="width: 62%; text-align: right; vertical-align: middle; padding: 6px 10px;">
                <div style="color: #000000; font-size: 17pt; font-weight: bold;">{{ $displayName }}</div>
                <div style="font-size: 10pt; color: #333333;">لنقل الحاويات</div>
                @if($commercialRegister)
                    <div style="font-size: 8.5pt; color: #666666;">السجل التجاري: {{ $commercialRegister }}</div>
                @endif
                @if($privateTaxNo)
                    <div style="font-size: 8.5pt; color: #666666;">ب.ض: {{ $privateTaxNo }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div style="background-color: #ffffff; border: 1px solid #1E5A8C; border-radius: 6px; padding: 7px 12px; margin-bottom: 6px;">
        <table class="layout" style="direction: ltr;">
            <tr>
                <td style="text-align: left; color: #000000; font-size: 9pt; width: 52%;">
                    <span style="font-weight: bold;">فاتورة رقم:</span>
                    <span dir="ltr" style="font-weight: bold; font-size: 10pt;">{{ $num }}</span>
                    &nbsp;&nbsp;
                    <span style="font-weight: bold;">التاريخ:</span>
                    <span dir="ltr">{{ $dateText }}</span>
                </td>
                <td style="text-align: right; color: #000000; font-weight: bold; font-size: 12pt;">كشف حساب - {{ $clientName }}</td>
            </tr>
        </table>
    </div>

    <table class="layout" style="border-collapse: separate; border-spacing: 4px 0; margin-bottom: 6px; direction: ltr;">
        <tr>
            <td style="width: 50%; border: 1px solid #1E5A8C; padding: 5px 9px; vertical-align: top; text-align: right;">
                <div><span class="muted">اسم المصنع:</span> <span class="val">{{ $factoryName }}</span></div>
                <div><span class="muted">رقم الحجز:</span> <span class="val" style="font-weight: bold;">{{ $booking->booking_number ?? '' }}</span></div>
                <div><span class="muted">رقم الشهادة:</span> <span class="val">{{ $booking->certificate_number ?? '' }}</span></div>
            </td>
            <td style="width: 50%; border: 1px solid #1E5A8C; padding: 5px 9px; vertical-align: top; text-align: right;">
                <div><span class="muted">عناية:</span> <span class="val">{{ $booking->employee?->name ?? $clientName }}</span></div>
                @if($clientTaxNo)
                    <div><span class="muted">الرقم الضريبي:</span> <span class="val">{{ $clientTaxNo }}</span></div>
                @endif
                <div><span class="muted">الخط الملاحي:</span> <span class="val">{{ $booking->shippingAgent->title ?? '' }}</span></div>
            </td>
        </tr>
    </table>

    <table class="layout" style="border: 1px solid #1E5A8C; direction: ltr;">
        <thead>
            <tr style="background-color: #ffffff;">
                <th style="width: 100px; padding: 5px; color: #000000; text-align: center; font-size: 9pt; border-bottom: 1px solid #1E5A8C;">التكلفة</th>
                <th style="padding: 5px 8px; color: #000000; text-align: right; font-size: 9pt; border-bottom: 1px solid #1E5A8C;">البنود</th>
                <th style="width: 28px; padding: 5px; color: #000000; text-align: center; font-size: 9pt; border-bottom: 1px solid #1E5A8C;">م</th>
            </tr>
        </thead>
        <tbody>
            @forelse($combinedRows as $row)
                <tr>
                    <td style="border-bottom: 1px solid #e9ecef; border-right: 1px solid #e9ecef; background-color: #f8f9fa; text-align: center; font-weight: bold; color: #28a745; padding: 5px; vertical-align: top; font-size: 9.5pt;"><span class="amount">{{ $row['amount'] }}</span></td>
                    <td style="border-bottom: 1px solid #e9ecef; padding: 5px 8px; vertical-align: top; text-align: right;">
                        @include('admin.bookings.booking-invoices.pdf-row-body', ['row' => $row])
                    </td>
                    <td style="border-bottom: 1px solid #e9ecef; border-left: 1px solid #e9ecef; background-color: #f8f9fa; text-align: center; font-weight: bold; padding: 5px; vertical-align: top; font-size: 9pt;">{{ $row['no'] }}</td>
                </tr>
            @empty
                <tr>
                    <td style="text-align: center; padding: 8px;">-</td>
                    <td style="text-align: center; padding: 8px; color: #6c757d;">لا توجد بنود</td>
                    <td style="text-align: center; padding: 8px;">1</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top: 10px; border: 1px solid #1E5A8C; padding: 8px 12px;">
        <table class="layout" style="direction: ltr;">
            @if($discount > 0)
                <tr>
                    <td style="text-align: left; font-weight: bold; font-size: 11pt; padding-top: 3px;"><span class="amount">− {{ number_format($discount, 2) }} {{ $symbol }}</span></td>
                    <td style="text-align: right; font-weight: bold; font-size: 10pt; padding-top: 3px;">خصم تجاري</td>
                </tr>
            @endif
            @if($addition > 0)
                <tr>
                    <td style="text-align: left; font-weight: bold; font-size: 11pt; padding-top: 3px;"><span class="amount">+ {{ number_format($addition, 2) }} {{ $symbol }}</span></td>
                    <td style="text-align: right; font-weight: bold; font-size: 10pt; padding-top: 3px;">إضافة</td>
                </tr>
            @endif
            @if(! empty($adjustmentReason) && ($discount > 0 || $addition > 0))
                <tr>
                    <td colspan="2" style="text-align: right; font-size: 8.5pt; color: #495057; padding-top: 3px;">السبب: {{ $adjustmentReason }}</td>
                </tr>
            @endif
            <tr>
                <td style="text-align: left; font-weight: bold; font-size: 13pt; padding-top: 5px;"><span class="amount">{{ number_format($combinedTotal, 2) }} {{ $symbol }}</span></td>
                <td style="text-align: right; font-weight: bold; font-size: 12pt; padding-top: 5px;">الإجمالي</td>
            </tr>
        </table>
    </div>
</div>
