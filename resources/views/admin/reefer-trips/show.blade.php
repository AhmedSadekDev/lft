@extends('layouts.admin')
@section('content')
@php
    $canManage = auth()->user()->hasPermissionTo('reefer_trips.manage');
    $field = fn ($name) => old($name, $info[$name] ?? '');
@endphp
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'براد — طلب '.($booking->booking_number ?? $booking->id)])

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 pr-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
        <div class="card-header border-0 flex-wrap">
            <h3 class="card-label mb-0">
                براد — حاوية {{ $container->container_no ?: '#'.$container->id }}
                @if($info['current_status'])
                    <span class="badge badge-light-success mr-2">{{ $info['current_status'] }}</span>
                @endif
            </h3>
            <div class="card-toolbar" style="gap:8px;">
                <a href="{{ route('bookings.show', $booking->id) }}" class="btn btn-light-info">الطلب</a>
                @if(has_app_permission('follow_ups.index'))
                    <a href="{{ route('follow_ups.show', array_filter(['booking_container_id' => $container->id, 'delivery_policy_id' => $policy?->id])) }}" class="btn btn-light-primary">سجل المتابعة</a>
                @endif
                @if($policy)
                    <a href="{{ route('bookings.delivery_policy_land_bol', $policy->id) }}" target="_blank" class="btn btn-light-warning">
                        <i class="fas fa-print"></i> {{ __('main.land_bill_of_lading') }}
                    </a>
                @endif
                <a href="{{ route('reefer_trips.index') }}" class="btn btn-light">{{ __('main.back') }}</a>
            </div>
        </div>

        <div class="card-body">
            {{-- Data owned by the booking / delivery policy (edited in their own screens) --}}
            <h5 class="font-weight-bolder mb-3">بيانات الطلب والبوليصة</h5>
            <div class="row mb-5">
                <div class="col-md-3 mb-2"><strong>رقم الطلب:</strong> {{ $booking->booking_number ?? $booking->id }}</div>
                <div class="col-md-3 mb-2"><strong>الشركة:</strong> {{ $booking->company?->name ?? '—' }}</div>
                <div class="col-md-3 mb-2"><strong>المصنع:</strong> {{ $booking->factory?->name ?? '—' }}</div>
                <div class="col-md-3 mb-2"><strong>رقم الحاوية:</strong> {{ $container->container_no ?: '—' }}</div>
                <div class="col-md-3 mb-2"><strong>التحميل:</strong> {{ $container->loading?->title ?? '—' }}</div>
                <div class="col-md-3 mb-2"><strong>الوصول:</strong> {{ $container->aging?->title ?? '—' }}</div>
                <div class="col-md-3 mb-2"><strong>السائق:</strong> {{ $info['driver_name'] ?: '—' }}</div>
                <div class="col-md-3 mb-2"><strong>العربية:</strong> {{ $info['car_number'] ?: '—' }}</div>
                <div class="col-md-3 mb-2"><strong>عهدة EGP:</strong> {{ $policy ? number_format((float) $info['custody_egp'], 2) : '—' }}</div>
                <div class="col-md-3 mb-2"><strong>عهدة USD:</strong> {{ $info['custody_usd'] !== null ? '$'.number_format($info['custody_usd'], 2) : '—' }}</div>
                @if($policy && $canManage && (int) $policy->is_settled !== 1 && auth()->user()->hasPermissionTo('bookings.update'))
                    <div class="col-md-3 mb-2">
                        <a href="{{ route('bookings.delivery_policy_edit', ['deliveryPolicy' => $policy->id, 'return' => 'booking']) }}" class="btn btn-sm btn-light-warning">تعديل البوليصة والعهدة</a>
                    </div>
                @endif
                @unless($policy)
                    <div class="col-12"><span class="text-muted">لم تُنشأ بوليصة لهذا البراد بعد (يعملها المندوب من التطبيق) — السائق والعربية والعهدة تظهر بعدها.</span></div>
                @endunless
            </div>

            {{-- Hi-Freight sheet fields --}}
            <h5 class="font-weight-bolder mb-3">بيانات البراد (شيت هاي فريت)</h5>
            @unless($detailsReady)
                <div class="alert alert-warning">
                    حقول الشيت غير مفعّلة بعد — طبّق <code>docs/sql/2026-11-30-reefer-details-on-booking-containers.sql</code> ثم أعد تحميل الصفحة.
                </div>
            @endunless
            @if($canManage && $detailsReady)
                <form method="post" action="{{ route('reefer_trips.details', $container->id) }}" class="mb-5">
                    @csrf
                    @method('PUT')
                    <div class="row">
                        @foreach($detailFields as $name => $label)
                            <div class="form-group col-md-3">
                                <label class="font-weight-bold">{{ $label }}</label>
                                <input type="text" name="{{ $name }}" class="form-control" maxlength="191" value="{{ $field($name) }}">
                            </div>
                        @endforeach
                        <div class="form-group col-md-12">
                            <label class="font-weight-bold">ملاحظات</label>
                            <textarea name="notes" rows="2" class="form-control" maxlength="5000">{{ old('notes', $info['notes'] ?? '') }}</textarea>
                        </div>
                    </div>
                    <button class="btn btn-primary font-weight-bolder">حفظ بيانات البراد</button>
                </form>
            @else
                <div class="row mb-5">
                    @foreach($detailFields as $name => $label)
                        <div class="col-md-3 mb-2"><strong>{{ $label }}:</strong> {{ $info[$name] ?: '—' }}</div>
                    @endforeach
                    <div class="col-12"><strong>ملاحظات:</strong> {{ $info['notes'] ?: '—' }}</div>
                </div>
            @endif

            {{-- 11-stage timeline: same rows the agent app writes --}}
            <h5 class="font-weight-bolder mb-3">مسار الرحلة <small class="text-muted">(نفس مراحل التطبيق)</small></h5>
            @if(! $policy)
                <div class="alert alert-light">المسار يبدأ بعد إنشاء بوليصة التسليم.</div>
            @else
                <form method="post" action="{{ route('reefer_trips.timeline', $container->id) }}" class="mb-5">
                    @csrf
                    @method('PUT')
                    <div class="table-responsive">
                        <table class="table no-datatable">
                            <thead class="thead-light">
                                <tr><th style="width:36px">#</th><th>المرحلة</th><th style="width:240px">الوقت</th><th>ملاحظات</th></tr>
                            </thead>
                            <tbody>
                                @foreach($timeline as $row)
                                    <tr>
                                        <td>{{ $row['stage'] }}</td>
                                        <td>{{ $row['label'] }}</td>
                                        <td>
                                            @if($row['notes_only'])
                                                <span class="text-muted">—</span>
                                            @elseif($canManage)
                                                <input type="datetime-local" name="stages[{{ $row['stage'] }}][occurred_at]" class="form-control"
                                                       value="{{ old('stages.'.$row['stage'].'.occurred_at', $row['occurred_at'] ? \Carbon\Carbon::parse($row['occurred_at'])->format('Y-m-d\TH:i') : '') }}">
                                            @else
                                                {{ $row['occurred_at'] ?: '—' }}
                                            @endif
                                        </td>
                                        <td>
                                            @if($canManage)
                                                <input type="text" name="stages[{{ $row['stage'] }}][notes]" class="form-control" maxlength="2000"
                                                       value="{{ old('stages.'.$row['stage'].'.notes', $row['notes']) }}">
                                            @else
                                                {{ $row['notes'] ?: '—' }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($canManage)
                        <div class="row">
                            <div class="form-group col-md-5">
                                <label class="font-weight-bold">تسجيل حالة في سجل المتابعة (اختياري)</label>
                                <input type="text" name="status_text" class="form-control" maxlength="255" placeholder="مثال: في الجمرك / في الطريق">
                            </div>
                            <div class="form-group col-md-5">
                                <label class="font-weight-bold">ملاحظة الحالة</label>
                                <input type="text" name="status_notes" class="form-control" maxlength="2000">
                            </div>
                        </div>
                        <small class="text-muted d-block mb-2">المراحل الفاضية لا تُمسح من هنا — تتحدث المراحل المكتوبة فقط.</small>
                        <button class="btn btn-primary font-weight-bolder">حفظ المسار</button>
                    @endif
                </form>
            @endif

            <h5 class="font-weight-bolder mb-3">سجل المتابعة</h5>
            <table class="table no-datatable">
                <thead class="thead-light">
                    <tr><th>الحالة</th><th>وقت الحدث</th><th>التسجيل</th><th>بواسطة</th><th>ملاحظات</th></tr>
                </thead>
                <tbody>
                    @forelse($history as $row)
                        <tr>
                            <td>{{ $row->status_text }}</td>
                            <td>{{ optional($row->occurred_at)->format('Y-m-d H:i') }}</td>
                            <td>{{ optional($row->recorded_at)->format('Y-m-d H:i') }}</td>
                            <td>{{ $row->creator?->name ?? '—' }}</td>
                            <td>{{ $row->notes ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">لا تحديثات</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
