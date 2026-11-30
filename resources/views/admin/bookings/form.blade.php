<div class="card-body booking-form-body" style="direction:rtl">
    @if ($method == 'POST')
        {!! Form::open([
            'url' => $action,
            'method' => $method,
            'enctype' => 'multipart/form-data',
            'id' => 'kt_form',
            'class' => 'form booking-form',
            'files' => true,
        ]) !!}
    @elseif ($method == 'PUT')
        {!! Form::model($booking, [
            'url' => [$action],
            'method' => $method,
            'enctype' => 'multipart/form-data',
            'id' => 'kt_form',
            'class' => 'form booking-form',
            'files' => true,
        ]) !!}
    @endif

            <section class="booking-form-section">
                <div class="booking-form-section-head">
                    <span class="booking-form-section-icon"><i class="fas fa-clipboard-list"></i></span>
                    <div>
                        <h2 class="booking-form-section-title">بيانات الطلب</h2>
                        <p class="booking-form-section-desc">الشركة، المصنع، ورقم الحجز</p>
                    </div>
                </div>
                @once
                    <style>
                        .order-kind { margin-bottom: 1.25rem; }
                        .order-kind-title {
                            font-weight: 700;
                            color: var(--text-primary);
                            margin-bottom: 0.6rem;
                        }
                        .order-kind-grid {
                            display: grid;
                            grid-template-columns: repeat(2, minmax(0, 1fr));
                            gap: 14px;
                        }
                        .order-kind-option {
                            position: relative;
                            display: flex;
                            align-items: center;
                            gap: 14px;
                            margin: 0;
                            padding: 16px 18px;
                            cursor: pointer;
                            border: 2px solid var(--border-color);
                            border-radius: 14px;
                            background: var(--bg-card);
                            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease, transform .15s ease;
                        }
                        .order-kind-option:hover {
                            border-color: #93c5fd;
                            transform: translateY(-1px);
                        }
                        .order-kind-option:focus-within {
                            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.25);
                        }
                        .order-kind-option.active {
                            border-color: #0d6efd;
                            background: rgba(13, 110, 253, 0.07);
                            box-shadow: 0 6px 18px rgba(13, 110, 253, 0.15);
                        }
                        .order-kind-input {
                            position: absolute;
                            opacity: 0;
                            width: 1px;
                            height: 1px;
                            pointer-events: none;
                        }
                        .order-kind-icon {
                            flex: 0 0 48px;
                            width: 48px;
                            height: 48px;
                            border-radius: 12px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 1.25rem;
                            color: #fff;
                        }
                        .order-kind-icon--transport { background: #0d6efd; }
                        .order-kind-icon--reefer { background: #0dcaf0; }
                        .order-kind-text {
                            display: flex;
                            flex-direction: column;
                            flex: 1 1 auto;
                            min-width: 0;
                        }
                        .order-kind-name {
                            font-weight: 800;
                            font-size: 1.05rem;
                            color: var(--text-primary);
                        }
                        .order-kind-desc {
                            font-size: 0.85rem;
                            color: var(--text-secondary, #6b7280);
                            margin-top: 2px;
                        }
                        .order-kind-check {
                            flex: 0 0 26px;
                            width: 26px;
                            height: 26px;
                            border-radius: 50%;
                            border: 2px solid var(--border-color);
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            color: transparent;
                            font-size: 0.75rem;
                        }
                        .order-kind-option.active .order-kind-check {
                            background: #0d6efd;
                            border-color: #0d6efd;
                            color: #fff;
                        }
                        @media (max-width: 768px) {
                            .order-kind-grid { grid-template-columns: 1fr; }
                        }
                    </style>
                @endonce

                @php
                    $reeferActionValue = (string) \App\Services\ShipmentWorkflow::REEFER;
                    $selectedAction = isset($booking)
                        ? ($booking->type_of_action ?? old('type_of_action'))
                        : old('type_of_action');
                    $orderKind = (string) $selectedAction === $reeferActionValue ? 'reefer' : 'transport';
                    $reeferDetailsReady = \App\Services\ReeferOrderService::detailsTableReady();
                @endphp
                <div class="row">
                    <div class="col-12">
                        <div class="order-kind" role="radiogroup" aria-label="نوع الطلب">
                            <div class="order-kind-title">نوع الطلب</div>
                            <div class="order-kind-grid" id="order_kind_group">
                                <label class="order-kind-option {{ $orderKind === 'transport' ? 'active' : '' }}">
                                    <input type="radio" class="order-kind-radio order-kind-input" name="order_kind_ui" value="transport" {{ $orderKind === 'transport' ? 'checked' : '' }}>
                                    <span class="order-kind-icon order-kind-icon--transport"><i class="fas fa-truck"></i></span>
                                    <span class="order-kind-text">
                                        <span class="order-kind-name">طلب نقل</span>
                                        <span class="order-kind-desc">حاويات عادية: تصدير، وارد، تخليص، تستيف</span>
                                    </span>
                                    <span class="order-kind-check"><i class="fas fa-check"></i></span>
                                </label>
                                <label class="order-kind-option {{ $orderKind === 'reefer' ? 'active' : '' }}">
                                    <input type="radio" class="order-kind-radio order-kind-input" name="order_kind_ui" value="reefer" {{ $orderKind === 'reefer' ? 'checked' : '' }}>
                                    <span class="order-kind-icon order-kind-icon--reefer"><i class="fas fa-snowflake"></i></span>
                                    <span class="order-kind-text">
                                        <span class="order-kind-name">برادات</span>
                                        <span class="order-kind-desc">شاحنات مبردة: بيانات البراد ومراحل الرحلة</span>
                                    </span>
                                    <span class="order-kind-check"><i class="fas fa-check"></i></span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="company_id">{{ __('main.company') }}</label>
                            <select name="company_id" id="company_id" class="form-control selectpicker select-company" data-live-search="true">
                                <option value="">{{ __('admin.select') }}</option>
                                @foreach ($companies as $company)
                                    <option value="{{ $company->id }}" @if (old('company_id') == $company->id || (isset($booking) && $booking->company_id == $company->id)) selected @endif>
                                        {{ $company->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group{{ $errors->has('employee_id') ? ' has-error' : '' }}">
                            {!! Form::label('employee_id', __('main.employee')) !!}
                            {!! Form::select(
                                'employee_id',
                                array_replace(['to_be_disabled' => __('admin.select')], $employees?->all() ?? []),
                                old('employee_id'),
                                [
                                    'id' => 'employee_id',
                                    'class' => 'form-control select-employee',
                                    'required' => 'required',
                                ],
                            ) !!}
                            <small class="text-danger">{{ $errors->first('employee_id') }}</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            {!! Form::label('shipping_agent_input', __('admin.shipping_agency')) !!}
                            {!! Form::select(
                                'shipping_agent_id',
                                $shipping_agents,
                                isset($booking) ? $booking?->shipping_agent_id ?? null : old('shipping_agent_id'),
                                [
                                    'id' => 'shipping_agent_input',
                                    'class' => 'form-control',
                                    'placeholder' => __('admin.shipping_agency'),
                                ],
                            ) !!}
                            @error('shipping_agent')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group{{ $errors->has('factory_id') ? ' has-error' : '' }}">
                            {!! Form::label('factory_id', __('admin.factory')) !!}
                            {!! Form::select(
                                'factory_id',
                                array_replace(['to_be_disabled' => __('admin.select')], $factories->all()),
                                old('factory_id'),
                                [
                                    'id' => 'factory_id',
                                    'class' => 'form-control',
                                    'required' => 'required',
                                ],
                            ) !!}
                            <small class="text-danger">{{ $errors->first('factory_id') }}</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            {!! Form::label('booking_number_input', __('admin.booking_number')) !!}
                            {!! Form::text('booking_number', isset($booking) ? $booking?->booking_number ?? null : old('booking_number'), [
                                'id' => 'booking_number_input',
                                'class' => 'form-control',
                                'placeholder' => __('admin.booking_number'),
                                'min' => 1,
                                'maxLength' => 255,
                            ]) !!}
                            @error('booking_number')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            {!! Form::label('employee_name_input', __('admin.responsible_employee')) !!}
                            {!! Form::text('employee_name', isset($booking) ? $booking?->employee_name ?? null : old('employee_name'), [
                                'id' => 'employee_name_input',
                                'class' => 'form-control',
                                'placeholder' => __('admin.responsible_employee'),
                                'minLength' => 3,
                                'maxLength' => 255,
                            ]) !!}
                            @error('employee_name')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            {!! Form::label('certificate_number_input', __('admin.certificate_number')) !!}
                            {!! Form::text(
                                'certificate_number',
                                isset($booking) ? $booking?->certificate_number ?? null : old('certificate_number'),
                                [
                                    'id' => 'certificate_number_input',
                                    'class' => 'form-control',
                                    'placeholder' => __('admin.certificate_number'),
                                ],
                            ) !!}
                            @error('certificate_number')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6" id="type_of_action_col">
                        <div class="form-group">
                            {!! Form::label('type_of_action_input', __('admin.type_of_action')) !!}
                            {!! Form::select(
                                'type_of_action',
                                $type_of_actions,
                                isset($booking) ? $booking?->type_of_action ?? old('type_of_action') : old('type_of_action'),
                                [
                                    'id' => 'type_of_action_input',
                                    'class' => 'form-control',
                                    'placeholder' => __('admin.choose_action'),
                                ],
                            ) !!}
                            @error('type_of_action')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>
            </section>

            {{-- Reefer orders only: sheet fields (create) / pointer to the booking page (edit). --}}
            <section class="booking-form-section reefer-only" id="reefer_section" style="display:none">
                <div class="booking-form-section-head">
                    <span class="booking-form-section-icon"><i class="fas fa-snowflake"></i></span>
                    <div>
                        <h2 class="booking-form-section-title">بيانات البراد</h2>
                        <p class="booking-form-section-desc">
                            @if (isset($booking))
                                بيانات كل براد وأوقات مراحله بتتعدل من صفحة الطلب
                            @else
                                بتتطبق على كل براد في الطلب، وأوقات مراحل الرحلة بتظهر في صفحة الطلب أول ما المندوب يعمل البوليصة
                            @endif
                        </p>
                    </div>
                </div>
                @if (! isset($booking))
                    @if ($reeferDetailsReady)
                        <div class="row">
                            @foreach (\App\Models\BookingContainerReeferDetail::fields() as $reeferName => $reeferLabel)
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="reefer_{{ $reeferName }}">{{ $reeferLabel }}</label>
                                        <input type="text" id="reefer_{{ $reeferName }}" name="reefer[{{ $reeferName }}]"
                                               class="form-control" maxlength="191" value="{{ old('reefer.' . $reeferName) }}">
                                        @error('reefer.' . $reeferName)
                                            <span class="form-text text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            @endforeach
                            <div class="col-12">
                                <div class="form-group">
                                    <label for="reefer_notes">ملاحظات</label>
                                    <textarea id="reefer_notes" name="reefer[notes]" rows="2" class="form-control" maxlength="5000">{{ old('reefer.notes') }}</textarea>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="alert alert-warning mb-0">
                            حقول بيانات البراد غير مفعّلة بعد — طبّق <code>docs/sql/2026-11-30-reefer-details-on-booking-containers.sql</code>. الطلب هيتحفظ عادي.
                        </div>
                    @endif
                @endif
            </section>

            <section class="booking-form-section">
                <div class="booking-form-section-head">
                    <span class="booking-form-section-icon booking-form-section-icon--teal"><i class="fas fa-calendar-alt"></i></span>
                    <div>
                        <h2 class="booking-form-section-title">التواريخ والمستندات</h2>
                        <p class="booking-form-section-desc">مواعيد الشحنة والمرفقات الاختيارية</p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 Inbound_inputs">
                        <div class="form-group">
                            {!! Form::label('discharge_date_input', __('admin.etd')) !!}
                            {!! Form::date(
                                'discharge_date',
                                isset($booking) ? $booking?->discharge_date ?? old('discharge_date') : old('discharge_date'),
                                ['id' => 'discharge_date_input', 'class' => 'form-control'],
                            ) !!}
                            @error('discharge_date')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6 Inbound_inputs">
                        <div class="form-group">
                            {!! Form::label('permit_end_date_input', __('admin.permit_end_date')) !!}
                            {!! Form::date(
                                'permit_end_date',
                                isset($booking) ? $booking?->permit_end_date ?? old('permit_end_date') : old('permit_end_date'),
                                ['id' => 'permit_end_date_input', 'class' => 'form-control'],
                            ) !!}
                            <span class="form-text text-danger" id="permit_end_dateError"></span>
                            @error('permit_end_date')
                                <span class="form-text text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="image">اختر صورة أو ملف</label>
                            <input type="file" name="image" id="image" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="type">نوع الملف</label>
                            <select name="type" id="type" class="form-control">
                                <option value="">اختر نوع الملف</option>
                                <option value="0">جواب تخصيص</option>
                                <option value="1">صورة الحاوية</option>
                                <option value="6">جواب التحميل</option>
                                <option value="5">صورة سيل ملاحي</option>
                                <option value="4">جواب التعتيق</option>
                                <option value="8">اذن شحن</option>
                                <option value="10">بوليصة النقل</option>
                                <option value="9">أخرى</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <section class="booking-form-section booking-form-section--containers">
                <div class="booking-form-section-head booking-form-section-head--split">
                    <div class="d-flex align-items-center">
                        <span class="booking-form-section-icon booking-form-section-icon--green"><i class="fas fa-box"></i></span>
                        <div>
                            <h2 class="booking-form-section-title">الحاويات</h2>
                            <p class="booking-form-section-desc">الفرع، نوع الحاوية، موعد الوصول والعدد</p>
                        </div>
                    </div>
                    <button class="btn btn-primary add-container-btn" type="button">
                        <i class="fas fa-plus ml-1"></i>
                        {{ __('admin.add_container') }}
                    </button>
                </div>

            @forelse ($groupedContainers as $key => $group)
                @php
                    // كل مجموعة لها index خاص بها، عشان باقي المجموعات ما تتكتبش فوق بعض عند الحفظ.
                    $gi = $loop->index;
                    $firstInGroup = $group->first();
                    $branchId = $firstInGroup->branch_id;
                    $containerCount = $group->count();
                    $groupIds = $group->pluck('id')->implode(',');
                @endphp

                <div class="containers-divs">

                    <div class="row px-4 py-4 mt-4 mb-4 containers-div booking-container-block" id="containers">

                        {{-- الحاويات الحالية في المجموعة (بنعدّلها هي نفسها ونحافظ على أرقامها ومصروفاتها) --}}
                        <input type="hidden" name="containers[{{ $gi }}][booking_container_ids]" value="{{ $groupIds }}">

                        <div class="row align-items-center justify-content-between container-1 col-xl-12 ">

                            <div class="col-xl-6 ">
                                <div class="form-group{{ $errors->has('branch_id') ? ' has-error' : '' }}">
                                    {!! Form::label('branch_id', __('admin.branch')) !!}
                                    <select name="containers[{{ $gi }}][branch_id]" id="branch_id" class="form-control"
                                        required>
                                        <option value="" disabled>{{ __('admin.select') }}</option>
                                        @foreach ($branches as $id => $name)
                                            <option value="{{ $id }}"
                                                {{ old("containers.$gi.branch_id") == $id || $branchId == $id ? 'selected class=selected' : '' }}>
                                                {{ $name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-danger">{{ $errors->first("containers.$gi.branch_id") }}</small>
                                </div>

                            </div>

                            <div class="col-xl-2 delete-div d-none">
                                <a class="btn btn-danger delete-container">X</a>
                            </div>

                        </div>
                        <div class="row container-1 col-xl-12">
                            <div class="col-xl-6 ">
                                <div class="form-group{{ $errors->has('container_id') ? ' has-error' : '' }}">
                                    {!! Form::label('container_id', __('admin.container')) !!}
                                    <select name="containers[{{ $gi }}][container_id]" id="container_id" class="form-control"
                                        required>
                                        <option value="to_be_disabled">{{ __('admin.select') }}</option>
                                        @foreach ($containers_type->all() as $id => $name)
                                            <option value="{{ $id }}"
                                                {{ old("containers.$gi.container_id") == $id || $firstInGroup->container_id == $id ? 'selected' : '' }}>
                                                {{ $name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small
                                        class="text-danger">{{ $errors->first("containers.$gi.container_id") }}</small>
                                </div>

                            </div>
                            <div class="col-xl-6 ">
                                <div class="form-group{{ $errors->has('arrival_date') ? ' has-error' : '' }}">
                                    {!! Form::label('arrival_date', __('admin.arrival_date')) !!}
                                    <input type="date" name="containers[{{ $gi }}][arrival_date]"
                                        value="{{ old("containers.$gi.arrival_date") ?? $firstInGroup->arrival_date }}" class="form-control" required>
                                    <small
                                        class="text-danger">{{ $errors->first("containers.$gi.arrival_date") }}</small>
                                </div>

                            </div>
                        </div>
                        <div class="row container-1 col-xl-12 border-bottom mx-0 mb-4">
                            <div class="col-xl-12">
                                <!--begin::Input-->
                                <div class="form-group{{ $errors->has("containers.$gi.containers_count") ? ' has-error' : '' }}">
                                    {!! Form::label('containers_count_input', __('admin.containers_count')) !!}
                                    <input
                                        type="number"
                                        name="containers[{{ $gi }}][containers_count]"
                                        id="containers_count_input"
                                        class="form-control"
                                        placeholder="{{ __('admin.containers_count') }}"
                                        value="{{ old("containers.$gi.containers_count") ?? $containerCount }}"
                                        required
                                        min="1">
                                    @error("containers.$gi.containers_count")
                                        <span class="form-text text-danger">{{ $message }}</span>
                                    @enderror
                                </div>

                                <!--end::Input-->
                            </div>
                        </div>

                    </div>
                </div>

            @empty

                <div class="containers-divs">
                    <div class="row px-4 py-4 mt-4 mb-4 containers-div booking-container-block" id="containers">

                        <div class="row align-items-center justify-content-between container-1 col-xl-12 ">

                            <div class="col-xl-6 ">
                                <div class="form-group{{ $errors->has('branch_id') ? ' has-error' : '' }}">
                                    {!! Form::label('branch_id', __('admin.branch')) !!}
                                    {!! Form::select(
                                        'containers[0][branch_id]',
                                        array_replace(['to_be_disabled' => __('admin.select')], $branches?->toArray() ?? []),
                                        old('containers.0.branch_id'),
                                        ['id' => 'branch_id', 'class' => 'form-control', 'required' => 'required'],
                                    ) !!}
                                    <small class="text-danger">{{ $errors->first('containers.0.branch_id') }}</small>
                                </div>
                            </div>

                            <div class="col-xl-2 delete-div d-none">
                                <a class="btn btn-danger delete-container">X</a>
                            </div>

                        </div>
                        <div class="row container-1 col-xl-12">
                            <div class="col-xl-6 ">
                                <div class="form-group{{ $errors->has('container_id') ? ' has-error' : '' }}">
                                    {!! Form::label('container_id', __('admin.container')) !!}
                                    {!! Form::select(
                                        'containers[0][container_id]',
                                        array_replace(['to_be_disabled' => __('admin.select')], $containers_type->all()),
                                        old('containers.0.container_id'),
                                        [
                                            'class' => 'form-control',
                                            'required' => 'required',
                                        ],
                                    ) !!}
                                    <small
                                        class="text-danger">{{ $errors->first('containers.0.container_id') }}</small>
                                </div>
                            </div>
                            <div class="col-xl-6 ">
                                <div class="form-group{{ $errors->has('arrival_date') ? ' has-error' : '' }}">
                                    {!! Form::label('arrival_date', __('admin.arrival_date')) !!}
                                    {!! Form::date('containers[0][arrival_date]', old('containers.0.arrival_date'), [
                                        'class' => 'form-control',
                                        'required' => 'required',
                                    ]) !!}
                                    <small
                                        class="text-danger">{{ $errors->first('containers.0.arrival_date') }}</small>
                                </div>
                            </div>
                        </div>
                        <div class="row container-1 col-xl-12 border-bottom mx-0 mb-4">
                            <div class="col-xl-12">
                                <!--begin::Input-->
                                <div class="form-group">
                                    {!! Form::label('containers_count_input', __('admin.containers_count')) !!}
                                    {!! Form::number('containers[0][containers_count]', old('containers.0.containers_count'), [
                                        'id' => 'containers_count_input',
                                        'class' => 'form-control',
                                        'placeholder' => __('admin.containers_count'),
                                        'required' => 'required',
                                        'min' => 1,
                                    ]) !!}
                                    @error('containers.0.containers_count')
                                        <span class="form-text text-danger">{{ $message }}</span>
                                    @enderror
                                </div>
                                <!--end::Input-->
                            </div>
                        </div>

                        @for ($i = 1; $i < count(old('containers', [])); $i++)
                            <div class="row justify-content-end col-12 container-1">
                                <div class="col-xl-1">
                                    <button class="btn btn-danger" type="button" data-toggle="collapse"
                                        data-target="#collapseExample" aria-expanded="false"
                                        aria-controls="collapseExample"
                                        onclick="removeContainer({{ $i }})">
                                        X
                                    </button>
                                </div>
                            </div>
                            <div class="row container-1 col-xl-12 ">

                                <div class="col-xl-6 ">
                                    <div class="form-group{{ $errors->has('branch_id') ? ' has-error' : '' }}">
                                        {!! Form::label('branch_id', __('admin.branch')) !!}
                                        {!! Form::select(
                                            'containers[{{ $i }}][branch_id]',
                                            array_replace(['to_be_disabled' => __('admin.select')], $branches?->toArray() ?? []),
                                            old("containers.$i.branch_id"),
                                            ['id' => 'branch_id', 'class' => 'form-control', 'required' => 'required'],
                                        ) !!}
                                        <small
                                            class="text-danger">{{ $errors->first("containers.$i.branch_id") }}</small>
                                    </div>
                                </div>
                            </div>
                            <div class="row container-1 col-xl-12">
                                <div class="col-xl-6 ">
                                    <div class="form-group{{ $errors->has('container_id') ? ' has-error' : '' }}">
                                        {!! Form::label('container_id', __('admin.container')) !!}
                                        {!! Form::select(
                                            'containers[{{ $i }}][container_id]',
                                            array_replace(['to_be_disabled' => __('admin.select')], $containers_type->all()),
                                            old("containers.$i.container_id"),
                                            [
                                                'id' => 'container_id',
                                                'class' => 'form-control',
                                                'required' => 'required',
                                            ],
                                        ) !!}
                                        <small
                                            class="text-danger">{{ $errors->first("containers.$i.container_id") }}</small>
                                    </div>
                                </div>
                                <div class="col-xl-6 ">
                                    <div class="form-group{{ $errors->has('arrival_date') ? ' has-error' : '' }}">

                                        {!! Form::label('arrival_date', __('admin.arrival_date')) !!}
                                        {!! Form::date('containers[{{ $i }}][arrival_date]', old("containers.$i.arrival_date"), [
                                            'class' => 'form-control',
                                            'required' => 'required',
                                        ]) !!}
                                        <small
                                            class="text-danger">{{ $errors->first("containers.$i.arrival_date") }}</small>
                                    </div>
                                </div>
                            </div>
                            <div class="row container-1 col-xl-12 border-bottom mx-0 mb-4">
                                <div class="col-xl-12">
                                    <!--begin::Input-->
                                    <div class="form-group">
                                        {!! Form::label('containers_count_input', __('admin.containers_count')) !!}
                                        {!! Form::number('containers[{{ $i }}][containers_count]', old("containers.$i.containers_count"), [
                                            'id' => 'containers_count_input',
                                            'class' => 'form-control',
                                            'placeholder' => __('admin.containers_count'),
                                            'min' => 1,
                                            'required' => 'required',
                                        ]) !!}
                                        @error("containers.$i.containers_count")
                                            <span class="form-text text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <!--end::Input-->
                                </div>
                            </div>
                        @endfor
                    </div>
                </div>
            @endforelse
            </section>

            <div class="booking-submit-wrap">
                <button type="submit" class="btn btn-primary booking-submit-btn">
                    <i class="fas fa-check"></i>
                    {{ __('admin.submit') }}
                </button>
                <a href="{{ isset($booking) ? route('bookings.show', $booking) : route('bookings.index') }}" class="btn btn-secondary">
                    <i class="fas fa-times ml-1"></i>
                    {{ __('main.back') }}
                </a>
            </div>
            {!! Form::close() !!}
</div>
@push('js')
    <script>
        var company_employees = {!! json_encode($company_employees) !!};

        $('#company_id').on('change', function() { loadEmployees($(this).val()); });

        function loadEmployees(company_id) {
            company_id = company_id || $('#company_id').val();
            var $empSelect = $('#employee_id');
            if (!$empSelect.length) return;
            $empSelect.find('option').remove();
            $empSelect.append(
                '<option value="to_be_disabled" disabled="disabled" selected="selected">{{ __('admin.select') }}</option>'
            );
            var available_employees = company_employees[company_id];
            if (available_employees) {
                for (const emp in available_employees) {
                    $empSelect.append('<option value="' + emp + '">' + available_employees[emp] + '</option>');
                }
            }
        }

        function companyEmployee(companyId) {
            if (!companyId) return;
            loadEmployees(companyId);
        }

        $(document).ready(function () {
    let containerIndex = $(".containers-div").length; // Track index for new containers

    // Add new container
    $(document).on("click", ".add-container-btn", function (e) {
        e.preventDefault();

        // Get the last container
        let lastContainer = $(".containers-div").last();
        let newContainer = lastContainer.clone(); // Clone the last container

        // Increment the index for the new container
        containerIndex++;

        // Update input names and IDs for uniqueness
        newContainer.find("select, input").each(function () {
            let name = $(this).attr("name");
            let id = $(this).attr("id");

            if (name) {
                // Replace the index in the name (e.g., containers[0][branch_id] -> containers[1][branch_id])
                let newName = name.replace(/\[\d+\]/, "[" + containerIndex + "]");
                $(this).attr("name", newName);
            }
            if (id) {
                // Replace the index in the ID (e.g., branch_id_0 -> branch_id_1)
                let newId = id.replace(/\d+/, containerIndex);
                $(this).attr("id", newId);
            }

            // Clear values for inputs
            if ($(this).is("input")) {
                $(this).val("");
            }
        });

        // Show the delete button for the new container
        newContainer.find(".delete-div").removeClass("d-none");

        // Append the new container after the last one
        lastContainer.after(newContainer);
    });

    // Delete container
    $(document).on("click", ".delete-container", function () {
        if ($(".containers-div").length > 1) {
            $(this).closest(".containers-div").remove();
        }
    });
});
    </script>
    <script>
        $(function() {
            var dtToday = new Date();

            var month = dtToday.getMonth() + 1;
            var day = dtToday.getDate();
            var year = dtToday.getFullYear();
            if (month < 10)
                month = '0' + month.toString();
            if (day < 10)
                day = '0' + day.toString();

            var maxDate = year + '-' + month + '-' + day;

            // or instead:
            // var maxDate = dtToday.toISOString().substr(0, 10);
            $('#permit_end_date_input').attr('min', maxDate);
            $('#discharge_date_input').attr('min', maxDate);
            $('.arrival_date_input').attr('min', maxDate);
        });

        @if (!is_null(old('type_of_action')) || isset($booking))
            var type_of_action =
                "{{ isset($booking) ? $booking?->type_of_action ?? old('type_of_action') : old('type_of_action') }}";
            thirdStep(type_of_action);
        @else
            $('.Inbound_inputs').hide();
        @endif

        @if (isset($booking) || !is_null(old('company_id')))
            companyEmployee(`{{ $booking->company_id ?? old('company_id') }}`);
            @if (isset($booking) && $booking->employee_id)
            $('#employee_id').val('{{ $booking->employee_id }}');
            @elseif (old('employee_id'))
            $('#employee_id').val('{{ old('employee_id') }}');
            @endif
        @endif

        // @if (
            (isset($booking) && !is_null($booking->bookingContainers) && count($booking->bookingContainers) > 0) ||
                !is_null(old('factory_id')))
        //     var factory_id = "{{ $booking->thirdBookings?->factory_id ?? old('factory_id') }}";
        //     //branches(factory_id);
        // @endif

        $('#type_of_action_input').on('change', function() {
            var type_of_action = $(this).val();
            thirdStep(type_of_action);
        });

        // نوع الطلب: طلب نقل (الإجراءات العادية) أو برادات (type_of_action = 4 + بيانات البراد).
        var REEFER_ACTION = '{{ $reeferActionValue }}';

        function applyOrderKind(kind) {
            var $select = $('#type_of_action_input');
            var $reeferOption = $select.find('option[value="' + REEFER_ACTION + '"]');

            $('.order-kind-option').removeClass('active');
            $('.order-kind-radio[value="' + kind + '"]').prop('checked', true).closest('.order-kind-option').addClass('active');

            if (kind === 'reefer') {
                $reeferOption.prop('disabled', false).show();
                $select.val(REEFER_ACTION);
                $('#type_of_action_col').hide();
                $('#reefer_section').show();
            } else {
                $reeferOption.prop('disabled', true).hide();
                if ($select.val() === REEFER_ACTION) {
                    $select.val('');
                }
                $('#type_of_action_col').show();
                $('#reefer_section').hide();
            }
            // '' == 0 is true in JS, so never feed an empty choice to thirdStep().
            if ($select.val() !== '' && $select.val() !== null) {
                thirdStep($select.val());
            }
        }

        $(document).on('change', '.order-kind-radio', function() {
            applyOrderKind($(this).val());
        });

        applyOrderKind('{{ $orderKind }}');

        function thirdStep(type_of_action) {
            // التستيف والصادر البرادات بيانات حاوياتهما مثل التصدير.
            if (type_of_action == 0 || type_of_action == 3 || type_of_action == 4) {
                // ----------- OutBound -----------
                $('.Inbound_inputs').hide();
                var html = `@include('admin.bookings.thirdStep.outbound')`;
                $('#action_section').html(html);
                // ----------- \OutBound -----------
            } else if (type_of_action == 1) {
                // ----------- InBound -----------
                $('.Inbound_inputs').show();
                var html = `@include('admin.bookings.thirdStep.inbound')`;
                $('#action_section').html(html);
                // ----------- \InBound -----------
            } else if (type_of_action == 2) {
                // ----------- Clearance -----------
                $('.Inbound_inputs').hide();
                var html = `@include('admin.bookings.thirdStep.clearance')`;
                $('#action_section').html(html);
                // ----------- \Clearance -----------
            }
        }

        function branches(id, index) {
            console.log(id, index);
            var url = "{{ route('factory.branches', ':id') }}",
                url = url.replace(':id', id);
            var token = '{{ csrf_token() }}';

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                }
            });

            $.ajax({
                url: url,
                method: 'GET',
                success: function(res) {
                    $('#row_' + index).find('select#branches_' + index).append(
                        `<option value="">{{ __('admin.choose_branch') }}</option>`);
                    //console.log($('#row_'+ index).find('select#branches_' + index), jQuery('#row_'+ index).find('tr td:eq(4)'));
                    $.each(res['data'], function(i, v) {
                        $('#row_' + index).find('select#branches_' + index).append(
                            `<option value="${i}" id="branch_${i}">${v}</option>`);
                    });
                }
            })

        }

        function remove(index) {
            $('#row_' + index).remove();
        }
    </script>
@endpush
