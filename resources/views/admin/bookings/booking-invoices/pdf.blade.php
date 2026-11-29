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
    $combinedTotal = (float) ($printData['combined_total'] ?? 0);
    $dateText = optional($invoice->created_at)->format('d-m-Y');
    $hasAttachmentsPage = count($groups['receipt']['rows']) > 0 || $hasAdditional;
    $isUsdInvoice = \App\Support\InvoiceCurrency::isUsd($currency);
    $num = (string) $invoice->invoice_number;
@endphp
<style>
    body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #212529; }
    table { border-collapse: collapse; width: 100%; }
    .rowtbl td { vertical-align: top; }
    .muted { color: #6c757d; font-size: 7.5pt; font-weight: bold; }
    .val { color: #212529; font-size: 8.5pt; }
    .title { font-weight: bold; font-size: 9.5pt; color: #212529; }
    .note { background-color: #fff3cd; color: #856404; font-size: 7.5pt; padding: 2px 5px; border-right: 2px solid #ffc107; }
    .rcpt { background-color: #ffe6e6; color: #8B0000; font-size: 7.5pt; padding: 2px 5px; border-right: 2px solid #DC143C; }
</style>

{{-- ================= الصفحة 1: الفاتورة الضريبية ================= --}}
<div style="border: 2px solid #DC143C; border-radius: 8px; padding: 8px;">

    {{-- Letterhead: company info on the right, logo on the left --}}
    <table style="border: 1px solid #000000; border-bottom: 2px solid #8B4513; margin-bottom: 8px;">
        <tr>
            <td style="width: 62%; text-align: right; vertical-align: middle; padding: 6px 10px;">
                <div style="color: #DC143C; font-size: 17pt; font-weight: bold;">{{ $displayName }}</div>
                <div style="font-size: 10pt; color: #333333;">لنقل الحاويات</div>
                @if($commercialRegister)
                    <div style="font-size: 8.5pt; color: #666666;">السجل التجاري: {{ $commercialRegister }}</div>
                @endif
                @if($privateTaxNo)
                    <div style="font-size: 8.5pt; color: #666666;">ب.ض: {{ $privateTaxNo }}</div>
                @endif
            </td>
            <td style="width: 38%; text-align: left; vertical-align: middle; padding: 6px 10px;">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" style="height: 30mm;" />
                @endif
            </td>
        </tr>
    </table>

    {{-- Red banner --}}
    <div style="background-color: #DC143C; border-radius: 6px; padding: 7px 12px; margin-bottom: 6px;">
        <table>
            <tr>
                <td style="text-align: right; color: #ffffff; font-weight: bold; font-size: 12pt;">فاتورة - {{ $clientName }}</td>
                <td style="text-align: left; color: #ffffff; font-size: 9pt; width: 52%;">
                    <span style="font-weight: bold;">فاتورة رقم:</span>
                    <span dir="ltr" style="font-weight: bold; font-size: 10pt;">{{ $num }}</span>
                    &nbsp;&nbsp;
                    <span style="font-weight: bold;">التاريخ:</span> {{ $dateText }}
                </td>
            </tr>
        </table>
    </div>

    {{-- Recipient / booking boxes --}}
    <table style="border-collapse: separate; border-spacing: 4px 0; margin-bottom: 6px;">
        <tr>
            <td style="width: 50%; border: 1px solid #dee2e6; border-right: 3px solid #DC143C; padding: 5px 9px; vertical-align: top;">
                <div><span class="muted">عناية:</span> <span class="val">{{ $booking->employee?->name ?? $clientName }}</span></div>
                @if($clientTaxNo)
                    <div><span class="muted">الرقم الضريبي:</span> <span class="val">{{ $clientTaxNo }}</span></div>
                @endif
                <div><span class="muted">الخط الملاحي:</span> <span class="val">{{ $booking->shippingAgent->title ?? '' }}</span></div>
            </td>
            <td style="width: 50%; border: 1px solid #dee2e6; border-right: 3px solid #28a745; padding: 5px 9px; vertical-align: top;">
                <div><span class="muted">اسم المصنع:</span> <span class="val">{{ $factoryName }}</span></div>
                <div><span class="muted">رقم الحجز:</span> <span class="val" style="font-weight: bold;">{{ $booking->booking_number ?? '' }}</span></div>
                <div><span class="muted">رقم الشهادة:</span> <span class="val">{{ $booking->certificate_number ?? '' }}</span></div>
            </td>
        </tr>
    </table>

    @php $g = $groups['tax']; @endphp
    <div style="border: 2px solid #DC143C; border-radius: 8px; padding: 8px;">
        <div style="text-align: left; font-weight: bold; font-size: 9pt; color: #333333; margin-bottom: 4px;">
            <span dir="ltr">{{ $g['number'] }}</span>
        </div>

        <table style="border: 1px solid #dee2e6;">
            <thead>
                <tr style="background-color: #DC143C;">
                    <th style="width: 28px; padding: 5px; color: #ffffff; text-align: center; font-size: 9pt;">م</th>
                    <th style="padding: 5px 8px; color: #ffffff; text-align: right; font-size: 9pt;">تفاصيل الفاتورة</th>
                    <th style="width: 100px; padding: 5px; color: #ffffff; text-align: center; font-size: 9pt;">التكلفة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($g['rows'] as $row)
                    <tr>
                        <td style="border-bottom: 1px solid #e9ecef; border-left: 1px solid #e9ecef; background-color: #f8f9fa; text-align: center; font-weight: bold; padding: 5px; vertical-align: top; font-size: 9pt;">{{ $row['no'] }}</td>
                        <td style="border-bottom: 1px solid #e9ecef; padding: 5px 8px; vertical-align: top;">
                            @include('admin.bookings.booking-invoices.pdf-row-body', ['row' => $row])
                        </td>
                        <td style="border-bottom: 1px solid #e9ecef; border-right: 1px solid #e9ecef; background-color: #f8f9fa; text-align: center; font-weight: bold; color: #28a745; padding: 5px; vertical-align: top; font-size: 9.5pt;">{{ $row['amount'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td style="text-align: center; padding: 8px;">1</td>
                        <td style="text-align: center; padding: 8px; color: #6c757d;">لا توجد بنود</td>
                        <td style="text-align: center; padding: 8px;">-</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Totals --}}
        <div style="background-color: #f8f9fa; border: 2px solid #dee2e6; border-radius: 6px; padding: 6px; margin-top: 6px;">
            <table style="border-collapse: separate; border-spacing: 0 3px;">
                <tr>
                    <td style="background-color: #ffffff; border-right: 2px solid #DC143C; padding: 4px 8px; font-weight: bold; font-size: 8.5pt; color: #495057; text-align: right;">الإجمالي الفرعي:</td>
                    <td style="background-color: #ffffff; padding: 4px 8px; font-weight: bold; font-size: 9pt; text-align: left; width: 32%;">{{ number_format($g['subtotal'], 2) }} {{ $symbol }}</td>
                </tr>
                <tr>
                    <td style="background-color: #ffffff; border-right: 2px solid #28a745; padding: 4px 8px; font-weight: bold; font-size: 8.5pt; color: #495057; text-align: right;">ضريبة القيمة المضافة ({{ $invoice->value_added_tax ?? 0 }}%):</td>
                    <td style="background-color: #ffffff; padding: 4px 8px; font-weight: bold; font-size: 9pt; color: #28a745; text-align: left;">{{ number_format($g['vat'], 2) }} {{ $symbol }}</td>
                </tr>
            </table>
            <div style="background-color: #DC143C; border-radius: 6px; padding: 7px 10px; margin-top: 3px;">
                <table>
                    <tr>
                        <td style="color: #ffffff; font-weight: bold; font-size: 11pt; text-align: right;">إجمالي الفاتورة:</td>
                        <td style="color: #ffffff; font-weight: bold; font-size: 13pt; text-align: left; width: 40%;">{{ number_format($g['total'], 2) }} {{ $symbol }}</td>
                    </tr>
                    @if(! $isUsdInvoice && $g['usd_subtotal'] > 0)
                        <tr>
                            <td style="color: #ffffff; font-weight: bold; font-size: 9.5pt; text-align: right; padding-top: 3px;">بنود الدولار في هذا القسم:</td>
                            <td style="color: #ffffff; font-weight: bold; font-size: 10.5pt; text-align: left; padding-top: 3px;">{{ number_format($g['usd_subtotal'], 2) }} $</td>
                        </tr>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ================= الصفحة 2: الإيصالات + خدمات بياتة ================= --}}
@if($hasAttachmentsPage)
    <pagebreak />

    <div style="border: 2px solid #333333; border-radius: 8px; padding: 8px;">
        <div style="text-align: center; border-bottom: 2px solid #000000; padding-bottom: 6px; margin-bottom: 10px;">
            <span style="font-size: 10.5pt; font-weight: bold;">
                رقم: <span dir="ltr">{{ $num }}-R/S</span>
                &nbsp;|&nbsp; التاريخ: {{ $dateText }}
                &nbsp;|&nbsp; {{ $clientName }}
            </span>
        </div>

        @foreach(['receipt' => 'الإيصالات', 'additional' => 'خدمات بياتة'] as $sectionKey => $sectionTitle)
            @php $sg = $groups[$sectionKey]; @endphp
            @if(count($sg['rows']) > 0)
                <div style="border: 2px solid #000000; border-radius: 8px; padding: 8px; margin-bottom: 10px;">
                    <div style="background-color: #e0e0e0; border-radius: 6px; padding: 6px 10px; margin-bottom: 6px;">
                        <table>
                            <tr>
                                <td style="text-align: right; font-weight: bold; font-size: 11pt;">{{ $sectionTitle }}</td>
                                <td style="text-align: left; font-weight: bold; font-size: 9pt; width: 40%;"><span dir="ltr">{{ $sg['number'] }}</span></td>
                            </tr>
                        </table>
                    </div>

                    <table style="border: 1px solid #000000;">
                        <thead>
                            <tr style="background-color: #e0e0e0;">
                                <th style="width: 28px; padding: 5px; border: 1px solid #000000; text-align: center; font-size: 9pt;">م</th>
                                <th style="padding: 5px 8px; border: 1px solid #000000; text-align: right; font-size: 9pt;">{{ $sectionTitle }}</th>
                                <th style="width: 100px; padding: 5px; border: 1px solid #000000; text-align: center; font-size: 9pt;">التكلفة</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sg['rows'] as $row)
                                <tr>
                                    <td style="border: 1px solid #000000; text-align: center; font-weight: bold; padding: 5px; vertical-align: top; font-size: 9pt;">{{ $row['no'] }}</td>
                                    <td style="border: 1px solid #000000; padding: 5px 8px; vertical-align: top;">
                                        @include('admin.bookings.booking-invoices.pdf-row-body', ['row' => $row])
                                    </td>
                                    <td style="border: 1px solid #000000; text-align: center; font-weight: bold; padding: 5px; vertical-align: top; font-size: 9.5pt;">{{ $row['amount'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div style="background-color: #f8f9fa; border: 2px solid #dee2e6; border-radius: 6px; padding: 6px; margin-top: 6px;">
                        <div style="background-color: #333333; border-radius: 6px; padding: 7px 10px;">
                            <table>
                                <tr>
                                    <td style="color: #ffffff; font-weight: bold; font-size: 11pt; text-align: right;">الإجمالي الفرعي:</td>
                                    <td style="color: #ffffff; font-weight: bold; font-size: 13pt; text-align: left; width: 40%;">{{ number_format($sg['total'], 2) }} {{ $symbol }}</td>
                                </tr>
                                @if(! $isUsdInvoice && $sg['usd_subtotal'] > 0)
                                    <tr>
                                        <td style="color: #ffffff; font-weight: bold; font-size: 9.5pt; text-align: right; padding-top: 3px;">بنود الدولار في هذا القسم:</td>
                                        <td style="color: #ffffff; font-weight: bold; font-size: 10.5pt; text-align: left; padding-top: 3px;">{{ number_format($sg['usd_subtotal'], 2) }} $</td>
                                    </tr>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach

        <div style="border: 2px solid #000000; padding: 8px 12px;">
            <table>
                <tr>
                    <td style="text-align: right; font-weight: bold; font-size: 10.5pt;">{{ $hasAdditional ? 'إجمالي الملحقات (إيصالات + بياتة)' : 'إجمالي الإيصالات' }}</td>
                    <td style="text-align: left; font-weight: bold; font-size: 12pt; width: 36%;">{{ number_format($attachmentsSubtotal, 2) }} {{ $symbol }}</td>
                </tr>
                @if($discount > 0 || $addition > 0)
                    @if($discount > 0)
                        <tr>
                            <td style="text-align: right; font-weight: bold; font-size: 10pt; padding-top: 5px;">خصم تجاري (على إجمالي الفاتورة)</td>
                            <td style="text-align: left; font-weight: bold; font-size: 11pt; padding-top: 5px;">− {{ number_format($discount, 2) }} {{ $symbol }}</td>
                        </tr>
                    @endif
                    @if($addition > 0)
                        <tr>
                            <td style="text-align: right; font-weight: bold; font-size: 10pt; padding-top: 5px;">إضافة (على إجمالي الفاتورة)</td>
                            <td style="text-align: left; font-weight: bold; font-size: 11pt; padding-top: 5px;">+ {{ number_format($addition, 2) }} {{ $symbol }}</td>
                        </tr>
                    @endif
                    @if(! empty($adjustmentReason))
                        <tr>
                            <td colspan="2" style="text-align: right; font-size: 8.5pt; color: #495057; padding-top: 3px;">السبب: {{ $adjustmentReason }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="text-align: right; font-weight: bold; font-size: 10pt; border-top: 1px solid #000000; padding-top: 5px;">الإجمالي النهائي بعد التسوية</td>
                        <td style="text-align: left; font-weight: bold; font-size: 12pt; border-top: 1px solid #000000; padding-top: 5px;">{{ number_format($combinedTotal, 2) }} {{ $symbol }}</td>
                    </tr>
                @endif
            </table>
        </div>
    </div>
@endif
