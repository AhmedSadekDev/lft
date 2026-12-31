@php
    $supplierInvoicePaymentField = $supplierInvoicePaymentField ?? 'payment_type';
    $supplierInvoicePaymentValue = $supplierInvoicePaymentValue ?? 'supplier';
    $supplierInvoiceAmountField = $supplierInvoiceAmountField ?? 'price';
    $supplierInvoiceFallbackNumber = $supplierInvoiceFallbackNumber ?? '';
    $supplierInvoiceExcludeReceiptId = $supplierInvoiceExcludeReceiptId ?? null;
    $supplierInvoiceExcludeBookingServiceId = $supplierInvoiceExcludeBookingServiceId ?? null;
@endphp

<div class="col-md-12" id="supplier_invoice_total_wrap" style="display: none;">
    <div class="alert alert-light border mb-0" id="supplier_invoice_total_box">
        <div class="font-weight-bold mb-2">مجموع فاتورة المورد</div>
        <div id="supplier_invoice_total_status" class="text-muted">اكتب رقم فاتورة المورد عشان يظهر مجموع البنود المسجّلة عليها.</div>
        <div id="supplier_invoice_total_body" style="display: none;">
            <div class="mb-2">رقم الفاتورة: <strong id="supplier_invoice_total_number"></strong></div>
            <div id="supplier_invoice_total_saved"></div>
            <div id="supplier_invoice_total_current"></div>
            <div class="mt-2 font-weight-bold" id="supplier_invoice_total_after"></div>
            <div class="text-muted mt-1">طابق المجموع ده مع فاتورة المورد قبل الحفظ.</div>
            <ul class="mb-0 mt-2 pr-4" id="supplier_invoice_total_lines"></ul>
        </div>
    </div>
</div>

