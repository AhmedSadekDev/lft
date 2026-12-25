@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => $driver->name])
    @include('admin.fleet.partials.nav')

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="alert alert-light border">المتبقي مع {{ $driver->name }}: <strong>{{ number_format($balance, 2) }}</strong> ج.م. الرصيد يفضل مع السواق لو غيّر العربية.</div>

    @if(has_app_permission('fleet.manage'))
    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">حركة جديدة</h3></div>
        <div class="card-body">
            <form method="POST" action="{{ route('fleet.driver.entries.store', $driver) }}" class="row">
                @csrf
                <div class="col-md-2 mb-2"><input type="date" name="entry_date" value="{{ now()->toDateString() }}" class="form-control" required></div>
                <div class="col-md-2 mb-2">
                    <select name="kind" class="form-control">
                        @foreach(\App\Models\FleetDriverEntry::KINDS as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="category" class="form-control">
                        <option value="">البند</option>
                        @foreach(\App\Models\FleetDriverEntry::CATEGORIES as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="car_id" class="form-control">
                        <option value="">العربية</option>
                        @foreach($cars as $car)
                            <option value="{{ $car->id }}">{{ $car->fleetLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2"><input type="number" step="0.01" name="amount" class="form-control" placeholder="المبلغ" required></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">حفظ</button></div>
                <div class="col-md-6 mb-2"><input name="notes" class="form-control" placeholder="ملاحظات التصفية"></div>
            </form>
        </div>
    </div>
    @endif

    <div class="card card-custom gutter-b">
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>التاريخ</th><th>الحركة</th><th>البند</th><th>العربية</th><th>المبلغ</th><th>الرصيد بعده</th><th>ملاحظات</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>{{ $row['entry']->entry_date?->format('Y-m-d') }}</td>
                            <td>{{ $row['entry']->kindLabel() }}</td>
                            <td>{{ $row['entry']->categoryLabel() }}</td>
                            <td>{{ $row['entry']->car?->fleetLabel() ?? '—' }}</td>
                            <td>{{ number_format($row['entry']->amount, 2) }}</td>
                            <td>{{ number_format($row['after'], 2) }}</td>
                            <td>{{ $row['entry']->notes ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted">لا توجد حركات</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
