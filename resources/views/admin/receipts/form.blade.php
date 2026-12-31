@if(isset($receipt))
    <p class="px-5 pt-3">المندوب / المشرف: {{ $receipt->responsible_name ?: '—' }}</p>
@endif
@php
    $currentPaymentSource = old(
        'payment_source',
        isset($receipt) ? $receipt->payment_source : 'supplier'
    );
    $currentSupplierId = old(
        'supplier_id',
        $selectedSupplierId ?? (isset($receipt) ? $receipt->supplier_id : null)
    );
    $currentBookingId = old('booking_id', isset($receipt) ? $receipt->booking_id : null);
    $currentBookingNumber = old(
        'booking_number',
        isset($receipt) && $receipt->booking ? $receipt->booking->booking_number : null
    );
    $bookingService = $booking_service ?? ($receipt->bookingService ?? null);
    $currentServiceTypeId = old(
        'service_type_id',
        $service_type_id ?? ($bookingService?->service?->service_category_id)
    );
    $currentServiceId = old('service_id', $bookingService->service_id ?? null);
    $lineCurrency = old('currency', isset($bookingService) ? ($bookingService->currency ?? 'EGP') : 'EGP');
    $lineAmount = old('cost', isset($bookingService)
        ? (($bookingService->currency ?? 'EGP') === 'USD'
            ? $bookingService->foreign_amount
            : ($bookingService->price ?? ($receipt->cost ?? null)))
        : (isset($receipt) ? $receipt->cost : null));
    $lineRate = old('exchange_rate', isset($bookingService) ? $bookingService->exchange_rate : null);
@endphp

@if($method == 'POST')
    {!! Form::open(['url' => $action, 'method' => $method, 'id' => 'receiptForm', 'files' => true, 'enctype' => 'multipart/form-data',
        'class' => 'lft-simple-form',
    ]) !!}
@elseif ($method == 'PUT')
    {!! Form::model($receipt, ['url' => [$action], 'method' => $method, 'id' => 'receiptForm', 'files' => true, 'enctype' => 'multipart/form-data']) !!}
@endif

