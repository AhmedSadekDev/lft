@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => $driver->name])
    @include('admin.fleet.partials.nav')
    @include('admin.fleet.partials.export', ['route' => 'fleet.driver.export', 'params' => ['driver' => $driver]])

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="alert alert-light border">
        المتبقي مع {{ $driver->name }}: <strong>{{ number_format($balance, 2) }}</strong> ج.م.
        الرصيد يفضل مع السواق لو غيّر العربية.
        عهدة ومصروف بوالص سيارات الشركة غير المسوّاة بيدخلوا الحساب لوحدهم.
        البوليصة المتسوّاة في التشغيل بتظهر ومش بتتحسب تاني. لو الفلوس فضلت مع السواق بعد التسوية، سجّل عهدة بالمتبقي.
    </div>

    @if(has_app_permission('fleet.manage'))
    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">حركة جديدة</h3></div>
        <div class="card-body">
            <p class="text-muted">المصروف لازم على عربية. أجر السواق يتسجل «مصروف شخصي». متسجلش تاني عهدة أو مصروف البوليصة لو ظاهرين تحت.</p>
            @if($categoriesReady)
                <form method="POST" action="{{ route('fleet.expense-categories.store') }}" class="form-inline mb-3">
                    @csrf
                    <input name="name" class="form-control mr-2" maxlength="40" placeholder="بند جديد، مثال: ميزان" required>
                    <button class="btn btn-light-primary">إضافة بند</button>
                </form>
            @else
                <p class="text-muted">إضافة بنود جديدة تحتاج تشغيل ملف SQL <code>docs/sql/2026-12-30-fleet-expense-categories.sql</code>.</p>
            @endif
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
                        @foreach($categories as $key => $label)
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
                <thead><tr><th>التاريخ</th><th>الحركة</th><th>البند</th><th>العربية</th><th>المبلغ</th><th>الرصيد بعده</th><th>ملاحظات</th><th></th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr class="{{ empty($row['counts']) ? 'text-muted' : '' }}">
                            <td>{{ $row['date'] }}</td>
                            <td>{{ $row['kind_label'] }}</td>
                            <td>{{ $row['category_label'] }}</td>
                            <td>{{ $row['car_label'] }}</td>
                            <td>{{ number_format($row['amount'], 2) }}</td>
                            <td>{{ number_format($row['after'], 2) }}</td>
                            <td>{{ $row['notes'] }}</td>
                            <td>
                                @if(has_app_permission('fleet.manage') && !empty($row['entry']) && $row['entry']->isManual())
                                    <form method="POST" action="{{ route('fleet.driver.entries.destroy', $row['entry']) }}" onsubmit="return confirm('مسح الحركة؟')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-light-danger">مسح</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        @if(has_app_permission('fleet.manage') && !empty($row['entry']) && $row['entry']->isManual())
                            <tr>
                                <td colspan="8">
                                    <form method="POST" action="{{ route('fleet.driver.entries.update', $row['entry']) }}" class="row">
                                        @csrf
                                        @method('PUT')
                                        <div class="col-md-2 mb-2"><input type="date" name="entry_date" value="{{ $row['entry']->entry_date?->format('Y-m-d') }}" class="form-control" required></div>
                                        <div class="col-md-2 mb-2">
                                            <select name="kind" class="form-control">
                                                @foreach(\App\Models\FleetDriverEntry::KINDS as $key => $label)
                                                    <option value="{{ $key }}" @selected($row['entry']->kind === $key)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-2">
                                            <select name="category" class="form-control">
                                                <option value="">البند</option>
                                                @foreach($categories as $key => $label)
                                                    <option value="{{ $key }}" @selected($row['entry']->category === $key)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-2">
                                            <select name="car_id" class="form-control">
                                                <option value="">العربية</option>
                                                @foreach($cars as $car)
                                                    <option value="{{ $car->id }}" @selected((int) $row['entry']->car_id === (int) $car->id)>{{ $car->fleetLabel() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-2"><input type="number" step="0.01" name="amount" value="{{ $row['entry']->amount }}" class="form-control" required></div>
                                        <div class="col-md-2 mb-2"><button class="btn btn-sm btn-primary">تعديل</button></div>
                                        <div class="col-md-6 mb-2"><input name="notes" value="{{ $row['entry']->notes }}" class="form-control" placeholder="ملاحظات"></div>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="8" class="text-muted">لا توجد حركات</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
