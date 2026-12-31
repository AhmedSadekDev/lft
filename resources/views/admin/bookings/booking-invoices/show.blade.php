<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link href="https://fonts.gstatic.com" rel="preconnect" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Cairo', sans-serif;
            background: #f5f5f5;
            padding: 10px;
            margin: 0;
            overflow-x: hidden;
            overflow-y: auto;
        }

        @media print {
            html, body {
                background: #fff !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            .print-btn, .buttons-container, .invoices-container { display: none !important; }

            /* auto left/right is invalid and causes clipping on many printers */
            @page {
                size: A4 portrait;
                margin: 8mm 7mm 12mm 7mm;
            }

            .letterhead-header {
                position: relative !important;
                display: block !important;
                visibility: visible !important;
                width: 100% !important;
                max-width: 100% !important;
                background-color: #fff !important;
                padding: 8px 10px !important;
                margin: 0 0 8px 0 !important;
                border: 1px solid #000 !important;
                border-bottom: 2px solid #8B4513 !important;
                page-break-inside: avoid !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }

            .logo-container {
                min-width: 0 !important;
                max-width: 220px !important;
            }

            .logo-container img,
            .logo-container svg,
            .logo-image {
                max-width: 200px !important;
                max-height: 110px !important;
                width: auto !important;
                height: auto !important;
                object-fit: contain !important;
                image-rendering: auto !important;
            }

            .invoice-wrapper {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                flex: none !important;
                min-width: 0 !important;
            }

            .print,
            #printableAreaDetailed,
            #printableAreaCombined {
                box-shadow: none !important;
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                overflow: visible !important;
            }

            img {
                max-width: 100% !important;
                height: auto !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                word-wrap: break-word !important;
            }

            /* Allow section tables to split across pages — avoid leaves page 1 blank. */
            .invoice-section-block { page-break-inside: auto; }

            .detailed-page-break {
                page-break-before: always;
                break-before: page;
            }

            /* الصفحة الثانية: الهيدر ظاهر، والفوتر والعلامة المائية مخفيان */
            body.print-detailed .attachments-print-page .letterhead-footer,
            body.print-detailed .attachments-print-page .watermark {
                display: none !important;
            }

            body.print-combined .letterhead-header,
            body.print-combined .letterhead-footer,
            body.print-combined .watermark {
                display: none !important;
            }

            body.print-combined,
            body.print-combined *,
            body.print-detailed .attachments-print-page,
            body.print-detailed .attachments-print-page * {
                color: #000 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            body.print-combined div,
            body.print-combined td,
            body.print-combined th,
            body.print-combined span,
            body.print-combined p,
            body.print-detailed .attachments-print-page div,
            body.print-detailed .attachments-print-page td,
            body.print-detailed .attachments-print-page th,
            body.print-detailed .attachments-print-page span,
            body.print-detailed .attachments-print-page p {
                background-color: #fff !important;
                background-image: none !important;
            }

            body.print-combined table,
            body.print-detailed .attachments-print-page table {
                border: 1px solid #000 !important;
            }

            body.print-combined table th,
            body.print-detailed .attachments-print-page table th {
                background-color: #e0e0e0 !important;
                border: 1px solid #000 !important;
                color: #000 !important;
            }

            body.print-combined table td,
            body.print-detailed .attachments-print-page table td {
                border: 1px solid #000 !important;
            }
        }

        .print-btn {
            background: linear-gradient(135deg, #DC143C 0%, #B22222 100%);
            color: #fff;
            font-family: 'Cairo', sans-serif;
            display: inline-block;
            font-weight: 600;
            border: none;
            padding: 12px 24px;
            font-size: 15px;
            border-radius: 8px;
            cursor: pointer;
            margin: 8px;
            box-shadow: 0 4px 15px rgba(220, 20, 60, 0.3);
        }

        .print-btn.secondary {
            background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            box-shadow: 0 4px 15px rgba(73, 80, 87, 0.3);
        }

        .print-btn.danger-muted {
            background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
        }

        .buttons-container {
            text-align: center;
            margin-bottom: 15px;
        }

        .invoices-container {
            display: flex;
            gap: 15px;
            align-items: flex-start;
            justify-content: center;
            flex-wrap: wrap;
            margin: 0 auto;
            max-width: 96%;
            padding: 0;
        }

        .invoice-wrapper {
            flex: 1;
            min-width: 42%;
            max-width: 48%;
        }

        @media (max-width: 1200px) {
            .invoice-wrapper {
                min-width: 100%;
                max-width: 100%;
            }
        }

        table { border-collapse: collapse; }
        table tbody tr:nth-child(odd) { background-color: #fff; }
        table tbody tr:nth-child(even) { background-color: #f8f9fa; }
    </style>
    <title>Invoice {{ $invoice->invoice_number ?? '' }}</title>
</head>

<body>
    @php
        $hasPayments = $invoice->invoicePayments()->exists();
        $taxGroup = $taxGroup ?? $printData['tax'];
        $receiptGroup = $receiptGroup ?? $printData['receipt'];
        $additionalGroup = $additionalGroup ?? $printData['additional'];
        $combinedItems = $combinedItems ?? $printData['combined_items'];
        $combinedTotal = $combinedTotal ?? $printData['combined_total'];
        $hasAdditionalItems = collect($additionalGroup['items'] ?? [])->isNotEmpty();
        $hasReceiptItems = collect($receiptGroup['items'] ?? [])->isNotEmpty();
        $usdInvoice = $printData['usd_invoice'] ?? ['items' => collect(), 'total' => 0, 'number' => ''];
        $hasUsdInvoice = collect($usdInvoice['items'] ?? [])->isNotEmpty() && (float) ($usdInvoice['total'] ?? 0) > 0;
        $hasEgpAttachments = $hasReceiptItems || $hasAdditionalItems;
        $attachmentsSubtotal = (float) ($receiptGroup['total'] ?? 0) + (float) ($additionalGroup['total'] ?? 0);
        $commercialDiscount = (float) ($printData['commercial_discount'] ?? ($invoice->isAdditionAdjustment() ? 0 : $invoice->commercialAdjustmentAmount()));
        $commercialAddition = (float) ($printData['commercial_addition'] ?? ($invoice->isAdditionAdjustment() ? $invoice->commercialAdjustmentAmount() : 0));
        $adjustmentReason = $printData['adjustment_reason'] ?? $invoice->adjustment_reason;
        $attachmentsTotalLabel = $hasAdditionalItems
            ? 'إجمالي الملحقات (إيصالات + بياتة)'
            : 'إجمالي الإيصالات';
    @endphp

    <div class="buttons-container">
        <button type="button" class="btn print-btn" onclick="printInvoiceMode('printableAreaDetailed', false, true)">
            طباعة فاتورة مفصلة (I ثم R+S)
        </button>
        <button type="button" class="btn print-btn secondary" onclick="printInvoiceMode('printableAreaCombined', true, false)">
            طباعة كشف حساب (مجمّع)
        </button>
        @if($hasUsdInvoice)
            <button type="button" class="btn print-btn secondary" onclick="printInvoiceMode('printableAreaUsd', false, false)">
                طباعة فاتورة الدولار
            </button>
        @endif
        <a href="{{ route('booking-invoices.download-pdf', $invoice) }}" class="btn print-btn secondary">
            تحميل PDF (الفاتورة + كل الصور)
        </a>
        @if($commercialDiscount > 0 || $commercialAddition > 0)
            <a href="{{ route('booking-invoices.adjustment-notice', $invoice) }}" class="btn print-btn secondary" target="_blank">
                طباعة {{ $commercialAddition > 0 ? 'إشعار إضافة' : 'إشعار خصم' }}
            </a>
        @endif
        @if (!$hasPayments)
            <form method="POST"
                  action="{{ route('booking-invoices.destroy', ['booking_invoice' => $invoice->id]) }}"
                  style="display:inline-block;"
                  onsubmit="return confirm('هل أنت متأكد من حذف الفاتورة؟');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn print-btn danger-muted">حذف الفاتورة</button>
            </form>
        @endif
    </div>

    <div class="invoices-container">
        {{-- الصفحة 1: الفاتورة الضريبية فقط (مع هيدر) --}}
        <div class="invoice-wrapper">
            <div class="print" id="printableAreaDetailedTax"
                 style="width: 100%; margin: 0; padding: 12px 16px; border: 1px solid #1E5A8C; border-radius: 6px; background: #fff;">
                <div class="invoice" style="overflow: visible;">
                    @include('admin.components.booking-invoices.printing.letterhead', [
                        'document_title' => __('admin.invoice'),
                        'document_number' => $invoice->invoice_number,
                    ])

                    @include('admin.components.booking-invoices.printing.section-block', [
                        'group' => $taxGroup,
                        'border_color' => '#1E5A8C',
                        'table_title' => 'تفاصيل الفاتورة',
                        'hide_title' => true,
                        'row_context' => 'tax',
                    ])
                </div>
            </div>
        </div>

        {{-- الصفحة 2: الإيصالات + خدمات بياتة --}}
        @if($hasEgpAttachments)
        <div class="invoice-wrapper">
            <div class="print attachments-print-page" id="printableAreaDetailedAttachments"
                 style="width: 100%; margin: 0; padding: 12px 16px; border: 1px solid #1E5A8C; border-radius: 6px; background: #fff;">
                <div class="invoice" style="overflow: visible;">
                    @include('admin.components.booking-invoices.printing.letterhead', [
                        'document_title' => 'إيصالات',
                        'document_number' => ($invoice->invoice_number ?? '') . '-R/S',
                        'attachment_print' => true,
                    ])

                    @if ($hasReceiptItems)
                        @include('admin.components.booking-invoices.printing.section-block', [
                            'group' => $receiptGroup,
                            'border_color' => '#1E5A8C',
                            'table_title' => 'الإيصالات',
                            'section_title' => 'الإيصالات',
                            'bw' => true,
                            'row_context' => 'receipt',
                        ])
                    @endif

                    @if ($hasAdditionalItems)
                        @include('admin.components.booking-invoices.printing.section-block', [
                            'group' => $additionalGroup,
                            'border_color' => '#1E5A8C',
                            'table_title' => 'خدمات بياتة',
                            'section_title' => 'خدمات بياتة',
                            'bw' => true,
                            'row_context' => 'additional',
                        ])
                    @endif

                    <div style="margin-top: 10px; border: 1px solid #1E5A8C; padding: 10px 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span style="font-weight: 700; font-size: 13px;">{{ $attachmentsTotalLabel }}</span>
                            <span style="font-weight: 700; font-size: 15px;">{{ number_format($attachmentsSubtotal, 2) }} ج.م</span>
                        </div>
                        @include('admin.components.booking-invoices.printing.grand-adjustment-lines', [
                            'commercialDiscount' => $commercialDiscount,
                            'commercialAddition' => $commercialAddition,
                            'combinedTotal' => $combinedTotal,
                            'adjustmentReason' => $adjustmentReason,
                            'symbol' => 'ج.م',
                        ])
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($hasUsdInvoice)
        <div class="invoice-wrapper">
            @include('admin.components.booking-invoices.printing.usd-invoice', [
                'invoice' => $invoice,
                'printData' => $printData,
                'usdInvoice' => $usdInvoice,
            ])
        </div>
        @endif
    </div>

    {{-- محتوى الطباعة المفصلة الموحّد (صفحة 1 ثم صفحة 2) --}}
    <div style="display: none;" aria-hidden="true">
        <div id="printableAreaDetailed">
            <div class="tax-print-page">
                @include('admin.components.booking-invoices.printing.letterhead', [
                    'document_title' => __('admin.invoice'),
                    'document_number' => $invoice->invoice_number,
                ])
                @include('admin.components.booking-invoices.printing.section-block', [
                    'group' => $taxGroup,
                    'border_color' => '#1E5A8C',
                    'table_title' => 'تفاصيل الفاتورة',
                    'hide_title' => true,
                    'row_context' => 'tax',
                ])
            </div>

            @if($hasEgpAttachments)
            <div class="attachments-print-page detailed-page-break" style="padding-top: 12px;">
                @include('admin.components.booking-invoices.printing.letterhead', [
                    'document_title' => 'إيصالات',
                    'document_number' => ($invoice->invoice_number ?? '') . '-R/S',
                    'attachment_print' => true,
                ])

                @if ($hasReceiptItems)
                    @include('admin.components.booking-invoices.printing.section-block', [
                        'group' => $receiptGroup,
                        'border_color' => '#1E5A8C',
                        'table_title' => 'الإيصالات',
                        'section_title' => 'الإيصالات',
                        'bw' => true,
                        'row_context' => 'receipt',
                    ])
                @endif

                @if ($hasAdditionalItems)
                    @include('admin.components.booking-invoices.printing.section-block', [
                        'group' => $additionalGroup,
                        'border_color' => '#1E5A8C',
                        'table_title' => 'خدمات بياتة',
                        'section_title' => 'خدمات بياتة',
                        'bw' => true,
                        'row_context' => 'additional',
                    ])
                @endif

                <div style="margin-top: 10px; border: 1px solid #1E5A8C; padding: 10px 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-weight: 700; font-size: 13px;">{{ $attachmentsTotalLabel }}</span>
                        <span style="font-weight: 700; font-size: 15px;">{{ number_format($attachmentsSubtotal, 2) }} ج.م</span>
                    </div>
                    @include('admin.components.booking-invoices.printing.grand-adjustment-lines', [
                        'commercialDiscount' => $commercialDiscount,
                        'commercialAddition' => $commercialAddition,
                        'combinedTotal' => $combinedTotal,
                        'adjustmentReason' => $adjustmentReason,
                        'symbol' => 'ج.م',
                    ])
                </div>
            </div>
            @endif

            @if($hasUsdInvoice)
            <div class="detailed-page-break" style="padding-top: 12px;">
                @include('admin.components.booking-invoices.printing.usd-invoice', [
                    'invoice' => $invoice,
                    'printData' => $printData,
                    'usdInvoice' => $usdInvoice,
                ])
            </div>
            @endif
        </div>
    </div>

    @if($hasUsdInvoice)
    <div style="display: none;" aria-hidden="true">
        <div id="printableAreaUsd">
            @include('admin.components.booking-invoices.printing.usd-invoice', [
                'invoice' => $invoice,
                'printData' => $printData,
                'usdInvoice' => $usdInvoice,
            ])
        </div>
    </div>
    @endif

    {{-- Combined / statement print --}}
    <div class="invoice-wrapper" style="display: none;" aria-hidden="true">
        <div class="print" id="printableAreaCombined"
             style="width: 100%; margin: 0; padding: 12px 16px; background: #fff; border: 1px solid #1E5A8C; border-radius: 6px;">
            <div class="invoice" style="overflow: visible;">
                {{-- Company / booking data + invoice number (same block as the invoice paper) --}}
                <div style="margin-bottom: 12px; border-bottom: 1px solid #1E5A8C; padding-bottom: 8px;">
                    @include('admin.components.booking-invoices.printing.letterhead', [
                        'document_title' => 'كشف حساب',
                        'document_number' => $invoice->invoice_number,
                    ])
                </div>

                @include('admin.components.booking-invoices.printing.table.layout', [
                    'items' => $combinedItems,
                    'table_title_override' => 'البنود',
                    'bw' => true,
                    'empty_message' => $combinedItems->isEmpty(),
                    'row_context' => null,
                ])

                <div style="margin-top: 10px; border: 1px solid #1E5A8C; padding: 10px 12px;">
                    @include('admin.components.booking-invoices.printing.grand-adjustment-lines', [
                        'commercialDiscount' => $commercialDiscount,
                        'commercialAddition' => $commercialAddition,
                        'combinedTotal' => $combinedTotal,
                        'adjustmentReason' => $adjustmentReason,
                        'symbol' => 'ج.م',
                    ])
                    @if($commercialDiscount <= 0 && $commercialAddition <= 0)
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span style="font-weight: 700; font-size: 14px;">الإجمالي</span>
                            <span style="font-weight: 700; font-size: 16px;">{{ number_format($combinedTotal, 2) }} ج.م</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <script>
        function printInvoiceMode(divName, combined, detailed) {
            var source = document.getElementById(divName);
            if (!source) return;

            var pageCss =
                '@page { size: A4 portrait; margin: 10mm 8mm 12mm 8mm; }' +
                'html, body { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #fff !important;' +
                ' font-family: Cairo, Arial, sans-serif; direction: rtl;' +
                ' -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; color-adjust: exact !important; }' +
                '.letterhead-footer, .watermark { display: none !important; }' +
                '.letterhead-header { width: 100% !important; max-width: 100% !important; box-sizing: border-box !important;' +
                ' padding: 6px 8px !important; margin: 0 0 8px 0 !important; }' +
                '.logo-image, .logo-container img, .logo-container svg { max-width: 200px !important; max-height: 110px !important;' +
                ' width: auto !important; height: auto !important; object-fit: contain !important; }' +
                '.invoice-title-banner { background: #fff !important; border: 1px solid #1E5A8C !important; color: #000 !important; }' +
                '.invoice-title-banner h2, .invoice-title-banner span { color: #000 !important; }' +
                '.company-print-name { color: #000 !important; }' +
                'table { width: 100% !important; max-width: 100% !important; table-layout: fixed !important; border-collapse: collapse; word-wrap: break-word; }' +
                '.print-sheet { width: 100% !important; max-width: 100% !important; box-sizing: border-box !important; }';

            if (combined) {
                pageCss +=
                    'div, td, th, span, p, h2 { background: #fff !important; background-image: none !important; color: #000 !important; }' +
                    '.letterhead-header { border: 1px solid #1E5A8C !important; }' +
                    '.company-print-name { color: #000 !important; }' +
                    '.invoice-title-banner { border: 1px solid #1E5A8C !important; }' +
                    'table { border: 1px solid #1E5A8C !important; }' +
                    'table th { background: #fff !important; border: 1px solid #1E5A8C !important; color: #000 !important; }' +
                    'table td { border: 1px solid #1E5A8C !important; }';
            }

            if (detailed) {
                pageCss +=
                    '.detailed-page-break { page-break-before: always; break-before: page; }' +
                    '.attachments-print-page, .attachments-print-page * { color: #000 !important; }' +
                    '.attachments-print-page div, .attachments-print-page td, .attachments-print-page th,' +
                    '.attachments-print-page span, .attachments-print-page p { background: #fff !important; background-image: none !important; }' +
                    '.attachments-print-page table { border: 1px solid #1E5A8C !important; }' +
                    '.attachments-print-page table th { background: #fff !important; border: 1px solid #1E5A8C !important; color: #000 !important; }' +
                    '.attachments-print-page table td { border: 1px solid #1E5A8C !important; }';
            }

            var frame = document.createElement('iframe');
            frame.style.position = 'fixed';
            frame.style.right = '0';
            frame.style.bottom = '0';
            frame.style.width = '0';
            frame.style.height = '0';
            frame.style.border = '0';
            frame.setAttribute('aria-hidden', 'true');
            document.body.appendChild(frame);

            var doc = frame.contentDocument || frame.contentWindow.document;
            doc.open();
            doc.write('<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8">' +
                '<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">' +
                '<style>' + pageCss + '</style></head><body>' +
                '<div class="print-sheet">' + source.innerHTML + '</div>' +
                '</body></html>');
            doc.close();

            var cleanup = function () {
                if (frame && frame.parentNode) {
                    frame.parentNode.removeChild(frame);
                }
            };

            var triggerPrint = function () {
                try {
                    frame.contentWindow.focus();
                    frame.contentWindow.print();
                } finally {
                    setTimeout(cleanup, 500);
                }
            };

            var images = Array.prototype.slice.call(doc.images || []);
            if (!images.length) {
                setTimeout(triggerPrint, 100);
                return;
            }

            var pending = images.length;
            var settled = function () {
                pending -= 1;
                if (pending <= 0) {
                    setTimeout(triggerPrint, 80);
                }
            };

            images.forEach(function (img) {
                if (img.complete) {
                    settled();
                    return;
                }
                img.addEventListener('load', settled, { once: true });
                img.addEventListener('error', settled, { once: true });
            });
        }
    </script>
</body>

</html>
