@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => __('main.reefer_trips')])
    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
        <div class="card-header border-0 flex-wrap">
            <div>
                <h3 class="card-label mb-1">{{ __('main.reefer_trips') }}</h3>
                <small class="text-muted">البرادات هي طلبات «صادر برادات» — كل براد حاوية داخل الطلب. الإنشاء والتعديل من شاشة الطلبات.</small>
            </div>
            <div class="card-toolbar" style="gap:8px;">
                @if(auth()->user()->hasPermissionTo('bookings.create'))
                    <a href="{{ route('bookings.create') }}" class="btn btn-primary font-weight-bolder">
                        <i class="fas fa-plus"></i> طلب جديد (اختر صادر برادات)
                    </a>
                @endif
                <a href="{{ route('bookings.index') }}" class="btn btn-light">كل الطلبات</a>
            </div>
        </div>
        <div class="card-body">
            @unless($detailsReady)
                <div class="alert alert-warning">
                    حقول شيت البراد (إذن الشحن، الديل الأجنبي، الوجهة...) غير مفعّلة بعد — طبّق
                    <code>docs/sql/2026-11-30-reefer-details-on-booking-containers.sql</code>.
                    باقي البيانات (الطلب، السائق، العربية، العهدة، المرحلة) شغّالة.
                </div>
            @endunless
            <form method="get" class="mb-4 row" style="gap:0;">
                <div class="col-md-4">
                    <input type="text" name="q" class="form-control" placeholder="بحث: رقم الطلب / الحاوية / إذن الشحن / السائق / العربية" value="{{ $q }}">
                </div>
                <div class="col-md-3">
                    <input type="text" name="country" class="form-control" placeholder="الدولة" value="{{ $country }}">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-primary">تصفية</button>
                </div>
            </form>
            <div class="table-responsive">
            <table class="table no-datatable">
                <thead class="thead-light">
                    <tr>
                        <th>الطلب</th>
                        <th>الشركة</th>
                        <th>رقم الحاوية</th>
                        <th>إذن الشحن</th>
                        <th>الديل الأجنبي</th>
                        <th>السائق</th>
                        <th>العربية</th>
                        <th>الوجهة</th>
                        <th>عهدة EGP / USD</th>
                        <th>آخر مرحلة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php($c = $row['container'])
                        @php($i = $row['info'])
                        <tr>
                            <td>
                                <a href="{{ route('bookings.show', $c->booking_id) }}">
                                    {{ $c->booking?->booking_number ?? $c->booking_id }}
                                </a>
                            </td>
                            <td>{{ $c->booking?->company?->name ?? '—' }}</td>
                            <td>{{ $c->container_no ?: '—' }}</td>
                            <td>{{ $i['permit_number'] ?: '—' }}</td>
                            <td>{{ $i['foreign_trailer'] ?: '—' }}</td>
                            <td>{{ $i['driver_name'] ?: '—' }}</td>
                            <td>{{ $i['car_number'] ?: '—' }}</td>
                            <td>{{ $i['destination_country'] ?: ($c->loading?->title ?? '—') }}</td>
                            <td>
                                @if($i['delivery_policy_id'])
                                    {{ number_format((float) $i['custody_egp'], 2) }}
                                    / {{ $i['custody_usd'] !== null ? '$'.number_format($i['custody_usd'], 2) : '—' }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if($i['current_status'])
                                    <span class="badge badge-light-success">{{ $i['current_status'] }}</span>
                                @elseif(! $i['delivery_policy_id'])
                                    <span class="text-muted">بدون بوليصة</span>
                                @else
                                    <span class="text-muted">لم يبدأ</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <a href="{{ route('reefer_trips.show', $c->id) }}" class="btn btn-sm btn-light-primary">التفاصيل</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="text-center text-muted">لا توجد برادات — أنشئ طلباً من نوع «صادر برادات» وأضف له حاويات</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            {{ $containers->links() }}
        </div>
    </div>
</div>
@endsection
