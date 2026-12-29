@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => $car->fleetLabel()])
    @include('admin.fleet.partials.nav')

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card card-custom gutter-b">
        <div class="card-body d-flex flex-wrap justify-content-between" style="gap: 12px;">
            <div>
                <h3 class="mb-1">{{ $car->fleetLabel() }}</h3>
                <div class="text-muted">عداد حالي: {{ $car->odometer ? number_format($car->odometer) : 'غير مسجّل' }}</div>
                @include('admin.fleet.partials.export', ['route' => 'fleet.car.export', 'params' => ['car' => $car, 'month' => $month], 'class' => 'mt-3'])
            </div>
            <form method="GET" class="form-inline">
                <input type="month" name="month" value="{{ $month }}" class="form-control mr-2">
                <button class="btn btn-primary">عرض الشهر</button>
            </form>
        </div>
    </div>

    <div class="row">
        @foreach([
            'قيمة النقلات' => $row['trip_amount'],
            'مصروف السواقين' => $row['driver_expenses'],
            'صيانة' => $row['maintenance'],
            'قطع غيار' => $row['parts'],
            'صافي الشهر' => $row['net'],
        ] as $label => $value)
            <div class="col-md-2 col-sm-6 mb-3">
                <div class="card card-custom"><div class="card-body py-4">
                    <div class="text-muted">{{ $label }}</div>
                    <div class="font-weight-bold font-size-h5">{{ number_format($value, 2) }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    @if(has_app_permission('fleet.manage'))
    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">تسجيل نقلة</h3></div>
        <div class="card-body">
            <p class="text-muted">نقلات الحاويات بتتجاب من البوالص. هنا مكتب خارجي أو براد أو نقلة تانية.</p>
            <form method="POST" action="{{ route('fleet.trips.store', $car) }}" class="row">
                @csrf
                <div class="col-md-2 mb-2"><input type="date" name="trip_date" value="{{ now()->toDateString() }}" class="form-control" required></div>
                <div class="col-md-2 mb-2">
                    <select name="kind" class="form-control">
                        @foreach(\App\Models\FleetTrip::KINDS as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="driver_id" class="form-control">
                        <option value="">السواق</option>
                        @foreach($drivers as $driver)
                            <option value="{{ $driver->id }}">{{ $driver->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2"><input type="text" name="destination" class="form-control" placeholder="راحت فين"></div>
                <div class="col-md-2 mb-2"><input type="text" name="counterparty" class="form-control" placeholder="المكتب / الشركة"></div>
                <div class="col-md-2 mb-2"><input type="number" step="0.01" name="trip_amount" class="form-control" placeholder="قيمة النقلة" required></div>
                <div class="col-md-2 mb-2"><input type="number" step="0.01" name="custody_amount" class="form-control" placeholder="عهدة السواق"></div>
                <div class="col-md-2 mb-2"><input type="number" name="odometer" class="form-control" placeholder="العداد"></div>
                <div class="col-md-4 mb-2"><input type="text" name="notes" class="form-control" placeholder="ملاحظات"></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">حفظ النقلة</button></div>
            </form>
        </div>
    </div>

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">تسجيل صيانة</h3></div>
        <div class="card-body">
            <form method="POST" action="{{ route('fleet.maintenance.store', $car) }}" class="row">
                @csrf
                <div class="col-md-2 mb-2"><input type="date" name="maintained_at" value="{{ now()->toDateString() }}" class="form-control" required></div>
                <div class="col-md-3 mb-2"><input type="text" name="title" class="form-control" placeholder="الصيانة" required></div>
                <div class="col-md-2 mb-2"><input type="number" step="0.01" name="cost" class="form-control" placeholder="التكلفة" required></div>
                <div class="col-md-2 mb-2"><input type="number" name="odometer" class="form-control" placeholder="العداد"></div>
                <div class="col-md-3 mb-2">
                    <select name="driver_id" class="form-control">
                        <option value="">السواق لو اتدفعت من العهدة</option>
                        @foreach($drivers as $driver)
                            <option value="{{ $driver->id }}">{{ $driver->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-2">
                    <label class="checkbox"><input type="checkbox" name="paid_from_custody" value="1"> مدفوعة من عهدة السواق</label>
                </div>
                <div class="col-md-4 mb-2"><input type="text" name="notes" class="form-control" placeholder="ملاحظات"></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">حفظ الصيانة</button></div>
            </form>
        </div>
    </div>
    @endif

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">نقلات الشهر المسجّلة في الأسطول</h3></div>
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>التاريخ</th><th>النوع</th><th>السواق</th><th>الوجهة</th><th>الطرف</th><th>القيمة</th><th>العداد</th><th></th></tr></thead>
                <tbody>
                    @forelse($trips as $trip)
                        @php $custody = $trip->entries->firstWhere('kind', 'custody'); @endphp
                        <tr>
                            <td>{{ $trip->trip_date?->format('Y-m-d') }}</td>
                            <td>
                                {{ $trip->kindLabel() }}
                                @if($trip->kind === 'container')
                                    <div class="text-muted small">الحاوية بتتحسب من البوليصة. امسح السطر ده لو متكرر.</div>
                                @endif
                            </td>
                            <td>{{ $trip->driver?->name ?? '—' }}</td>
                            <td>{{ $trip->destination ?: '—' }}</td>
                            <td>{{ $trip->counterparty ?: '—' }}</td>
                            <td>{{ number_format($trip->trip_amount, 2) }}</td>
                            <td>{{ $trip->odometer ?: '—' }}</td>
                            <td>
                                @if(has_app_permission('fleet.manage'))
                                    <form method="POST" action="{{ route('fleet.trips.destroy', $trip) }}" onsubmit="return confirm('مسح النقلة وعهدتها؟')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-light-danger">مسح</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        @if(has_app_permission('fleet.manage'))
                            <tr>
                                <td colspan="8">
                                    <form method="POST" action="{{ route('fleet.trips.update', $trip) }}" class="row">
                                        @csrf
                                        @method('PUT')
                                        <div class="col-md-2 mb-2"><input type="date" name="trip_date" value="{{ $trip->trip_date?->format('Y-m-d') }}" class="form-control" required></div>
                                        <div class="col-md-2 mb-2">
                                            <select name="kind" class="form-control">
                                                @foreach(\App\Models\FleetTrip::KINDS as $key => $label)
                                                    <option value="{{ $key }}" @selected($trip->kind === $key)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-2">
                                            <select name="driver_id" class="form-control">
                                                <option value="">السواق</option>
                                                @foreach($drivers as $driver)
                                                    <option value="{{ $driver->id }}" @selected((int) $trip->driver_id === (int) $driver->id)>{{ $driver->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-2"><input type="number" step="0.01" name="trip_amount" value="{{ $trip->trip_amount }}" class="form-control" required></div>
                                        <div class="col-md-2 mb-2"><input type="number" step="0.01" name="custody_amount" value="{{ $custody?->amount }}" class="form-control" placeholder="العهدة"></div>
                                        <div class="col-md-2 mb-2"><input type="number" name="odometer" value="{{ $trip->odometer }}" class="form-control" placeholder="العداد"></div>
                                        <div class="col-md-3 mb-2"><input type="text" name="destination" value="{{ $trip->destination }}" class="form-control" placeholder="الوجهة"></div>
                                        <div class="col-md-3 mb-2"><input type="text" name="counterparty" value="{{ $trip->counterparty }}" class="form-control" placeholder="الطرف"></div>
                                        <div class="col-md-4 mb-2"><input type="text" name="notes" value="{{ $trip->notes }}" class="form-control" placeholder="ملاحظات"></div>
                                        <div class="col-md-2 mb-2"><button class="btn btn-sm btn-primary">تعديل</button></div>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="8" class="text-muted">لا توجد نقلات يدوية في هذا الشهر</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">بوالص التشغيل على العربية</h3></div>
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>التاريخ</th><th>السواق</th><th>قيمة النقلة</th><th>العهدة</th><th>مصروف مسجّل</th></tr></thead>
                <tbody>
                    @forelse($row['policies'] as $policy)
                        <tr>
                            <td>{{ $policy->getRawOriginal('date') ?: $policy->getRawOriginal('created_at') }}</td>
                            <td>{{ $policy->driver?->name ?? '—' }}</td>
                            <td>{{ number_format((float) ($policy->cost ?? 0), 2) }}</td>
                            <td>{{ number_format((float) ($policy->money_transfer?->value ?? 0), 2) }}</td>
                            <td>{{ number_format((float) $policy->car_expenses->sum('value'), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">لا توجد بوالص في هذا الشهر</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">حركات السواقين على العربية في الشهر</h3></div>
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>التاريخ</th><th>السواق</th><th>الحركة</th><th>البند</th><th>المبلغ</th></tr></thead>
                <tbody>
                    @forelse($entries as $entry)
                        <tr>
                            <td>{{ $entry->entry_date?->format('Y-m-d') }}</td>
                            <td>{{ $entry->driver?->name ?? '—' }}</td>
                            <td>{{ $entry->kindLabel() }}</td>
                            <td>{{ $entry->categoryLabel() }}</td>
                            <td>{{ number_format($entry->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">لا توجد حركات في هذا الشهر</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6">
            <div class="card card-custom gutter-b">
                <div class="card-header"><h3 class="card-title">صيانة الشهر</h3></div>
                <div class="card-body table-responsive">
                    <table class="table no-datatable">
                        <thead><tr><th>التاريخ</th><th>البيان</th><th>العداد</th><th>التكلفة</th><th></th></tr></thead>
                        <tbody>
                            @forelse($maintenances as $item)
                                <tr>
                                    <td>{{ $item->maintained_at?->format('Y-m-d') }}</td>
                                    <td>
                                        {{ $item->title }}
                                        @if($item->paid_from_custody)<span class="text-muted">من العهدة — {{ $item->driver?->name }}</span>@endif
                                    </td>
                                    <td>{{ $item->odometer ?: '—' }}</td>
                                    <td>{{ number_format($item->cost, 2) }}</td>
                                    <td>
                                        @if(has_app_permission('fleet.manage'))
                                            <form method="POST" action="{{ route('fleet.maintenance.destroy', $item) }}" onsubmit="return confirm('مسح الصيانة؟')">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-light-danger">مسح</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                @if(has_app_permission('fleet.manage'))
                                    <tr>
                                        <td colspan="5">
                                            <form method="POST" action="{{ route('fleet.maintenance.update', $item) }}" class="row">
                                                @csrf
                                                @method('PUT')
                                                <div class="col-md-3 mb-2"><input type="date" name="maintained_at" value="{{ $item->maintained_at?->format('Y-m-d') }}" class="form-control" required></div>
                                                <div class="col-md-3 mb-2"><input type="text" name="title" value="{{ $item->title }}" class="form-control" required></div>
                                                <div class="col-md-2 mb-2"><input type="number" step="0.01" name="cost" value="{{ $item->cost }}" class="form-control" required></div>
                                                <div class="col-md-2 mb-2"><input type="number" name="odometer" value="{{ $item->odometer }}" class="form-control"></div>
                                                <div class="col-md-2 mb-2">
                                                    <select name="driver_id" class="form-control">
                                                        <option value="">السواق</option>
                                                        @foreach($drivers as $driver)
                                                            <option value="{{ $driver->id }}" @selected((int) $item->driver_id === (int) $driver->id)>{{ $driver->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-6 mb-2">
                                                    <label class="checkbox"><input type="checkbox" name="paid_from_custody" value="1" @checked($item->paid_from_custody)> مدفوعة من عهدة السواق</label>
                                                </div>
                                                <div class="col-md-4 mb-2"><input type="text" name="notes" value="{{ $item->notes }}" class="form-control" placeholder="ملاحظات"></div>
                                                <div class="col-md-2 mb-2"><button class="btn btn-sm btn-primary">تعديل</button></div>
                                            </form>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr><td colspan="5" class="text-muted">لا توجد صيانة في هذا الشهر</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card card-custom gutter-b">
                <div class="card-header"><h3 class="card-title">قطع مصروفة في الشهر</h3></div>
                <div class="card-body table-responsive">
                    <table class="table no-datatable">
                        <thead><tr><th>التاريخ</th><th>الصنف</th><th>الكمية</th><th>التكلفة</th><th></th></tr></thead>
                        <tbody>
                            @forelse($issues as $issue)
                                <tr>
                                    <td>{{ $issue->issued_at?->format('Y-m-d') }}</td>
                                    <td>{{ $issue->part_name }}</td>
                                    <td>{{ number_format($issue->quantity, 3) }}</td>
                                    <td>{{ number_format($issue->total_cost, 2) }}</td>
                                    <td>
                                        @if(has_app_permission('fleet.manage'))
                                            <form method="POST" action="{{ route('fleet.garage.issues.destroy', $issue) }}" onsubmit="return confirm('إرجاع الصرف للمخزن؟')">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-light-danger">إرجاع</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted">لا يوجد صرف في هذا الشهر</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
