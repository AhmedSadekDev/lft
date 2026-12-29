@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'تصفية الأسطول'])
    @include('admin.fleet.partials.nav')

    <div class="card card-custom gutter-b">
        <div class="card-body">
            <form method="GET" class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label>شهر</label>
                    <input type="month" name="month" value="{{ request('month', now()->format('Y-m')) }}" class="form-control">
                </div>
                <div class="col-md-2 mb-2">
                    <label>أو سنة</label>
                    <input type="number" name="year" value="{{ request('year') }}" class="form-control" placeholder="2026">
                </div>
                <div class="col-md-3 mb-2">
                    <label>العربية</label>
                    <select name="car_id" class="form-control">
                        <option value="">كل سيارات الشركة</option>
                        @foreach($cars as $car)
                            <option value="{{ $car->id }}" @selected((int) $carId === (int) $car->id)>{{ $car->fleetLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-2">
                    <button class="btn btn-primary">عرض</button>
                    <a class="btn btn-success" href="{{ route('fleet.report.excel', request()->only(['month', 'year', 'car_id'])) }}"><i class="fas fa-file-excel"></i> Excel</a>
                    <a class="btn btn-danger" href="{{ route('fleet.report.pdf', request()->only(['month', 'year', 'car_id'])) }}"><i class="fas fa-file-pdf"></i> PDF</a>
                </div>
            </form>
            <div class="text-muted mt-2">{{ $label }} — من {{ $from }} إلى {{ $to }}</div>
        </div>
    </div>

    <div class="card card-custom gutter-b">
        <div class="card-body table-responsive">
            <table class="table table-hover no-datatable">
                <thead>
                    <tr>
                        <th>العربية</th>
                        <th>قيمة النقلات</th>
                        <th>مصروف السواقين</th>
                        <th>الصيانة</th>
                        <th>قطع الغيار</th>
                        <th>الصافي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['cars'] as $row)
                        <tr>
                            <td><a href="{{ route('fleet.car', ['car' => $row['car'], 'month' => substr($from, 0, 7)]) }}">{{ $row['car']->fleetLabel() }}</a></td>
                            <td>{{ number_format($row['trip_amount'], 2) }}</td>
                            <td>{{ number_format($row['driver_expenses'], 2) }}</td>
                            <td>{{ number_format($row['maintenance'], 2) }}</td>
                            <td>{{ number_format($row['parts'], 2) }}</td>
                            <td class="font-weight-bold">{{ number_format($row['net'], 2) }}</td>
                        </tr>
                        @foreach($row['trips'] as $trip)
                            <tr class="text-muted">
                                <td colspan="2">{{ $trip->trip_date?->format('Y-m-d') }} — {{ $trip->kindLabel() }} — {{ $trip->driver?->name }}</td>
                                <td colspan="4">{{ $trip->destination }} {{ $trip->counterparty }} — {{ number_format($trip->trip_amount, 2) }}</td>
                            </tr>
                        @endforeach
                        @foreach($row['policies'] as $policy)
                            <tr class="text-muted">
                                <td colspan="2">بوليصة {{ $policy->getRawOriginal('date') ?: $policy->id }} — {{ $policy->driver?->name }}</td>
                                <td colspan="4">قيمة {{ number_format((float) ($policy->cost ?? 0), 2) }} — مصروف {{ number_format((float) $policy->car_expenses->sum('value'), 2) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-weight-bold">
                        <td>الإجمالي</td>
                        <td>{{ number_format($report['totals']['trip_amount'], 2) }}</td>
                        <td>{{ number_format($report['totals']['driver_expenses'], 2) }}</td>
                        <td>{{ number_format($report['totals']['maintenance'], 2) }}</td>
                        <td>{{ number_format($report['totals']['parts'], 2) }}</td>
                        <td>{{ number_format($report['totals']['net'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
