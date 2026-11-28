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
@endphp
<style>
    body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #212529; }
    table { border-collapse: collapse; width: 100%; }
    .lh td { padding: 4px 6px; }
    .grid th { background-color: #DC143C; color: #fff; padding: 5px 6px; font-size: 9pt; border: 1px solid #b0102f; }
    .grid.bw th { background-color: #e0e0e0; color: #000; border: 1px solid #000; }
    .grid td { padding: 5px 6px; border: 1px solid #dee2e6; vertical-align: top; font-size: 8.5pt; }
    .grid.bw td { border: 1px solid #000; }
    .num { text-align: center; font-weight: bold; background-color: #f8f9fa; width: 30px; }
    .amt { text-align: center; font-weight: bold; color: #1e7e34; width: 105px; background-color: #f8f9fa; }
    .title { font-weight: bold; font-size: 9.5pt; }
    .muted { color: #555; font-size: 8pt; }
    .note { background-color: #fff3cd; color: #856404; font-size: 8pt; padding: 2px 4px; }
    .tot td { padding: 5px 8px; font-size: 10pt; }
    .box { border: 1px solid #dee2e6; padding: 5px 8px; }
</style>

{{-- ============ الصفحة 1: الفاتورة الضريبية ============ --}}
<table class="lh" style="border: 1px solid #000; border-bottom: 2px solid #8B4513; margin-bottom: 6px;">
    <tr>
        <td style="width: 70%; text-align: right; vertical-align: middle;">
            <div style="color: #DC143C; font-size: 15pt; font-weight: bold;">{{ $displayName }}</div>
            <div style="font-size: 9pt;">لنقل الحاويات</div>
            @if($commercialRegister)
                <div class="muted">السجل التجاري: {{ $commercialRegister }}</div>
            @endif
            @if($privateTaxNo)
                <div class="muted">ب.ض: {{ $privateTaxNo }}</div>
            @endif
        </td>
        <td style="width: 30%; text-align: left; vertical-align: middle;">
            @if($logoSrc)
                <img src="{{ $logoSrc }}" style="max-width: 90px; max-height: 55px;" />
            @else
                <span style="color: #DC143C; font-weight: bold; font-size: 14pt;">LEADER</span>
                <span style="color: #333; font-weight: bold; font-size: 10pt;"> FOR TRANS</span>
            @endif
        </td>
    </tr>
</table>

<table style="background-color: #DC143C; margin-bottom: 6px;">
    <tr>
        <td style="padding: 6px 10px; color: #fff; font-weight: bold; font-size: 11pt; text-align: right;">
            فاتورة - {{ $clientName }}
        </td>
        <td style="padding: 6px 10px; color: #fff; font-size: 9pt; text-align: left; width: 40%;">
            فاتورة رقم: <b>{{ $invoice->invoice_number }}</b> &nbsp;|&nbsp; التاريخ: {{ $dateText }}
        </td>
    </tr>
</table>

<table style="margin-bottom: 8px;">
    <tr>
        <td class="box" style="width: 50%; vertical-align: top;">
            <div><b>عناية:</b> {{ $booking->employee?->name ?? $clientName }}</div>
            @if($clientTaxNo)
                <div><b>الرقم الضريبي:</b> {{ $clientTaxNo }}</div>
            @endif
            <div><b>الخط الملاحي:</b> {{ $booking->shippingAgent->title ?? '' }}</div>
        </td>
        <td class="box" style="width: 50%; vertical-align: top;">
            <div><b>اسم المصنع:</b> {{ $factoryName }}</div>
            <div><b>رقم الحجز:</b> {{ $booking->booking_number ?? '' }}</div>
            <div><b>رقم الشهادة:</b> {{ $booking->certificate_number ?? '' }}</div>
        </td>
    </tr>
</table>

@php $g = $groups['tax']; @endphp
<div style="text-align: left; direction: ltr; font-weight: bold; font-size: 9pt; margin-bottom: 3px;">{{ $g['number'] }}</div>
<table class="grid">
    <thead>
        <tr>
            <th style="width: 30px;">م</th>
            <th style="text-align: right;">تفاصيل الفاتورة</th>
            <th style="width: 105px;">التكلفة</th>
        </tr>
    </thead>
    <tbody>
        @forelse($g['rows'] as $row)
            <tr>
                <td class="num">{{ $row['no'] }}</td>
                <td>
                    <div class="title">{{ $row['title'] }}</div>
                    @foreach($row['details'] as $line)
                        <div class="muted">{{ $line }}</div>
                    @endforeach
                    @if($row['note'])
                        <div class="note">ملاحظات: {{ $row['note'] }}</div>
                    @endif
                </td>
                <td class="amt">{{ $row['amount'] }}</td>
            </tr>
        @empty
            <tr><td class="num">1</td><td style="text-align: center; color: #6c757d;">لا توجد بنود</td><td class="amt">-</td></tr>
        @endforelse
    </tbody>
</table>

<table class="tot" style="margin-top: 6px; background-color: #f8f9fa; border: 1px solid #dee2e6;">
    <tr>
        <td style="text-align: right; font-weight: bold;">الإجمالي الفرعي:</td>
        <td style="text-align: left; font-weight: bold;">{{ number_format($g['subtotal'], 2) }} {{ $symbol }}</td>
    </tr>
    <tr>
        <td style="text-align: right; font-weight: bold;">ضريبة القيمة المضافة ({{ $invoice->value_added_tax ?? 0 }}%):</td>
        <td style="text-align: left; font-weight: bold; color: #1e7e34;">{{ number_format($g['vat'], 2) }} {{ $symbol }}</td>
    </tr>
    <tr style="background-color: #DC143C; color: #fff;">
        <td style="text-align: right; font-weight: bold; color: #fff; font-size: 11pt;">إجمالي الفاتورة:</td>
        <td style="text-align: left; font-weight: bold; color: #fff; font-size: 12pt;">{{ number_format($g['total'], 2) }} {{ $symbol }}</td>
    </tr>
    @if(\App\Support\InvoiceCurrency::isUsd($currency) === false && $g['usd_subtotal'] > 0)
        <tr>
            <td style="text-align: right;">بنود الدولار في هذا القسم:</td>
            <td style="text-align: left; font-weight: bold;">{{ number_format($g['usd_subtotal'], 2) }} $</td>
        </tr>
    @endif
</table>

{{-- ============ الصفحة 2: الإيصالات + خدمات بياتة ============ --}}
@if($hasAttachmentsPage)
    <pagebreak />

    <table style="border-bottom: 2px solid #000; margin-bottom: 8px;">
        <tr>
            <td style="text-align: center; font-weight: bold; font-size: 10pt; padding: 4px;">
                رقم: {{ $invoice->invoice_number }}-R/S &nbsp;|&nbsp; التاريخ: {{ $dateText }}
                &nbsp;|&nbsp; {{ $clientName }}
            </td>
        </tr>
    </table>

    @foreach(['receipt' => 'الإيصالات', 'additional' => 'خدمات بياتة'] as $sectionKey => $sectionTitle)
        @php $sg = $groups[$sectionKey]; @endphp
        @if(count($sg['rows']) > 0)
            <table style="margin-bottom: 4px;">
                <tr>
                    <td style="background-color: #e0e0e0; font-weight: bold; padding: 5px 8px; text-align: right;">{{ $sectionTitle }}</td>
                    <td style="background-color: #e0e0e0; font-weight: bold; padding: 5px 8px; text-align: left; direction: ltr;">{{ $sg['number'] }}</td>
                </tr>
            </table>
            <table class="grid bw">
                <thead>
                    <tr>
                        <th style="width: 30px;">م</th>
                        <th style="text-align: right;">{{ $sectionTitle }}</th>
                        <th style="width: 105px;">التكلفة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sg['rows'] as $row)
                        <tr>
                            <td class="num">{{ $row['no'] }}</td>
                            <td>
                                <div class="title">{{ $row['title'] }}</div>
                                @foreach($row['details'] as $line)
                                    <div class="muted">{{ $line }}</div>
                                @endforeach
                                @if($row['note'])
                                    <div class="note">ملاحظات: {{ $row['note'] }}</div>
                                @endif
                                @if($row['has_image'])
                                    <div class="muted" style="color: #8B0000;">الإيصال مرفق في صفحات المرفقات</div>
                                @endif
                            </td>
                            <td class="amt">{{ $row['amount'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <table class="tot" style="margin: 4px 0 10px; background-color: #f8f9fa; border: 1px solid #dee2e6;">
                <tr>
                    <td style="text-align: right; font-weight: bold;">الإجمالي الفرعي:</td>
                    <td style="text-align: left; font-weight: bold;">{{ number_format($sg['total'], 2) }} {{ $symbol }}</td>
                </tr>
                @if(\App\Support\InvoiceCurrency::isUsd($currency) === false && $sg['usd_subtotal'] > 0)
                    <tr>
                        <td style="text-align: right;">بنود الدولار في هذا القسم:</td>
                        <td style="text-align: left; font-weight: bold;">{{ number_format($sg['usd_subtotal'], 2) }} $</td>
                    </tr>
                @endif
            </table>
        @endif
    @endforeach

    <table class="tot" style="border: 2px solid #000;">
        <tr>
            <td style="text-align: right; font-weight: bold;">{{ $hasAdditional ? 'إجمالي الملحقات (إيصالات + بياتة)' : 'إجمالي الإيصالات' }}</td>
            <td style="text-align: left; font-weight: bold;">{{ number_format($attachmentsSubtotal, 2) }} {{ $symbol }}</td>
        </tr>
        @if($discount > 0 || $addition > 0)
            @if($discount > 0)
                <tr>
                    <td style="text-align: right; font-weight: bold;">خصم تجاري (على إجمالي الفاتورة)</td>
                    <td style="text-align: left; font-weight: bold;">− {{ number_format($discount, 2) }} {{ $symbol }}</td>
                </tr>
            @endif
            @if($addition > 0)
                <tr>
                    <td style="text-align: right; font-weight: bold;">إضافة (على إجمالي الفاتورة)</td>
                    <td style="text-align: left; font-weight: bold;">+ {{ number_format($addition, 2) }} {{ $symbol }}</td>
                </tr>
            @endif
            @if(!empty($adjustmentReason))
                <tr>
                    <td colspan="2" class="muted" style="text-align: right;">السبب: {{ $adjustmentReason }}</td>
                </tr>
            @endif
            <tr style="border-top: 1px solid #000;">
                <td style="text-align: right; font-weight: bold;">الإجمالي النهائي بعد التسوية</td>
                <td style="text-align: left; font-weight: bold;">{{ number_format($combinedTotal, 2) }} {{ $symbol }}</td>
            </tr>
        @endif
    </table>
@endif
