@extends("layouts.admin")
@section("content")
<div class="container">
    @include("layouts.includes.breadcrumb", [ 'page' => __('main.expenses') ])
    <!--begin::Card-->
    <div class="card card-custom">
        <div class="card-header flex-wrap py-5">
            <div class="card-toolbar">
                <!--begin::Button-->

                <!--end::Button-->
            </div>
            <div class="mt-3">
                @if($allExpenses->first())
                <a href="{{ route('bookings.show', $allExpenses->first()->bookingContainer->booking_id) }}" class="btn btn-secondary float-right">
                    {{ __('main.back') }}
                </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <table class="table table-responsive-xl" id="table">
                <thead class="thead-light">
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">الصورة</th>
                        <th scope="col">المندوب / المشرف</th>
                        <th scope="col">{{ __('admin.title') }}</th>
                        <th scope="col">{{ __('admin.value') }}</th>
                        <th scope="col">{{ __('main.date') }}</th>
                        <th scope="col">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($allExpenses as $allExpense)
                    <tr>
                            <th scope="row">{{$allExpense->id}}</th>
                                @php($receiptUrls = $allExpense->allImageUrls())
                                <td>
                                    @forelse($receiptUrls as $receiptUrl)
                                        <a href="{{ $receiptUrl }}" target="_blank" rel="noopener">
                                            <img src="{{ $receiptUrl }}" alt="صورة الايصال" style="width: 100px;" />
                                        </a>
                                    @empty
                                        لا توجد صورة
                                    @endforelse
                                </td>
                            <td>{{ $allExpense->responsible_name ?: '—' }}</td>
                            <td>{{ $allExpense->title ?? "" }}</td>
                            <td>{{ $allExpense->value ?? "" }}</td>
                            <td>{{ $allExpense->created_at ?? "" }}</td>
                            <td>
                                <button class="btn btn-icon btn-light btn-hover-danger btn-sm delete"
                                    onclick="DeleteExpense('{{ $allExpense->id }}', '{{ $allExpense->version }}')">
                                    <i class="fas fa-trash text-danger"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <!--end::Card-->
</div>


@endsection
@push('js')
    <script>

        function DeleteExpense(id, version) {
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
                    var url = '{{ route("expenses.destroy", ":id") }}';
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
                        data: { version: version },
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

