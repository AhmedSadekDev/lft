@extends('layouts.admin')

@section('content')
    <div class="container-fluid lft-simple-page">
        @include('layouts.includes.breadcrumb', ['page' => __('main.all_car_shipments')])

        <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
            <div class="card-header flex-wrap align-items-center py-5">
                <div class="card-title">
                    <h3 class="card-label font-weight-bolder mb-0">
                        <i class="fas fa-truck text-primary mr-2"></i>
                        {{ __('main.all_car_shipments') }}
                    </h3>
                </div>
                <div class="card-toolbar">
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#filterModal">
                        {{ __('admin.filter') }}
                    </button>
                    <button type="button" class="btn btn-secondary" data-toggle="modal" data-target="#filterModalExport">
                        {{ __('admin.export_shipments') }}
                    </button>
                </div>
            </div>

            {{-- Filter modal --}}
            <div class="modal fade" id="filterModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('admin.filter') }}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">X</button>
                        </div>
                        <form action="{{ route('shipments.all') }}" method="get">
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>{{ __('admin.from') }}</label>
                                            <input class="form-control" type="date" name="date_from"
                                                   value="{{ request('date_from') }}">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>{{ __('admin.to') }}</label>
                                            <input class="form-control" type="date" name="date_to"
                                                   value="{{ request('date_to') }}">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>بحث (سيارة / سائق / حاوية)</label>
                                            <input class="form-control" type="text" name="search"
                                                   value="{{ request('search') }}"
                                                   placeholder="رقم سيارة أو سائق أو مندوب أو حاوية">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <a href="{{ route('shipments.all') }}" class="btn btn-light">إلغاء</a>
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">إغلاق</button>
                                <button type="submit" class="btn btn-primary">{{ __('admin.filter') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Export modal --}}
            <div class="modal fade" id="filterModalExport" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('admin.export_shipments') }}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">X</button>
                        </div>
                        <form action="{{ route('shipments.export') }}" method="get">
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>{{ __('admin.from') }}</label>
                                            <input class="form-control" type="date" name="from">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>{{ __('admin.to') }}</label>
                                            <input class="form-control" type="date" name="to">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">إغلاق</button>
                                <button type="submit" class="btn btn-primary">{{ __('admin.export') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Edit cost modal --}}
            <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('admin.edit') }}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">X</button>
                        </div>
                        <form id="editForm" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-body">
                                <div class="form-group">
                                    <label for="cost">{{ __('admin.cost') }}</label>
                                    <input id="cost" class="form-control" type="number" name="cost" step="0.01">
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('admin.close') }}</button>
                                <button type="submit" class="btn btn-primary">{{ __('admin.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card-body">
                @if(request()->filled('date_from') || request()->filled('date_to') || request()->filled('search'))
                    <div class="alert alert-light border mb-4">
                        نتائج مفلترة
                        @if(request('date_from')) — من {{ request('date_from') }} @endif
                        @if(request('date_to')) — إلى {{ request('date_to') }} @endif
                        @if(request('search')) — بحث: {{ request('search') }} @endif
                        <a href="{{ route('shipments.all') }}" class="float-left">إظهار الكل</a>
                    </div>
                @endif

                <table class="table table-responsive-xl" id="table">
                    <thead class="thead-light">
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">{{ __('admin.car_number') }}</th>
                            <th scope="col">اسم السائق</th>
                            <th scope="col">المندوب كاتب البوليصة</th>
                            <th scope="col">{{ __('admin.container_no') }}</th>
                            <th scope="col">تاريخ النقلة</th>
                            <th scope="col">{{ __('admin.costing') }}</th>
                            <th scope="col">{{ __('admin.financial_custody') }}</th>
                            <th scope="col">{{ __('main.extra_expense') }}</th>
                            <th scope="col">{{ __('the_rest') }}</th>
                            <th scope="col">{{ __('admin.departure') }}</th>
                            <th scope="col">{{ __('admin.loading') }}</th>
                            <th scope="col">{{ __('admin.aging') }}</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shipments as $shipment)
                            @php
                                $firstContainer = $shipment->booking_containers->first();
                                $containerNumbers = $shipment->booking_containers
                                    ? implode(', ', $shipment->booking_containers->pluck('container_no')->filter()->all())
                                    : '';
                                $cost = $shipment->cost ?? 0;
                                $financialCustody = $shipment->money_transfer->value ?? 0;
                                $extraExpenses = $shipment->extraExpenses->sum('value') ?? 0;
                                $payments = $shipment->payingCars->sum('value') ?? 0;
                                $remain = $cost
                                    ? $cost - $financialCustody + $extraExpenses - $payments
                                    : $extraExpenses + $payments - $financialCustody;
                                $bookingId = $firstContainer?->booking_id;
                            @endphp
                            <tr>
                                <th scope="row">{{ $shipment->id }}</th>
                                <td>
                                    @if($shipment->car_id)
                                        <a href="{{ route('shipments.index', $shipment->car_id) }}" class="font-weight-bold">
                                            {{ $shipment->car->car_number ?? '—' }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $shipment->driver->name ?? '—' }}</td>
                                <td>{{ $shipment->creatorAgent()?->name ?? '—' }}</td>
                                <td>
                                    @if($bookingId)
                                        <a href="{{ route('bookings.show', $bookingId) }}">{{ $containerNumbers }}</a>
                                    @else
                                        {{ $containerNumbers }}
                                    @endif
                                </td>
                                <td>{{ $shipment->date ?? $shipment->created_at }}</td>
                                <td>{{ $cost }}</td>
                                <td>
                                    @if($firstContainer?->id)
                                        <a target="_blank"
                                           href="{{ route('bookings.booking_container_policies', $firstContainer->id) }}">
                                            {{ $financialCustody }}
                                        </a>
                                    @else
                                        {{ $financialCustody }}
                                    @endif
                                </td>
                                <td>
                                    @if($firstContainer?->id)
                                        <a target="_blank"
                                           href="{{ route('booking_contrainer_extra_costs', $firstContainer->id) }}">
                                            {{ $extraExpenses }}
                                        </a>
                                    @else
                                        {{ $extraExpenses }}
                                    @endif
                                </td>
                                <td>{{ $remain }}</td>
                                <td>{{ $firstContainer?->departure?->title ?? '' }}</td>
                                <td>{{ $firstContainer?->loading?->title ?? '' }}</td>
                                <td>{{ $firstContainer?->aging?->title ?? '' }}</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <button type="button"
                                                data-toggle="modal"
                                                data-target="#editModal"
                                                data-url="{{ route('shipments.update', $shipment->id) }}"
                                                data-cost="{{ $shipment->cost }}"
                                                class="btn btn-icon btn-light btn-hover-secondary btn-sm mx-1 edit-btn">
                                            {{ __('admin.edit') }}
                                        </button>
                                        @if (auth()->user()->hasPermissionTo('shipments.delete'))
                                            <button type="button"
                                                    class="btn btn-icon btn-light btn-hover-danger btn-sm mx-1"
                                                    onclick="Delete('{{ $shipment->id }}')">
                                                <i class="fas fa-trash text-danger"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('js')
    <script>
        $(document).on('click', '.edit-btn', function() {
            $('#cost').val($(this).data('cost'));
            $('#editForm').attr('action', $(this).data('url'));
        });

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
                    var url = '{{ route('shipments.destroy', ':id') }}'.replace(':id', id);
                    $.ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    $.ajax({
                        url: url,
                        type: 'delete',
                        success: function(response, textStatus, xhr) {
                            if (xhr.status == 200) {
                                Swal.fire({
                                    title: "{{ __('alerts.done') }}",
                                    icon: 'success',
                                    showConfirmButton: false,
                                    timer: 3000,
                                    timerProgressBar: true,
                                });
                                location.reload();
                            }
                        }
                    });
                }
            });
        }
    </script>
@endpush
