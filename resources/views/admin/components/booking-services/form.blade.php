@if(isset($booking_service))
    <p class="px-5 pt-3">المندوب / المشرف: {{ $booking_service->responsible_name ?: '—' }}</p>
@endif
@if ($method == 'POST')
    {!! Form::open([
        'url' => $action,
        'method' => $method,
        'enctype' => 'multipart/form-data',
        'class' => 'lft-simple-form',
    ]) !!}
@elseif ($method == 'PUT')
    {!! Form::model($booking_service ?? null, [
        'url' => $action,
        'method' => $method,
        'enctype' => 'multipart/form-data',
    ]) !!}
@endif

<div class="card-body">
    <div class="row">
        <div class="col-md-6 col-sm-12">
            <div class="form-group{{ $errors->has('service_type_id') ? ' has-error' : '' }}">
                {!! Form::label('service_type_id', __('admin.service_type')) !!}
                {!! Form::select(
                    'service_type_id',
                    array_replace(['to_be_disabled' => __('admin.select')], $service_types->all()),
                    old('service_type_id', isset($booking_service) ? $service_type_id : null),
                    ['id' => 'service_type_id', 'class' => 'form-control', 'required' => 'required', 'data-native-select' => '1'],
                ) !!}
                <small class="text-danger">{{ $errors->first('service_type_id') }}</small>
            </div>
        </div>

        <div class="col-md-6 col-sm-12">
            <div class="form-group{{ $errors->has('service_id') ? ' has-error' : '' }}">
                {!! Form::label('service_id', __('admin.service')) !!}
                @php
                    $selected_service_id = old('service_id', isset($booking_service) ? $booking_service->service_id : null);
                    $service_options = ['to_be_disabled' => __('admin.select')];
                    if (isset($booking_service) && $booking_service->service) {
                        $service_options[$booking_service->service_id] = $booking_service->service->name;
                    }
                @endphp
                {!! Form::select('service_id', $service_options, $selected_service_id, [
                    'id' => 'service_id',
                    'class' => 'form-control',
                    'required' => 'required',
                    'data-native-select' => '1',
                ]) !!}
                <small class="text-danger">{{ $errors->first('service_id') }}</small>
            </div>
        </div>

        @php
            $lineCurrency = old('currency', isset($booking_service) ? ($booking_service->currency ?? 'EGP') : 'EGP');
            $lineAmount = old('price', isset($booking_service)
                ? ($booking_service->currency === 'USD' ? $booking_service->foreign_amount : $booking_service->price)
                : null);
            $lineRate = old('exchange_rate', isset($booking_service) ? $booking_service->exchange_rate : null);
        @endphp

        <div class="col-md-4 col-sm-12">
            <div class="form-group{{ $errors->has('currency') ? ' has-error' : '' }}">
                {!! Form::label('currency', 'العملة') !!}
                {!! Form::select(
                    'currency',
                    ['EGP' => 'جنيه مصري (ج.م)', 'USD' => 'دولار أمريكي ($)'],
                    $lineCurrency,
                    ['id' => 'currency', 'class' => 'form-control', 'required' => 'required']
                ) !!}
                <small class="text-danger">{{ $errors->first('currency') }}</small>
            </div>
        </div>

        <div class="col-md-4 col-sm-12">
            <div class="form-group{{ $errors->has('price') ? ' has-error' : '' }}">
                {!! Form::label('price', 'المبلغ', ['id' => 'price_label']) !!}
                {!! Form::number('price', $lineAmount, [
                    'id' => 'price',
                    'class' => 'form-control',
                    'required' => 'required',
                    'step' => '0.01',
                    'min' => 0,
                ]) !!}
                <small class="text-muted" id="price_hint">أدخل المبلغ بالجنيه المصري</small>
                <small class="text-danger d-block">{{ $errors->first('price') }}</small>
            </div>
        </div>

        <div class="col-md-4 col-sm-12" id="exchange_rate_field">
            <div class="form-group{{ $errors->has('exchange_rate') ? ' has-error' : '' }}">
                {!! Form::label('exchange_rate', 'سعر الصرف (اختياري — ج.م لكل $1)') !!}
                {!! Form::number('exchange_rate', $lineRate, [
                    'id' => 'exchange_rate',
                    'class' => 'form-control',
                    'step' => '0.000001',
                    'min' => 0,
                    'placeholder' => 'اختياري للمرجع / عهدة المندوب',
                ]) !!}
                <small class="text-muted">الدولار يتجمع لوحده في كشف الحساب. سعر الصرف اختياري للمرجع أو حساب عهدة المندوب بالمصري.</small>
                <small class="text-danger d-block">{{ $errors->first('exchange_rate') }}</small>
                <div class="mt-2 font-weight-bold" id="egp_preview"></div>
            </div>
        </div>

        <div class="col-md-12 col-sm-12">
            <div class="form-group">
                {!! Form::label('input_note', __('admin.note')) !!}
                {!! Form::textarea('note', old('note'), [
                    'class' => 'form-control',
                    'id' => 'input_note',
                    'rows' => 2,
                    'placeholder' => __('admin.note'),
                ]) !!}
                <small class="alert text-danger"></small>
            </div>
        </div>

        <div class="col-md-12 col-sm-12">
            <div class="form-group{{ $errors->has('payment_type') ? ' has-error' : '' }}">
                {!! Form::label('payment_type', __('admin.payment_type')) !!}
                {!! Form::select('payment_type',
                    [
                        '' => __('admin.select_payment_type'),
                        'vault' => __('admin.vault'),
                        'bank' => __('main.bank'),
                        'agent' => __('main.agent'),
                        'supplier' => 'مورد',
                    ],
                    old('payment_type', isset($booking_service) ? $booking_service->payment_type : null),
                    ['id' => 'payment_type', 'class' => 'form-control', 'onchange' => 'togglePaymentFields()']
                ) !!}
                <small class="text-danger">{{ $errors->first('payment_type') }}</small>
            </div>
        </div>

        <div class="col-md-12 col-sm-12" id="vault_field" style="display: none;">
            <div class="form-group">
                <small class="text-muted d-block mb-2">{{ __('admin.payment_from_vault') }}</small>
            </div>
        </div>

        <div class="col-md-12 col-sm-12" id="bank_field" style="display: none;">
            <div class="form-group{{ $errors->has('bank_id') ? ' has-error' : '' }}">
                {!! Form::label('bank_id', __('main.bank')) !!}
                {!! Form::select('bank_id',
                    array_replace(['' => __('admin.select_bank')], isset($banks) ? $banks->toArray() : []),
                    old('bank_id', isset($booking_service) ? $booking_service->bank_id : null),
                    ['id' => 'bank_id', 'class' => 'form-control']
                ) !!}
                <small class="text-danger">{{ $errors->first('bank_id') }}</small>
            </div>
        </div>

        <div class="col-md-12 col-sm-12" id="agent_field" style="display: none;">
            <div class="form-group{{ $errors->has('agent_id') ? ' has-error' : '' }}">
                {!! Form::label('agent_id', __('main.agent')) !!}
                {!! Form::select('agent_id',
                    array_replace(['' => __('admin.select_agent')], isset($agents) ? $agents->toArray() : []),
                    old('agent_id', isset($booking_service) ? $booking_service->agent_id : null),
                    ['id' => 'agent_id', 'class' => 'form-control']
                ) !!}
                <small class="text-danger">{{ $errors->first('agent_id') }}</small>
            </div>
        </div>

        <div class="col-md-6 col-sm-12" id="supplier_field" style="display: none;">
            <div class="form-group{{ $errors->has('supplier_id') ? ' has-error' : '' }}">
                {!! Form::label('supplier_id', 'المورد', ['class' => 'required-field']) !!}
                {!! Form::select('supplier_id',
                    array_replace(['' => 'اختر المورد'], isset($suppliers) ? $suppliers->toArray() : []),
                    old('supplier_id', isset($booking_service) ? $booking_service->supplier_id : null),
                    ['id' => 'supplier_id', 'class' => 'form-control selectpicker', 'data-live-search' => 'true']
                ) !!}
                <small class="text-danger">{{ $errors->first('supplier_id') }}</small>
            </div>
        </div>

        <div class="col-md-6 col-sm-12" id="supplier_invoice_field" style="display: none;">
            <div class="form-group{{ $errors->has('supplier_invoice_number') ? ' has-error' : '' }}">
                {!! Form::label('supplier_invoice_number', 'رقم فاتورة المورد') !!}
                {!! Form::text('supplier_invoice_number',
                    old('supplier_invoice_number', isset($booking_service) ? $booking_service->supplier_invoice_number : null),
                    ['id' => 'supplier_invoice_number', 'class' => 'form-control', 'placeholder' => 'اختياري — افتراضي رقم البوكينج']
                ) !!}
                <small class="text-danger">{{ $errors->first('supplier_invoice_number') }}</small>
            </div>
        </div>

        @include('admin.components.supplier-invoice-total', [
            'supplierInvoicePaymentField' => 'payment_type',
            'supplierInvoicePaymentValue' => 'supplier',
            'supplierInvoiceAmountField' => 'price',
            'supplierInvoiceFallbackNumber' => $booking->booking_number ?? '',
            'supplierInvoiceExcludeBookingServiceId' => isset($booking_service) ? $booking_service->id : null,
        ])

        <div class="col-md-12 col-sm-12">
            <div class="form-group">
                {!! Form::label('input_receipt_image', __('admin.receipt_image') . ' (الأساسية)') !!}
                <input type="file" accept="image/*" name="image" id="input_receipt_image" class="form-control">
                <small class="text-muted d-block mt-1">صورة واحدة أساسية — اختيارية عند التعديل لو مش عايز تغيّرها</small>
            </div>
            <div class="form-group">
                {!! Form::label('input_receipt_images', 'صور إضافية للإيصال') !!}
                <input type="file" accept="image/*" name="images[]" id="input_receipt_images" class="form-control" multiple>
                <small class="text-muted d-block mt-1">تقدر ترفع أكتر من صورة زي التطبيق (حد أقصى 20)</small>
                @php
                    $existingUrls = isset($booking_service) ? $booking_service->allImageUrls() : [];
                @endphp
                @if(count($existingUrls) > 0)
                    <div class="mt-3 d-flex flex-wrap" style="gap: 8px;">
                        <small class="text-muted d-block w-100 mb-1">{{ __('admin.current_image') }}:</small>
                        @foreach($existingUrls as $existingUrl)
                            <a href="{{ $existingUrl }}" target="_blank" rel="noopener" style="display: inline-block;">
                                <img src="{{ $existingUrl }}" alt="Receipt"
                                     style="max-width: 120px; max-height: 120px; object-fit: cover; border-radius: 8px; cursor: pointer; border: 2px solid #e0e0e0; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            </a>
                        @endforeach
                    </div>
                @endif
                <small class="text-danger">{{ $errors->first('image') }} {{ $errors->first('images') }} {{ $errors->first('images.*') }}</small>
            </div>
        </div>
    </div>
