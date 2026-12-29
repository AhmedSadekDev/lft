@extends("layouts.admin")
@section("content")
<div class="container-fluid lft-simple-page">
    @include("layouts.includes.breadcrumb", [ 'page' => __('main.drivers') ])

    <!--begin::Card-->
    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide shadow-sm">
        <div class="card-header border-0 py-4">
            <div class="card-title">
                <h3 class="card-label font-weight-bolder text-dark">
                    <i class="fas fa-user-tie text-primary mr-2"></i>
                    {{ __('main.drivers') }}
                </h3>
            </div>
            <div class="card-toolbar">
                <div class="d-flex gap-2 flex-wrap">
                    @if(auth()->user()->hasPermissionTo('drivers.create'))
                        <a href="{{route('drivers.create')}}" class="btn btn-primary font-weight-bold shadow-sm">
                            <i class="fas fa-plus mr-1"></i>{{ __('admin.add') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <!-- شريط البحث -->
        <div class="card-body border-top">
            <form action="{{ route('drivers.index') }}" method="get" class="mb-4">
                <div class="row align-items-end">
                    <div class="col-md-4">
                        <label class="font-weight-bold text-dark mb-2">البحث</label>
                        <div class="input-group input-group-solid">
                            <div class="input-group-prepend">
                                <span class="input-group-text bg-light">
                                    <i class="fas fa-search text-muted"></i>
                                </span>
                            </div>
                            <input type="text" name="search" class="form-control form-control-solid"
                                    placeholder="ابحث عن الاسم أو الهاتف أو الرقم القومي أو الجواز..."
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
                            <a href="{{ route('drivers.index') }}" class="btn btn-secondary font-weight-bold w-100">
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
                    عرض {{ $drivers->firstItem() ?? 0 }} - {{ $drivers->lastItem() ?? 0 }} من أصل {{ $drivers->total() }} سائق
                </div>
            </div>

            <!-- الجدول -->
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-head-custom table-vertical-center no-datatable">
                    <thead class="thead-light">
                        <tr class="text-center">
                            <th scope="col" style="width: 80px;">#</th>
                            <th scope="col">{{ __('admin.name') }}</th>
                            <th scope="col">{{ __('admin.phone') }}</th>
                            @if($driversReady = \App\Support\FleetSchema::driversReady())
                                <th scope="col">النوع</th>
                            @endif
                            <th scope="col">{{ __('admin.national_id') }}</th>
                            <th scope="col">{{ __('admin.passport_number') }}</th>
                            <th scope="col">{{ __('admin.created_at') }}</th>
                            <th scope="col" style="width: 120px;">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($drivers as $driver)
                            <tr>
                                <td class="text-center align-middle">
                                    <span class="badge badge-secondary badge-pill">{{ $driver->id }}</span>
                                </td>
                                <td class="align-middle">
                                    <span class="font-weight-bold">
                                        <i class="fas fa-user mr-1 text-muted"></i>{{ $driver->name }}
                                    </span>
                                </td>
                                <td class="align-middle">
                                    <span class="text-muted">
                                        <i class="fas fa-phone mr-1"></i>{{ $driver->phone }}
                                    </span>
                                    @foreach($driver->extraPhones() as $extraPhone)
                                        <span class="text-muted d-block">
                                            <i class="fas fa-phone mr-1"></i>{{ $extraPhone }}
                                        </span>
                                    @endforeach
                                </td>
                                @if($driversReady)
                                    <td class="align-middle text-center">
                                        @if($driver->isCompanyOwned())
                                            <span class="badge badge-primary">سواق شركة</span>
                                        @else
                                            <span class="badge badge-light">سواق غريب</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="align-middle text-center">
                                    <span class="text-muted">{{ $driver->national_id ?: '—' }}</span>
                                </td>
                                <td class="align-middle text-center">
                                    <span class="text-muted">{{ $driver->passport_number ?: '—' }}</span>
                                </td>
                                <td class="text-center align-middle">
                                    <small class="text-muted">
                                        {{ $driver->created_at ? \Carbon\Carbon::parse($driver->created_at)->format('Y-m-d') : '-' }}
                                    </small>
                                </td>
                                <td class="text-center align-middle">
                                    <div class="d-flex justify-content-center gap-2">
                                        @if(auth()->user()->hasPermissionTo('drivers.update'))
                                            <a href="{{route('drivers.edit',$driver->id)}}"
                                               class="btn btn-icon btn-light btn-hover-primary btn-sm"
                                               title="تعديل">
                                                <i class="fas fa-edit text-primary"></i>
                                            </a>
                                        @endif
                                        @if(auth()->user()->hasPermissionTo('drivers.delete'))
                                            <button class="btn btn-icon btn-light btn-hover-danger btn-sm delete"
                                                    onclick="Delete('{{ $driver->id }}')"
                                                    title="حذف">
                                                <i class="fas fa-trash text-danger"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $driversReady ? 8 : 7 }}" class="text-center py-5">
                                    <div class="text-muted">
                                        <i class="fas fa-user-tie fa-3x mb-3"></i>
                                        <p class="font-weight-bold">لا توجد سائقين</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if($drivers->hasPages())
                <div class="d-flex justify-content-between align-items-center mt-4">
                    <div class="text-muted">
                        صفحة {{ $drivers->currentPage() }} من {{ $drivers->lastPage() }}
                    </div>
                    <div>
                        {{ $drivers->appends(request()->query())->links('pagination::bootstrap-4') }}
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
                    var url = '{{ route("drivers.destroy", ":id") }}';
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
                            if(xhr.status == 200){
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

