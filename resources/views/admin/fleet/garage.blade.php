@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => 'مخزن الجراج'])
    @include('admin.fleet.partials.nav')
    @include('admin.fleet.partials.export', ['route' => 'fleet.garage.export'])

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="alert alert-light border">قيمة المخزن الآن: <strong>{{ number_format($garageValue, 2) }}</strong> ج.م. التكلفة تنتقل لحساب العربية عند الصرف. الشراء والصرف هنا داخل الجراج، ومش بيتسجلوا في الخزنة.</div>

    @if(has_app_permission('fleet.manage'))
    <div class="row">
        <div class="col-lg-6">
            <div class="card card-custom gutter-b">
                <div class="card-header"><h3 class="card-title">شراء للمخزن</h3></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('fleet.garage.purchase') }}">
                        @csrf
                        <div class="form-group"><input name="part_name" class="form-control" placeholder="الصنف، مثال: فردة كاوتش" required></div>
                        <div class="form-group"><input type="number" step="0.001" name="quantity" class="form-control" placeholder="الكمية" required></div>
                        <div class="form-group"><input type="number" step="0.01" name="unit_cost" class="form-control" placeholder="تكلفة الوحدة" required></div>
                        <div class="form-group"><input type="date" name="purchased_at" value="{{ now()->toDateString() }}" class="form-control" required></div>
                        <div class="form-group"><input name="notes" class="form-control" placeholder="ملاحظات"></div>
                        <button class="btn btn-primary">إدخال المخزن</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card card-custom gutter-b">
                <div class="card-header"><h3 class="card-title">صرف لعربية</h3></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('fleet.garage.issue') }}">
                        @csrf
                        <div class="form-group">
                            <select name="part_name" class="form-control" required>
                                <option value="">الصنف</option>
                                @foreach($onHand as $item)
                                    <option value="{{ $item['part_name'] }}">{{ $item['part_name'] }} — متاح {{ number_format($item['remaining_qty'], 3) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <select name="car_id" class="form-control" required>
                                <option value="">العربية</option>
                                @foreach($cars as $car)
                                    <option value="{{ $car->id }}">{{ $car->fleetLabel() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group"><input type="number" step="0.001" name="quantity" class="form-control" placeholder="الكمية" required></div>
                        <div class="form-group"><input type="date" name="issued_at" value="{{ now()->toDateString() }}" class="form-control" required></div>
                        <div class="form-group"><input type="number" name="odometer" class="form-control" placeholder="العداد"></div>
                        <div class="form-group"><input name="notes" class="form-control" placeholder="ملاحظات"></div>
                        <button class="btn btn-primary">صرف ونقل التكلفة للعربية</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @endif

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">الرصيد في الجراج</h3></div>
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>الصنف</th><th>المتبقي</th><th>قيمة المتبقي</th></tr></thead>
                <tbody>
                    @forelse($onHand as $item)
                        <tr>
                            <td>{{ $item['part_name'] }}</td>
                            <td>{{ number_format($item['remaining_qty'], 3) }}</td>
                            <td>{{ number_format($item['value'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">المخزن فارغ</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">دفعات الشراء</h3></div>
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>التاريخ</th><th>الصنف</th><th>الكمية</th><th>المتبقي</th><th>تكلفة الوحدة</th><th></th></tr></thead>
                <tbody>
                    @forelse($batches as $batch)
                        <tr>
                            <td>{{ $batch->purchased_at?->format('Y-m-d') }}</td>
                            <td>{{ $batch->part_name }}</td>
                            <td>{{ number_format($batch->quantity, 3) }}</td>
                            <td>{{ number_format($batch->remaining_qty, 3) }}</td>
                            <td>{{ number_format($batch->unit_cost, 2) }}</td>
                            <td>
                                @if(has_app_permission('fleet.manage') && abs((float) $batch->remaining_qty - (float) $batch->quantity) < 0.0001)
                                    <form method="POST" action="{{ route('fleet.garage.batches.destroy', $batch) }}" onsubmit="return confirm('مسح دفعة الشراء؟')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-light-danger">مسح</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">لا توجد دفعات</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-custom gutter-b">
        <div class="card-header"><h3 class="card-title">حركة الصرف</h3></div>
        <div class="card-body table-responsive">
            <table class="table no-datatable">
                <thead><tr><th>التاريخ</th><th>الصنف</th><th>العربية</th><th>الكمية</th><th>التكلفة</th><th></th></tr></thead>
                <tbody>
                    @forelse($issues as $issue)
                        <tr>
                            <td>{{ $issue->issued_at?->format('Y-m-d') }}</td>
                            <td>{{ $issue->part_name }}</td>
                            <td>{{ $issue->car?->fleetLabel() ?? '—' }}</td>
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
                        <tr><td colspan="6" class="text-muted">لا يوجد صرف</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