<div class="card-body">
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="alert alert-light border mb-4">
        املأ بيانات الإيصال بنفس طريقة إيصالات الطلب: اختر الطلب + نوع الخدمة + الخدمة، وسيظهر تلقائياً في الطلب وفي قسم الإيصالات بالفاتورة.
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="form-group">
                {!! Form::label('booking_number', 'رقم البوكينج', ['class' => 'required-field']) !!}
                {!! Form::text('booking_number', $currentBookingNumber, [
                    'class' => 'form-control',
                    'id' => 'booking_number',
                    'placeholder' => 'أدخل رقم البوكينج',
                    'autocomplete' => 'off',
                ]) !!}
                <small class="text-muted">مطلوب لربط الإيصال بالطلب والفاتورة</small>
                @error('booking_number') <small class="text-danger d-block">{{ $message }}</small> @enderror
                @error('booking_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-group">
                {!! Form::label('booking_id', 'أو اختر الطلب من القائمة') !!}
                <select name="booking_id" class="form-control selectpicker" id="booking_id" data-live-search="true">
                    <option value="">اختر الطلب</option>
                    @foreach($bookings ?? [] as $booking)
                        <option value="{{ $booking->id }}"
                            data-booking-number="{{ $booking->booking_number }}"
                            {{ (string) $currentBookingId === (string) $booking->id ? 'selected' : '' }}>
                            {{ $booking->booking_number ?: ('#' . $booking->id) }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-group">
                {!! Form::label('service_type_id', __('admin.service_type'), ['class' => 'required-field']) !!}
                {!! Form::select(
                    'service_type_id',
                    array_replace(['to_be_disabled' => __('admin.select')], collect($service_types ?? [])->toArray()),
                    $currentServiceTypeId,
                    ['id' => 'service_type_id', 'class' => 'form-control', 'required' => 'required', 'data-native-select' => '1']
                ) !!}
                @error('service_type_id') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-group">
                {!! Form::label('service_id', __('admin.service'), ['class' => 'required-field']) !!}
                @php
                    $serviceOptions = ['to_be_disabled' => __('admin.select')];
                    if ($bookingService && $bookingService->service) {
                        $serviceOptions[$bookingService->service_id] = $bookingService->service->name;
                    }
                @endphp
                {!! Form::select('service_id', $serviceOptions, $currentServiceId, [
                    'id' => 'service_id',
                    'class' => 'form-control',
                    'required' => 'required',
                    'data-native-select' => '1',
                ]) !!}
                @error('service_id') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('currency', 'العملة', ['class' => 'required-field']) !!}
                {!! Form::select(
                    'currency',
                    ['EGP' => 'جنيه مصري (ج.م)', 'USD' => 'دولار أمريكي ($)'],
                    $lineCurrency,
                    ['id' => 'currency', 'class' => 'form-control', 'required' => 'required']
                ) !!}
                @error('currency') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('cost', 'التكلفة', ['class' => 'required-field', 'id' => 'cost_label']) !!}
                {!! Form::number('cost', $lineAmount, [
                    'class' => 'form-control',
                    'id' => 'cost',
                    'step' => '0.01',
                    'min' => '0',
                    'required' => true,
                ]) !!}
                <small class="text-muted" id="cost_hint">أدخل المبلغ بالجنيه المصري</small>
                @error('cost') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-4" id="exchange_rate_field">
            <div class="form-group">
                {!! Form::label('exchange_rate', 'سعر الصرف (اختياري — ج.م لكل $1)') !!}
                {!! Form::number('exchange_rate', $lineRate, [
                    'class' => 'form-control',
                    'id' => 'exchange_rate',
                    'step' => '0.000001',
                    'min' => '0',
                    'placeholder' => 'اختياري للمرجع / عهدة المندوب',
                ]) !!}
                <small class="text-muted">الدولار يتجمع لوحده في كشف الحساب. سعر الصرف اختياري للمرجع أو حساب عهدة المندوب بالمصري.</small>
                @error('exchange_rate') <small class="text-danger d-block">{{ $message }}</small> @enderror
                <div class="mt-2 font-weight-bold" id="egp_preview"></div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="form-group">
                {!! Form::label('payment_source', 'مصدر الدفع / نوع الدفع', ['class' => 'required-field']) !!}
                {!! Form::select('payment_source', [
                    '' => 'اختر نوع الدفع',
                    'supplier' => 'مورد',
                    'safe' => 'الخزنة',
                    'representative' => 'مندوب',
                ], $currentPaymentSource, [
                    'class' => 'form-control',
                    'id' => 'payment_source',
                    'required' => true,
                ]) !!}
                @error('payment_source') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-6 js-supplier-fields" style="display: none;">
            <div class="form-group">
                {!! Form::label('supplier_id', 'المورد', ['class' => 'required-field']) !!}
                {!! Form::select('supplier_id', ['' => 'اختر المورد'] + collect($suppliers ?? [])->toArray(), $currentSupplierId, [
                    'class' => 'form-control selectpicker',
                    'id' => 'supplier_id',
                    'data-live-search' => 'true',
                ]) !!}
                @error('supplier_id') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-6 js-representative-fields" style="display: none;">
            <div class="form-group">
                {!! Form::label('agent_id', 'المندوب', ['class' => 'required-field']) !!}
                {!! Form::select('agent_id', ['' => 'اختر المندوب'] + collect($agents ?? [])->toArray(),
                    old('agent_id', isset($receipt) ? ($receipt->bookingService?->agent_id) : null), [
                    'class' => 'form-control selectpicker',
                    'id'    => 'agent_id',
                    'data-live-search' => 'true',
                ]) !!}
                @error('agent_id') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-6 js-supplier-fields" style="display: none;">
            <div class="form-group">
                {!! Form::label('supplier_invoice_number', 'رقم فاتورة المورد', ['class' => 'required-field']) !!}
                {!! Form::text('supplier_invoice_number', old('supplier_invoice_number', isset($receipt) ? $receipt->supplier_invoice_number : null), [
                    'class' => 'form-control',
                    'id' => 'supplier_invoice_number',
                    'placeholder' => 'رقم فاتورة المورد',
                ]) !!}
                @error('supplier_invoice_number') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        @include('admin.components.supplier-invoice-total', [
            'supplierInvoicePaymentField' => 'payment_source',
            'supplierInvoicePaymentValue' => 'supplier',
            'supplierInvoiceAmountField' => 'cost',
            'supplierInvoiceExcludeReceiptId' => isset($receipt) ? $receipt->id : null,
            'supplierInvoiceExcludeBookingServiceId' => isset($receipt) ? $receipt->booking_service_id : null,
        ])

        <div class="col-md-12">
            <div class="form-group">
                {!! Form::label('notes', 'ملاحظات') !!}
                {!! Form::textarea('notes', old('notes', isset($receipt) ? $receipt->notes : null), [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => __('admin.note'),
                ]) !!}
                @error('notes') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>

        <div class="col-md-12">
            <div class="form-group">
                {!! Form::label('image', __('admin.receipt_image') . ' (الأساسية)') !!}
                <input type="file" accept="image/*" name="image" id="input_receipt_image" class="form-control">
            </div>
            <div class="form-group">
                {!! Form::label('images', 'صور إضافية للإيصال') !!}
                <input type="file" accept="image/*" name="images[]" id="input_receipt_images" class="form-control" multiple>
                <small class="text-muted d-block mt-1">تقدر ترفع أكتر من صورة زي التطبيق (حد أقصى 20)</small>
                @php
                    $existingUrls = $bookingService ? $bookingService->allImageUrls() : [];
                @endphp
                @if(count($existingUrls) > 0)
                    <div class="mt-3 d-flex flex-wrap" style="gap: 8px;">
                        <small class="text-muted d-block w-100 mb-1">{{ __('admin.current_image') }}:</small>
                        @foreach($existingUrls as $existingUrl)
                            <a href="{{ $existingUrl }}" target="_blank" rel="noopener">
                                <img src="{{ $existingUrl }}" alt="Receipt"
                                     style="max-width: 120px; max-height: 120px; object-fit: cover; border-radius: 8px; border: 2px solid #e0e0e0;">
                            </a>
                        @endforeach
                    </div>
                @endif
                @error('image') <small class="text-danger">{{ $message }}</small> @enderror
                @error('images') <small class="text-danger">{{ $message }}</small> @enderror
                @error('images.*') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
        </div>
    </div>
