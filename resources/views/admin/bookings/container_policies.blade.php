@extends("layouts.admin")
@section("content")
    <!--begin::Card-->
    <div class="card card-custom gutter-b">
        <div class="card-header">
            <div class="card-title">
                {{ __('main.delivery_policies') }}
            </div>
            <div class="mt-3">
                @if ($booking->delivery_policies->isEmpty() && ! $booking->booking?->invoice && auth()->user()->hasPermissionTo('bookings.update'))
                    <a href="{{ route('bookings.delivery_policy_create', $booking->id) }}" class="btn btn-primary float-right mx-2">
                        إضافة بوليصة
                    </a>
                @endif
                <a href="{{ route('bookings.show', $booking->booking_id) }}" class="btn btn-secondary float-right">
                    {{ __('main.back') }}
                </a>
            </div>
            <div class="mt-2 text-muted">
                رقم الحاوية:
                <strong>{{ $booking->container_no ?: 'لم يتم كتابه رقم الحاويه بعد' }}</strong>
                @if ($booking->booking)
                    — الطلب: <strong>{{ $booking->booking->booking_number }}</strong>
                @endif
            </div>
        </div>

        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            <table class="table table-responsive-xl" id="table">
                <thead class="thead-light">
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">المندوب كاتب البوليصة</th>
                        <th scope="col">{{ __('main.drivers') }}</th>
                        <th scope="col">{{ __('admin.value') }}</th>
                        <th scope="col">{{ __('admin.custody_usd') }}</th>
                        <th scope="col">{{ __('admin.car_number') }}</th>
                        <th scope="col">{{ __('main.date') }}</th>
                        <th scope="col">{{ __('admin.image') }}</th>
                        <th scope="col">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($booking_policies as $allExpense)
                    <tr>
                            <th scope="row">{{$allExpense->id}}</th>

                            <td>{{ $allExpense->creatorAgent()?->name ?? '—' }}</td>
                            <td>{{ $allExpense->driver->name ?? "" }}</td>
                            <td>{{ $allExpense->money_transfer->value ?? "" }}</td>
                            <td>
                                @if($allExpense->custody_usd !== null)
                                    {{ number_format((float) $allExpense->custody_usd, 2) }} USD
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $allExpense->car->car_number ?? "" }}</td>
                            <td>{{ $allExpense->created_at ?? "" }}</td>
                            <td>
                                @forelse ($allExpense->images as $policyImage)
                                    @php
                                        $policyImageUrl = $policyImage->image;
                                        $policyIsImage = in_array(strtolower(pathinfo($policyImageUrl, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                                    @endphp
                                    <a href="{{ $policyImageUrl }}" target="_blank" rel="noopener" class="d-inline-block mb-1">
                                        @if ($policyIsImage)
                                            <img src="{{ $policyImageUrl }}" alt="" style="width: 56px; height: 56px; object-fit: cover; border-radius: 4px;">
                                        @else
                                            <i class="fas fa-file-alt fa-2x text-muted"></i>
                                        @endif
                                    </a>
                                @empty
                                    —
                                @endforelse
                            </td>
                            <td>
                                <a href="{{ route('bookings.delivery_policy_land_bol', $allExpense->id) }}"
                                   target="_blank"
                                   class="btn btn-icon btn-light btn-hover-primary btn-sm"
                                   title="{{ __('main.land_bill_of_lading') }}">
                                    <i class="fas fa-print text-primary"></i>
                                </a>
                                @if($allExpense->is_settled != 1)
                                    @if(auth()->user()->hasPermissionTo('bookings.update'))
                                        <a href="{{ route('bookings.delivery_policy_edit', $allExpense->id) }}"
                                           class="btn btn-icon btn-light btn-hover-warning btn-sm"
                                           title="{{ __('admin.edit') }}">
                                            <i class="fas fa-edit text-warning"></i>
                                        </a>
                                    @endif
                                    <button class="btn btn-icon btn-light btn-hover-danger btn-sm delete"
                                        onclick="deleteDeliveryPolicy('{{ $allExpense->id }}')">
                                        <i class="fas fa-trash text-danger"></i>
                                    </button>
                                @else
                                    <span class="badge badge-success">{{ __('admin.settle') }}</span>
                                @endif
                            </td>

                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('js')
    <script>
        function deleteDeliveryPolicy(id) {
            Swal.fire({
                title: "{{ __('alerts.are_you_sure') }}",
                text: "{{ __('alerts.not_revert_information') }}",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: "{{ __('alerts.confirm') }}",
                cancelButtonText: "{{ __('alerts.cancel') }}",
            }).then((result) => {
                if (result.isConfirmed) {
                    var url = '{{ route("bookings.delete_delivery_policy", ":id") }}';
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
                        type: 'DELETE',
                        method: 'DELETE',
                        success: function(response, textStatus, xhr) {
                            Swal.fire({
                                title: "{{ __('alerts.done') }}",
                                icon: 'success',
                                showConfirmButton: false,
                                timer: 3000,
                                timerProgressBar: true,
                            });
                            location.reload();
                        },
                        error: function(xhr) {
                            Swal.fire({
                                title: "{{ __('alerts.error') }}",
                                text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                                icon: 'error',
                            });
                        }
                    });
                }
            });
        }
    </script>
@endpush