@push('js')
<script>
(function () {
    var config = {
        url: @json(route('suppliers.invoice_total')),
        paymentField: @json($supplierInvoicePaymentField),
        paymentValue: @json($supplierInvoicePaymentValue),
        amountField: @json($supplierInvoiceAmountField),
        fallbackNumber: @json($supplierInvoiceFallbackNumber),
        excludeReceiptId: @json($supplierInvoiceExcludeReceiptId),
        excludeBookingServiceId: @json($supplierInvoiceExcludeBookingServiceId)
    };
    var timer = null;
    var requestId = 0;
    var lastSummary = null;

    function money(amount, currency) {
        var formatted = Number(amount || 0).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        return formatted + (currency === 'USD' ? ' $' : ' ج.م');
    }

    function currentAmount() {
        return parseFloat($('#' + config.amountField).val()) || 0;
    }

    function currentCurrency() {
        return $('#currency').val() === 'USD' ? 'USD' : 'EGP';
    }

    function invoiceNumber() {
        var typed = $.trim($('#supplier_invoice_number').val() || '');
        if (typed !== '') {
            return typed;
        }
        return $.trim(config.fallbackNumber || '');
    }

    function supplierSelected() {
        return $('#' + config.paymentField).val() === config.paymentValue && $('#supplier_id').val();
    }

    function hideBox() {
        $('#supplier_invoice_total_wrap').hide();
        lastSummary = null;
    }

    function render() {
        if (!lastSummary) {
            return;
        }

        var currency = currentCurrency();
        var current = currentAmount();
        var savedEgp = Number(lastSummary.totals.EGP || 0);
        var savedUsd = Number(lastSummary.totals.USD || 0);
        var afterEgp = savedEgp + (currency === 'EGP' ? current : 0);
        var afterUsd = savedUsd + (currency === 'USD' ? current : 0);
        var savedParts = [];
        var afterParts = [];

        if (savedEgp > 0 || currency === 'EGP' || (savedUsd === 0 && savedEgp === 0)) {
            savedParts.push(money(savedEgp, 'EGP'));
        }
        if (savedUsd > 0 || currency === 'USD') {
            savedParts.push(money(savedUsd, 'USD'));
        }
        if (afterEgp > 0 || currency === 'EGP' || (afterUsd === 0 && afterEgp === 0)) {
            afterParts.push(money(afterEgp, 'EGP'));
        }
        if (afterUsd > 0 || currency === 'USD') {
            afterParts.push(money(afterUsd, 'USD'));
        }

        $('#supplier_invoice_total_number').text(lastSummary.supplier_invoice_number);
        $('#supplier_invoice_total_saved').text(
            'المسجّل قبل كده: ' + savedParts.join(' + ') + ' (' + lastSummary.receipts_count + ' بند)'
        );
        $('#supplier_invoice_total_current').text(
            current > 0
                ? ('البند الحالي: ' + money(current, currency))
                : 'البند الحالي: لسه المبلغ مش مكتوب'
        );
        $('#supplier_invoice_total_after').text('المجموع بعد الحفظ: ' + afterParts.join(' + '));

        var $lines = $('#supplier_invoice_total_lines').empty();
        (lastSummary.lines || []).forEach(function (line) {
            var booking = line.booking_number ? (' — طلب ' + line.booking_number) : '';
            $lines.append($('<li>').text(line.label + booking + ' — ' + money(line.amount, line.currency)));
        });

        if ((savedEgp > 0 && savedUsd > 0) || (currency === 'USD' && savedEgp > 0) || (currency === 'EGP' && savedUsd > 0)) {
            $('#supplier_invoice_total_status')
                .removeClass('text-muted')
                .addClass('text-warning')
                .text('الفاتورة فيها جنيه ودولار. كل عملة متجمعة لوحدها.');
        } else {
            $('#supplier_invoice_total_status')
                .removeClass('text-warning')
                .addClass('text-muted')
                .text(lastSummary.receipts_count
                    ? 'ده مجموع البنود المسجّلة على نفس رقم فاتورة المورد.'
                    : 'لسه مفيش بنود محفوظة على رقم الفاتورة ده.');
        }

        $('#supplier_invoice_total_body').show();
    }

    function loadTotal() {
        if (!supplierSelected()) {
            hideBox();
            return;
        }

        var number = invoiceNumber();
        $('#supplier_invoice_total_wrap').show();
        if (number === '') {
            lastSummary = null;
            $('#supplier_invoice_total_body').hide();
            $('#supplier_invoice_total_status')
                .removeClass('text-warning')
                .addClass('text-muted')
                .text('اكتب رقم فاتورة المورد عشان يظهر مجموع البنود المسجّلة عليها.');
            return;
        }

        var currentRequest = ++requestId;
        $('#supplier_invoice_total_status')
            .removeClass('text-warning')
            .addClass('text-muted')
            .text('جاري حساب مجموع فاتورة المورد...');

        $.getJSON(config.url, {
            supplier_id: $('#supplier_id').val(),
            supplier_invoice_number: number,
            exclude_receipt_id: config.excludeReceiptId || '',
            exclude_booking_service_id: config.excludeBookingServiceId || ''
        }).done(function (summary) {
            if (currentRequest !== requestId) {
                return;
            }
            lastSummary = summary;
            render();
        }).fail(function () {
            if (currentRequest !== requestId) {
                return;
            }
            lastSummary = null;
            $('#supplier_invoice_total_body').hide();
            $('#supplier_invoice_total_status')
                .removeClass('text-muted')
                .addClass('text-warning')
                .text('تعذر حساب مجموع فاتورة المورد.');
        });
    }

    function scheduleLoad() {
        clearTimeout(timer);
        timer = setTimeout(loadTotal, 250);
    }

    $(document).ready(function () {
        $('#' + config.paymentField).on('change', scheduleLoad);
        $('#supplier_id').on('changed.bs.select change', scheduleLoad);
        $('#supplier_invoice_number').on('input', scheduleLoad);
        $('#' + config.amountField + ', #currency').on('input change', function () {
            if (lastSummary) {
                render();
            } else {
                scheduleLoad();
            }
        });
        scheduleLoad();
    });
})();
</script>
@endpush
