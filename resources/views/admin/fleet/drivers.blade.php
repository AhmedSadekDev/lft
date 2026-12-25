@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'حسابات السواقين'])
    @include('admin.fleet.partials.nav')
    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">حساب السواق يتبع السواق، مش العربية</h3></div>
        <div class="card-body table-responsive">
            <table class="table table-hover no-datatable">
                <thead><tr><th>السواق</th><th>الهاتف</th><th>المتبقي معه</th></tr></thead>
                <tbody>
                    @foreach($drivers as $driver)
                        <tr>
                            <td><a href="{{ route('fleet.driver', $driver) }}">{{ $driver->name }}</a></td>
                            <td>{{ $driver->phone ?: '—' }}</td>
                            <td class="font-weight-bold">{{ number_format($balances[$driver->id] ?? 0, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
