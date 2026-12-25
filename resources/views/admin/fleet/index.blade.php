@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'متابعة أصول السيارات'])
    @include('admin.fleet.partials.nav')

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
        <div class="card-header border-0">
            <div class="card-title">
                <h3 class="card-label">سيارات الشركة</h3>
                <div class="text-muted font-size-sm">العربيات المتعلّمة «سيارة شركة» من شاشة السيارات. تصفية {{ $month }}</div>
            </div>
        </div>
        <div class="card-body">
            @if($cars->isEmpty())
                <p class="text-muted mb-0">لا توجد سيارة شركة بعد. افتح السيارة من شاشة السيارات واختر «سيارة شركة».</p>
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
</div>
@endsection
