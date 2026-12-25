@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    @include('layouts.includes.breadcrumb', ['page' => __('main.cars')])

    <!--begin::Card-->
    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide shadow-sm">
        <div class="card-header border-0 py-4">
            <div class="card-title">
                <h3 class="card-label font-weight-bolder">
                    <i class="fas fa-car text-primary mr-2"></i>
                    {{ __('main.cars') }}
                </h3>
            </div>
            <div class="card-toolbar">
                <div class="d-flex gap-2 flex-wrap">
                    @if (auth()->user()->hasPermissionTo('accounts.index'))
                        <a href="{{ route('accounts.cars.financial-position') }}" class="btn btn-info font-weight-bold shadow-sm">
                            <i class="fas fa-chart-line mr-1"></i> الموقف المالي
                        </a>
                    @endif
                    @if (auth()->user()->hasPermissionTo('cars.create'))
                        <a href="{{ route('cars.create') }}" class="btn btn-primary font-weight-bold shadow-sm">
                            <i class="fas fa-plus mr-1"></i>{{ __('admin.add') }}
                        </a>
                    @endif
                    <a href="{{ route('cars.export') }}" class="btn btn-success font-weight-bold shadow-sm">
                        <i class="fas fa-file-excel mr-1"></i> تصدير Excel
                    </a>
                </div>
            </div>
        </div>

        <!-- شريط البحث -->
        <div class="card-body border-top">
            <form action="{{ route('cars.index') }}" method="get" class="mb-4">
                <input type="hidden" name="sort" value="{{ $sort ?? request('sort', 'id') }}">
                <input type="hidden" name="dir" value="{{ $dir ?? request('dir', 'desc') }}">
                <div class="row align-items-end">
                    <div class="col-md-4">
                        <label class="font-weight-bold mb-2">البحث</label>
                        <div class="input-group input-group-solid">
                            <div class="input-group-prepend">
                                <span class="input-group-text bg-light">
                                    <i class="fas fa-search text-muted"></i>
                                </span>
                            </div>
                            <input type="text" name="search" class="form-control form-control-solid"
                                   placeholder="ابحث عن رقم السيارة..."
                                   value="{{ request('search') }}">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary font-weight-bold w-100">
                            <i class="fas fa-search mr-1"></i> بحث
                        </button>
                    </div>
                    @if(request('search'))
                        <div class="col-md-2">
                            <a href="{{ route('cars.index') }}" class="btn btn-secondary font-weight-bold w-100">
                                <i class="fas fa-times mr-1"></i> إلغاء البحث
                            </a>
                        </div>
                    @endif
                </div>
            </form>

            <!-- معلومات النتائج -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="text-muted">
                    <i class="fas fa-info-circle mr-1"></i>
                    عرض {{ $cars->firstItem() ?? 0 }} - {{ $cars->lastItem() ?? 0 }} من أصل {{ $cars->total() }} سيارة
                </div>
            </div>

            <!-- الجدول -->
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-head-custom table-vertical-center no-datatable">
                    <thead class="thead-light">
                        @php
                            $currentSort = $sort ?? request('sort', 'id');
                            $currentDir = $dir ?? request('dir', 'desc');
                            $lastTripNextDir = ($currentSort === 'last_trip' && $currentDir === 'desc') ? 'asc' : 'desc';
                            $lastTripSortUrl = route('cars.index', array_filter([
                                'search' => request('search'),
                                'sort' => 'last_trip',
                                'dir' => $lastTripNextDir,
                            ]));
                        @endphp
                        <tr class="text-center">
                            <th scope="col" style="width: 80px;">#</th>
                            <th scope="col">{{ __('admin.car_number') }}</th>
                            @if(\App\Support\FleetSchema::carsReady())
                                <th scope="col">النوع</th>
                            @endif
                            <th scope="col">
                                <a href="{{ $lastTripSortUrl }}" class="text-dark text-hover-primary font-weight-bold">
                                    تاريخ آخر نقلة
                                    @if($currentSort === 'last_trip')
                                        <i class="fas fa-sort-{{ $currentDir === 'asc' ? 'up' : 'down' }} ml-1"></i>
                                    @else
                                        <i class="fas fa-sort text-muted ml-1"></i>
                                    @endif
                                </a>
                            </th>
                            <th scope="col" class="text-info">الإجمالي</th>
                            <th scope="col" class="text-success">المسدد</th>
                            <th scope="col" class="text-primary">المتبقي</th>
                            <th scope="col" style="width: 120px;">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($cars as $car)
                            <tr>
                                <td class="text-center align-middle">
                                    <span class="badge badge-secondary badge-pill">{{ $car->id }}</span>
                                </td>
                                <td class="align-middle">
                                    @if (auth()->user()->hasPermissionTo('cars.update'))
                                        <a href="{{ route('shipments.index', $car->id) }}" class="font-weight-bold text-primary">
                                            <i class="fas fa-car mr-1"></i>{{ $car->car_number }}
                                        </a>
                                    @else
                                        <span class="font-weight-bold">
                                            <i class="fas fa-car mr-1"></i>{{ $car->car_number }}
                                        </span>
                                    @endif
                                </td>
                                @if(\App\Support\FleetSchema::carsReady())
                                    <td class="text-center align-middle">
                                        @if($car->isCompanyOwned())
                                            <span class="badge badge-success">سيارة شركة</span>
                                            @if($car->fleet_name)
                                                <div class="text-muted small">{{ $car->fleet_name }}</div>
                                            @endif
                                        @else
                                            <span class="badge badge-secondary">سيارة غريبة</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="text-center align-middle">
                                    @php
                                        $lastPolicy = $car->deliveryPolicies
                                            ->sortByDesc(fn ($p) => $p->date ?? $p->getRawOriginal('created_at') ?? '')
                                            ->first();
                                    @endphp
                                    <small class="text-muted">
                                        {{ $lastPolicy?->date ?? ($lastPolicy?->created_at ?? 'لا توجد نقلة') }}
                                    </small>
                                </td>
                                @php
                                    $totalCost = $car->deliveryPolicies->sum(fn ($p) => (float) ($p->cost ?? 0));
                                    $totalPaid = $car->payingcars->sum('value');
                                    $remaining = 0;
                                    foreach ($car->deliveryPolicies as $policy) {
                                        $cost = (float) ($policy->cost ?? 0);
                                        $custodyGiven = (float) ($policy->money_transfer?->value ?? 0);
                                        $custodySettled = (float) ($policy->settled_money_transfer?->value ?? 0);
                                        $netCustody = $custodyGiven - $custodySettled;
                                        $extra = (float) ($policy->extraExpenses->sum('value') ?? 0);
                                        $paid = (float) ($policy->payingCars->sum('value') ?? 0);
                                        $remaining += $cost ? ($cost - $netCustody + $extra - $paid) : ($extra + $paid - $netCustody);
                                    }
                                @endphp
                                <td class="text-center align-middle">
                                    <strong class="text-info">{{ number_format($totalCost, 2) }} ج.م</strong>
                                </td>
                                <td class="text-center align-middle">
                                    <strong class="text-success">{{ number_format($totalPaid, 2) }} ج.م</strong>
                                </td>
                                <td class="text-center align-middle">
                                    <strong class="font-weight-bold {{ $remaining >= 0 ? 'text-danger' : 'text-success' }}">
                                        {{ number_format($remaining, 2) }} ج.م
                                    </strong>
                                </td>
                                <td class="text-center align-middle">
                                    <div class="d-flex justify-content-center gap-2">
                                        @if (\App\Support\FleetSchema::ready() && $car->isCompanyOwned() && has_app_permission('fleet.index'))
                                            <a href="{{ route('fleet.car', $car->id) }}"
                                                class="btn btn-icon btn-light btn-hover-success btn-sm"
                                                title="أصول العربية">
                                                <i class="fas fa-tools text-success"></i>
                                            </a>
                                        @endif
                                        @if (auth()->user()->hasPermissionTo('accounts.index'))
                                            <a href="{{ route('accounts.car.statement', $car->id) }}"
                                                class="btn btn-icon btn-light btn-hover-info btn-sm"
                                                title="كشف حساب">
                                                <i class="fas fa-file-invoice text-info"></i>
                                            </a>
                                        @endif
                                        @if (auth()->user()->hasPermissionTo('cars.update'))
                                            <a href="{{ route('cars.edit', $car->id) }}"
                                                class="btn btn-icon btn-light btn-hover-primary btn-sm"
                                                title="تعديل">
                                                <i class="fas fa-edit text-primary"></i>
                                            </a>
                                        @endif
                                        @if (auth()->user()->hasPermissionTo('cars.delete'))
                                            <button class="btn btn-icon btn-light btn-hover-danger btn-sm delete"
                                                onclick="Delete('{{ $car->id }}')"
                                                title="حذف">
                                                <i class="fas fa-trash text-danger"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ \App\Support\FleetSchema::carsReady() ? 8 : 7 }}" class="text-center py-5">
                                    <div class="text-muted">
                                        <i class="fas fa-car fa-3x mb-3"></i>
                                        <p class="font-weight-bold">لا توجد سيارات</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if($cars->hasPages())
                <div class="d-flex justify-content-between align-items-center mt-4">
                    <div class="text-muted">
                        صفحة {{ $cars->currentPage() }} من {{ $cars->lastPage() }}
                    </div>
                    <div>
                        {{ $cars->appends(request()->query())->links('pagination::bootstrap-4') }}
                    </div>
                </div>
            @endif
        </div>
    </div>
    <!--end::Card-->
