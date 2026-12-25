@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'متابعة أصول السيارات'])
    @include('admin.fleet.partials.nav')

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
        <div class="card-header border-0">
            <div class="card-title">
                <h3 class="card-label">سيارات الشركة</h3>
                <div class="text-muted font-size-sm">العربيات المتعلّمة «سيارة شركة». تصفية {{ $month }}</div>
            </div>
        </div>
        <div class="card-body">
            @if($cars->isEmpty())
                <p class="text-muted">لا توجد سيارة شركة بعد. علّم العربيات من القائمة تحت.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-hover no-datatable">
                        <thead>
                            <tr>
                                <th>العربية</th>
                                <th>العداد</th>
                                <th>نقلات الشهر</th>
                                <th>مصروف السواقين</th>
                                <th>صيانة وقطع</th>
                                <th>صافي الشهر</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['cars'] as $row)
                                <tr>
                                    <td><a href="{{ route('fleet.car', $row['car']) }}">{{ $row['car']->fleetLabel() }}</a></td>
                                    <td>{{ $row['car']->odometer ? number_format($row['car']->odometer) : '—' }}</td>
                                    <td>{{ number_format($row['trip_amount'], 2) }}</td>
                                    <td>{{ number_format($row['driver_expenses'], 2) }}</td>
                                    <td>{{ number_format($row['maintenance'] + $row['parts'], 2) }}</td>
                                    <td class="font-weight-bold">{{ number_format($row['net'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    @if(has_app_permission('fleet.manage') && $unmarked->isNotEmpty())
    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">تعليم سيارات الشركة</h3></div>
        <div class="card-body">
            <p class="text-muted">العربيات دي لسه برّه الأسطول. علّم سيارات المكتب عشان تدخل المتابعة.</p>
            <form method="POST" action="{{ route('fleet.cars.mark-company') }}">
                @csrf
                <div class="row">
                    @foreach($unmarked as $car)
                        <div class="col-md-3 mb-2">
                            <label class="checkbox">
                                <input type="checkbox" name="car_ids[]" value="{{ $car->id }}">
                                {{ $car->car_number }}
                            </label>
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-primary mt-3">تعليم المحدد كسيارة شركة</button>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