</div>

<div class="card-footer lft-simple-form-footer">
    @if($method == 'POST')
        {!! Form::submit(__('admin.save'), ['class' => 'btn btn-primary']) !!}
    @else
        {!! Form::submit(__('admin.update'), ['class' => 'btn btn-primary']) !!}
    @endif
</div>
{!! Form::close() !!}

@push('js')
<script>
    function toggleSupplierFields() {
        var source = document.getElementById('payment_source').value;
        var supplierFields = document.querySelectorAll('.js-supplier-fields');
        var repFields     = document.querySelectorAll('.js-representative-fields');
        var supplierSelect = document.getElementById('supplier_id');
        var invoiceInput   = document.getElementById('supplier_invoice_number');
        var agentSelect    = document.getElementById('agent_id');

        if (source === 'supplier') {
            supplierFields.forEach(function (el) { el.style.display = 'block'; });
            repFields.forEach(function (el)      { el.style.display = 'none'; });
            supplierSelect.setAttribute('required', 'required');
            invoiceInput.setAttribute('required', 'required');
            if (agentSelect) agentSelect.removeAttribute('required');
        } else if (source === 'representative') {
            supplierFields.forEach(function (el) { el.style.display = 'none'; });
            repFields.forEach(function (el)      { el.style.display = 'block'; });
            supplierSelect.removeAttribute('required');
            invoiceInput.removeAttribute('required');
            if (agentSelect) agentSelect.setAttribute('required', 'required');
        } else {
            supplierFields.forEach(function (el) { el.style.display = 'none'; });
            repFields.forEach(function (el)      { el.style.display = 'none'; });
            supplierSelect.removeAttribute('required');
            invoiceInput.removeAttribute('required');
            if (agentSelect) agentSelect.removeAttribute('required');
        }
    }

    function loadServices(serviceTypeId, selectedServiceId) {
        if (!serviceTypeId || serviceTypeId === 'to_be_disabled') {
            return;
        }

        var url = "{{ route('services.getServices', ':id') }}".replace(':id', serviceTypeId);

        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
            }
        });

        $.ajax({
            url: url,
            type: 'GET',
            success: function (res) {
                var $service = $('#service_id');
                $service.empty();
                $service.append(`<option value="to_be_disabled">{{ __('admin.choose_service') }}</option>`);
                $.each(res, function (i, v) {
                    var selected = (selectedServiceId && String(i) === String(selectedServiceId)) ? 'selected' : '';
                    $service.append(`<option value="${i}" ${selected}>${v}</option>`);
                });
                if ($service.data('selectpicker')) {
                    $service.selectpicker('refresh');
                }
            }
        });
    }

    document.getElementById('payment_source').addEventListener('change', toggleSupplierFields);
    toggleSupplierFields();

    function toggleCurrencyFields() {
        var isUsd = $('#currency').val() === 'USD';
        $('#exchange_rate_field').toggle(isUsd);
        $('#cost_label').text(isUsd ? 'المبلغ بالدولار' : 'التكلفة');
        $('#cost_hint').text(isUsd
            ? 'أدخل المبلغ بالدولار — يُسجّل في رصيد الدولار منفصلًا'
            : 'أدخل المبلغ بالجنيه المصري');
        $('#exchange_rate').prop('required', false);
        updateEgpPreview();
    }

    function updateEgpPreview() {
        if ($('#currency').val() !== 'USD') {
            $('#egp_preview').text('');
            return;
        }
        var amount = parseFloat($('#cost').val()) || 0;
        var rate = parseFloat($('#exchange_rate').val()) || 0;
        if (amount > 0 && rate > 0) {
            $('#egp_preview').text('سيُضاف ' + (amount * rate).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }) + ' ج.م كمرجع / عهدة (الدولار منفصل في كشف الحساب)');
        } else {
            $('#egp_preview').text('');
        }
    }

    $('#booking_id').on('changed.bs.select change', function () {
        var selected = $(this).find('option:selected');
        var number = selected.data('booking-number') || '';
        if ($(this).val()) {
            $('#booking_number').val(number);
        }
    });

    $('#service_type_id').on('change', function () {
        loadServices($(this).val());
    });

    $(document).ready(function () {
        var serviceTypeId = $('#service_type_id').val();
        var selectedServiceId = @json($currentServiceId);
        if (serviceTypeId && serviceTypeId !== 'to_be_disabled') {
            loadServices(serviceTypeId, selectedServiceId);
        }
        toggleCurrencyFields();
        $('#currency').on('change', toggleCurrencyFields);
        $('#cost, #exchange_rate').on('input', updateEgpPreview);
    });
</script>
@endpush
