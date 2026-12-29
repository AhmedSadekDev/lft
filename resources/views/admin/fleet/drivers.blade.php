@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'حسابات السواقين'])
    @include('admin.fleet.partials.nav')
    @if(! $driversReady)
        <div class="alert alert-warning">كل السواقين ظاهرين لحد ما يتشغّل ملف SQL «نوع السواق» (docs/sql/2026-12-28-fleet-driver-ownership.sql).</div>
    @endif
    <div class="card card-custom gutter-b">
        <div class="card-header">
            <h3 class="card-title">حساب السواق يتبع السواق، مش العربية</h3>
            <div class="card-toolbar">
                @include('admin.fleet.partials.export', ['route' => 'fleet.drivers.export', 'class' => ''])
            </div>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-hover no-datatable">
                <thead><tr><th>السواق</th><th>الهاتف</th><th>المتبقي معه</th></tr></thead>
                <tbody>
                    @forelse($drivers as $driver)
                        <tr>
                            <td>
                                <a href="{{ route('fleet.driver', $driver) }}">{{ $driver->name }}</a>
                                @if($driversReady && ! $driver->isCompanyOwned())
                                    <span class="badge badge-light ml-1" title="ظاهر لأن معاه رصيد">سواق غريب</span>
                                @endif
                            </td>
                            <td>{{ $driver->phonesText() ?: '—' }}</td>
                            <td class="font-weight-bold">{{ number_format($balances[$driver->id] ?? 0, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">مفيش سواقين شركة لسه. علّمهم من تحت أو من صفحة السائقين.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($driversReady && has_app_permission('fleet.manage') && $unmarkedDrivers->isNotEmpty())
    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">تعليم سواقين الشركة</h3></div>
        <div class="card-body">
            <p class="text-muted">السواقين دول متسجلين «سواق غريب». علّم اللي بيسوقوا عربيات المكتب عشان يدخلوا الحسابات.</p>
            <form method="POST" action="{{ route('fleet.drivers.mark-company') }}">
                @csrf
                <div class="row">
                    @foreach($unmarkedDrivers as $driver)
                        <div class="col-md-3 mb-2">
                            <label class="checkbox">
                                <input type="checkbox" name="driver_ids[]" value="{{ $driver->id }}">
                                {{ $driver->name }}
                            </label>
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-primary mt-3">تعليم المحدد كسواق شركة</button>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