</div>

<div class="card-footer lft-simple-form-footer">
    @if ($method == 'POST')
        {!! Form::submit(__('admin.save'), [
            'class' => 'btn btn-primary',
        ]) !!}
    @elseif ($method == 'PUT')
        {!! Form::submit(__('admin.update'), [
            'class' => 'btn btn-primary',
        ]) !!}
    @endif
</div>

{!! Form::close() !!}
<!-- /.card-body -->

@push('js')
    <script>
        @if(isset($booking_service) && $booking_service->service_id)
            // Set initial service when editing
            $(document).ready(function() {
                var service_type_id = $('#service_type_id').val();
                if (service_type_id && service_type_id !== 'to_be_disabled') {
                    loadServices(service_type_id, {{ $booking_service->service_id }});
                }
            });
        @endif

        $('#service_type_id').on('change', function() {
            var service_type_id = $(this).val();
            if (service_type_id && service_type_id !== 'to_be_disabled') {
                loadServices(service_type_id);
            }
        });

        function loadServices(service_type_id, selected_service_id = null) {
            var url = "{{ route('services.getServices', ':id') }}"
            url = url.replace(':id', service_type_id);
            var token = '{{ csrf_token() }}';

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                }
            });

            $.ajax({
                url: url,
                type: 'GET',
                success: function(res) {
                    var $service = $('#service_id');
                    $service.empty();
                    $service.append(
                        `<option value="to_be_disabled">{{ __('admin.choose_service') }}</option>`
                    );
                    executeToBeDisabledSelections();
                    $.each(res, function(i, v) {
                        var selected = (selected_service_id && i == selected_service_id) ? 'selected' : '';
                        $service.append(`<option value="${i}" ${selected}>${v}</option>`);
                    });
                    if ($service.data('selectpicker')) {
                        $service.selectpicker('refresh');
                    }
                }
            })
        }
    </script>
    <script>
        var company_prices = {!! json_encode($company_prices) !!};
        $('#service_id').on('change', updatePrice);

        function updatePrice() {
            var service_id = $('#service_id option:selected').val();
            if (company_prices[service_id])
                $('#price').val(company_prices[service_id]);
        }

        function togglePaymentFields() {
            var paymentType = $('#payment_type').val();

            $('#vault_field').hide();
            $('#bank_field').hide();
            $('#agent_field').hide();
            $('#supplier_field').hide();
            $('#supplier_invoice_field').hide();

            if (paymentType === 'vault') {
                $('#vault_field').show();
            } else if (paymentType === 'bank') {
                $('#bank_field').show();
            } else if (paymentType === 'agent') {
                $('#agent_field').show();
            } else if (paymentType === 'supplier') {
                $('#supplier_field').show();
                $('#supplier_invoice_field').show();
            }
        }

        function toggleCurrencyFields() {
            var isUsd = $('#currency').val() === 'USD';
            $('#exchange_rate_field').toggle(isUsd);
            $('#price_label').text(isUsd ? 'المبلغ بالدولار' : 'المبلغ بالجنيه');
            $('#price_hint').text(isUsd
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
            var amount = parseFloat($('#price').val()) || 0;
            var rate = parseFloat($('#exchange_rate').val()) || 0;
            if (amount > 0 && rate > 0) {
                var egp = (amount * rate).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                $('#egp_preview').text('مرجع عهدة المندوب: ' + egp + ' ج.م (لا يدخل رصيد العميل بالمصري)');
            } else if (amount > 0) {
                $('#egp_preview').text('سيُضاف ' + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' $ لرصيد الدولار');
            } else {
                $('#egp_preview').text('');
            }
        }

        // Initialize on page load
        $(document).ready(function() {
            togglePaymentFields();
            toggleCurrencyFields();
            $('#currency').on('change', toggleCurrencyFields);
            $('#price, #exchange_rate').on('input', updateEgpPreview);
        });
    </script>
@endpush