</div>

<style>
    .table-head-custom th {
        background-color: var(--surface-secondary) !important;
        color: var(--text-secondary) !important;
        font-weight: 700;
        border-bottom: 1px solid var(--border) !important;
    }
    .table-hover tbody tr:hover td {
        background-color: var(--surface-secondary) !important;
        transition: background-color 0.2s ease;
    }
    .btn-icon {
        width: 35px;
        height: 35px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: var(--radius-sm);
        transition: all 0.2s ease;
    }
    .btn-icon:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-sm);
    }
</style>
@endsection
@push('js')
    <script>
        function Delete(id) {
            Swal.fire({
                title: "{{ __('alerts.are_you_sure') }}",
                text: "{{ __('alerts.not_revert_information') }}",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: "{{ __('alerts.confirm') }}",
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-primary mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then((result) => {
                if (result.isConfirmed) {
                    var url = '{{ route('cars.destroy', ':id') }}';
                    url = url.replace(':id', id);
                    var token = '{{ csrf_token() }}';
                    $.ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    $.ajax({
                        url: url,
                        type: 'delete',
                        success: function(response, textStatus, xhr) {
                            console.log(response, xhr.status);
                            if (xhr.status == 200) {
                                Swal.fire({
                                    title: "{{ __('alerts.done') }}",
                                    icon: 'success',
                                    showConfirmButton: false,
                                    timer: 3000,
                                    timerProgressBar: true,
                                });
                                location.reload();
                                //getNotify();
                            }
                        }
                    });
                }
            });
        }
    </script>
@endpush
