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
{{--
  mPDF mirrors columns when document directionality is RTL.
  Structural tables use direction:ltr with visual L→R cell order so the
  paper matches the on-screen Arabic invoice (logo left, م on the right).
--}}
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
    .ar { text-align: right; direction: rtl; }
</style>

{{-- ================= الصفحة 1: الفاتورة الضريبية ================= --}}
<div style="border: 1px solid #1E5A8C; border-radius: 6px; padding: 8px;">

    {{-- Letterhead: logo LEFT, company RIGHT (same as screen print) --}}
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

    {{-- Title banner: meta LEFT, title RIGHT --}}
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
                <td style="text-align: right; color: #000000; font-weight: bold; font-size: 12pt;">فاتورة - {{ $clientName }}</td>
            </tr>
        </table>
    </div>

    {{-- Info boxes: مصنع LEFT, عناية RIGHT --}}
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

    @php $g = $groups['tax']; @endphp
    <div style="border: 1px solid #1E5A8C; border-radius: 6px; padding: 8px;">
        <div style="text-align: left; font-weight: bold; font-size: 9pt; color: #333333; margin-bottom: 4px;">
            <span dir="ltr">{{ $g['number'] }}</span>
        </div>

        {{-- Columns visual L→R: تكلفة | تفاصيل | م  (م on the right) --}}
        <table class="layout" style="border: 1px solid #1E5A8C; direction: ltr;">
            <thead>
                <tr style="background-color: #ffffff;">
                    <th style="width: 100px; padding: 5px; color: #000000; text-align: center; font-size: 9pt; border-bottom: 1px solid #1E5A8C;">التكلفة</th>
                    <th style="padding: 5px 8px; color: #000000; text-align: right; font-size: 9pt; border-bottom: 1px solid #1E5A8C;">تفاصيل الفاتورة</th>
                    <th style="width: 28px; padding: 5px; color: #000000; text-align: center; font-size: 9pt; border-bottom: 1px solid #1E5A8C;">م</th>
                </tr>
            </thead>
            <tbody>
                @forelse($g['rows'] as $row)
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

        {{-- Totals: amount LEFT, label RIGHT --}}
        <div style="background-color: #ffffff; border: 1px solid #1E5A8C; border-radius: 6px; padding: 6px; margin-top: 6px;">
            <table class="layout" style="border-collapse: separate; border-spacing: 0 3px; direction: ltr;">
                <tr>
                    <td style="background-color: #ffffff; border: 1px solid #1E5A8C; padding: 4px 8px; font-weight: bold; font-size: 9pt; text-align: left; width: 32%;"><span class="amount">{{ number_format($g['subtotal'], 2) }} {{ $symbol }}</span></td>
                    <td style="background-color: #ffffff; border: 1px solid #1E5A8C; padding: 4px 8px; font-weight: bold; font-size: 8.5pt; color: #495057; text-align: right;">الإجمالي الفرعي:</td>
                </tr>
                <tr>
                    <td style="background-color: #ffffff; border: 1px solid #1E5A8C; padding: 4px 8px; font-weight: bold; font-size: 9pt; color: #1E5A8C; text-align: left;"><span class="amount">{{ number_format($g['vat'], 2) }} {{ $symbol }}</span></td>
                    <td style="background-color: #ffffff; border: 1px solid #1E5A8C; padding: 4px 8px; font-weight: bold; font-size: 8.5pt; color: #495057; text-align: right;">ضريبة القيمة المضافة ({{ $invoice->value_added_tax ?? 0 }}%):</td>
                </tr>
            </table>
            <div style="background-color: #ffffff; border: 1px solid #1E5A8C; border-radius: 6px; padding: 7px 10px; margin-top: 3px;">
                <table class="layout" style="direction: ltr;">
                    <tr>
                        <td style="color: #000000; font-weight: bold; font-size: 13pt; text-align: left; width: 40%;"><span class="amount">{{ number_format($g['total'], 2) }} {{ $symbol }}</span></td>
                        <td style="color: #000000; font-weight: bold; font-size: 11pt; text-align: right;">إجمالي الفاتورة:</td>
                    </tr>
                    @if(! $isUsdInvoice && $g['usd_subtotal'] > 0)
                        <tr>
                            <td style="color: #000000; font-weight: bold; font-size: 10.5pt; text-align: left; padding-top: 3px;"><span class="amount">{{ number_format($g['usd_subtotal'], 2) }} $</span></td>
                            <td style="color: #000000; font-weight: bold; font-size: 9.5pt; text-align: right; padding-top: 3px;">بنود الدولار في هذا القسم:</td>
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

    <div style="border: 1px solid #1E5A8C; border-radius: 6px; padding: 8px;">
        <div style="text-align: center; border-bottom: 1px solid #1E5A8C; padding-bottom: 6px; margin-bottom: 10px;">
            <span style="font-size: 10.5pt; font-weight: bold;">
                رقم: <span dir="ltr">{{ $num }}-R/S</span>
                &nbsp;|&nbsp; التاريخ: <span dir="ltr">{{ $dateText }}</span>
                &nbsp;|&nbsp; {{ $clientName }}
            </span>
        </div>

        @foreach(['receipt' => 'الإيصالات', 'additional' => 'خدمات بياتة'] as $sectionKey => $sectionTitle)
            @php $sg = $groups[$sectionKey]; @endphp
            @if(count($sg['rows']) > 0)
                <div style="border: 1px solid #1E5A8C; border-radius: 6px; padding: 8px; margin-bottom: 10px;">
                    <div style="background-color: #ffffff; border: 1px solid #1E5A8C; border-radius: 6px; padding: 6px 10px; margin-bottom: 6px;">
                        <table class="layout" style="direction: ltr;">
                            <tr>
                                <td style="text-align: left; font-weight: bold; font-size: 9pt; width: 40%; color: #000000;"><span dir="ltr">{{ $sg['number'] }}</span></td>
                                <td style="text-align: right; font-weight: bold; font-size: 11pt; color: #000000;">{{ $sectionTitle }}</td>
                            </tr>
                        </table>
                    </div>

                    <table class="layout" style="border: 1px solid #1E5A8C; direction: ltr;">
                        <thead>
                            <tr style="background-color: #ffffff;">
                                <th style="width: 100px; padding: 5px; border: 1px solid #1E5A8C; text-align: center; font-size: 9pt; color: #000000;">التكلفة</th>
                                <th style="padding: 5px 8px; border: 1px solid #1E5A8C; text-align: right; font-size: 9pt; color: #000000;">{{ $sectionTitle }}</th>
                                <th style="width: 28px; padding: 5px; border: 1px solid #1E5A8C; text-align: center; font-size: 9pt; color: #000000;">م</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sg['rows'] as $row)
                                <tr>
                                    <td style="border: 1px solid #1E5A8C; text-align: center; font-weight: bold; padding: 5px; vertical-align: top; font-size: 9.5pt;"><span class="amount">{{ $row['amount'] }}</span></td>
                                    <td style="border: 1px solid #1E5A8C; padding: 5px 8px; vertical-align: top; text-align: right;">
                                        @include('admin.bookings.booking-invoices.pdf-row-body', ['row' => $row])
                                    </td>
                                    <td style="border: 1px solid #1E5A8C; text-align: center; font-weight: bold; padding: 5px; vertical-align: top; font-size: 9pt;">{{ $row['no'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div style="background-color: #ffffff; border: 1px solid #1E5A8C; border-radius: 6px; padding: 6px; margin-top: 6px;">
                        <div style="background-color: #ffffff; border: 1px solid #1E5A8C; border-radius: 6px; padding: 7px 10px;">
                            <table class="layout" style="direction: ltr;">
                                <tr>
                                    <td style="color: #000000; font-weight: bold; font-size: 13pt; text-align: left; width: 40%;"><span class="amount">{{ number_format($sg['total'], 2) }} {{ $symbol }}</span></td>
                                    <td style="color: #000000; font-weight: bold; font-size: 11pt; text-align: right;">الإجمالي الفرعي:</td>
                                </tr>
                                @if(! $isUsdInvoice && $sg['usd_subtotal'] > 0)
                                    <tr>
                                        <td style="color: #000000; font-weight: bold; font-size: 10.5pt; text-align: left; padding-top: 3px;"><span class="amount">{{ number_format($sg['usd_subtotal'], 2) }} $</span></td>
                                        <td style="color: #000000; font-weight: bold; font-size: 9.5pt; text-align: right; padding-top: 3px;">بنود الدولار في هذا القسم:</td>
                                    </tr>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach

        <div style="border: 1px solid #1E5A8C; padding: 8px 12px;">
            <table class="layout" style="direction: ltr;">
                <tr>
                    <td style="text-align: left; font-weight: bold; font-size: 12pt; width: 36%;"><span class="amount">{{ number_format($attachmentsSubtotal, 2) }} {{ $symbol }}</span></td>
                    <td style="text-align: right; font-weight: bold; font-size: 10.5pt;">{{ $hasAdditional ? 'إجمالي الملحقات (إيصالات + بياتة)' : 'إجمالي الإيصالات' }}</td>
                </tr>
                @if($discount > 0 || $addition > 0)
                    @if($discount > 0)
                        <tr>
                            <td style="text-align: left; font-weight: bold; font-size: 11pt; padding-top: 5px;"><span class="amount">− {{ number_format($discount, 2) }} {{ $symbol }}</span></td>
                            <td style="text-align: right; font-weight: bold; font-size: 10pt; padding-top: 5px;">خصم تجاري (على إجمالي الفاتورة)</td>
                        </tr>
                    @endif
                    @if($addition > 0)
                        <tr>
                            <td style="text-align: left; font-weight: bold; font-size: 11pt; padding-top: 5px;"><span class="amount">+ {{ number_format($addition, 2) }} {{ $symbol }}</span></td>
                            <td style="text-align: right; font-weight: bold; font-size: 10pt; padding-top: 5px;">إضافة (على إجمالي الفاتورة)</td>
                        </tr>
                    @endif
                    @if(! empty($adjustmentReason))
                        <tr>
                            <td colspan="2" style="text-align: right; font-size: 8.5pt; color: #495057; padding-top: 3px;">السبب: {{ $adjustmentReason }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="text-align: left; font-weight: bold; font-size: 12pt; border-top: 1px solid #000000; padding-top: 5px;"><span class="amount">{{ number_format($combinedTotal, 2) }} {{ $symbol }}</span></td>
                        <td style="text-align: right; font-weight: bold; font-size: 10pt; border-top: 1px solid #000000; padding-top: 5px;">الإجمالي النهائي بعد التسوية</td>
                    </tr>
                @endif
            </table>
        </div>
    </div>
@endif
