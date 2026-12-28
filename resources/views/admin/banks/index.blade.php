@extends('layouts.admin')
@section('content')
    <div class="container-fluid lft-simple-page">
        @include('layouts.includes.breadcrumb', ['page' => __('main.banks')])

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        @if (!empty($schemaReady) && auth()->user()->hasPermissionTo('banks.create'))
            <div class="card card-custom gutter-b">
                <div class="card-body">
                    <form method="POST" action="{{ route('banks.institutions.store') }}" class="row align-items-end">
                        @csrf
                        <div class="col-md-4 mb-2">
                            <label class="font-weight-bold">اسم البنك</label>
                            <input type="text" name="name" class="form-control" value="{{ old('name') }}" required placeholder="مثال: CIB">
                        </div>
                        <div class="col-md-4 mb-2">
                            <label class="font-weight-bold">Swift Code</label>
                            <input type="text" name="swift_code" class="form-control" value="{{ old('swift_code') }}" placeholder="اختياري">
                        </div>
                        <div class="col-md-4 mb-2">
                            <button type="submit" class="btn btn-primary font-weight-bolder">إضافة بنك</button>
                            <a href="{{ route('banks.create') }}" class="btn btn-light-primary font-weight-bolder">إضافة حساب</a>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if (empty($schemaReady))
            <div class="alert alert-warning">
                حسابات البنوك التفصيلية غير مفعّلة بعد. طبّق الملف
                <code>docs/sql/2026-12-26-bank-accounts.sql</code>
                ثم أعد تحميل الصفحة.
            </div>
        @endif

        @if (!empty($schemaReady))
            @foreach ($institutions as $institution)
                <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
                    <div class="card-header border-0">
                        <div>
                            <h3 class="card-label mb-1">{{ $institution->name }}</h3>
                            <div class="text-muted">Swift: {{ $institution->swift_code ?: '—' }}</div>
                        </div>
                        <div class="card-toolbar">
                            @if (auth()->user()->hasPermissionTo('banks.create'))
                                <a href="{{ route('banks.create', ['institution_id' => $institution->id]) }}" class="btn btn-sm btn-light-primary font-weight-bolder">
                                    حساب جديد
                                </a>
                            @endif
                        </div>
                    </div>
                    <div class="card-body">
                        @if (auth()->user()->hasPermissionTo('banks.update'))
                            <form method="POST" action="{{ route('banks.institutions.update', $institution) }}" class="row align-items-end mb-4">
                                @csrf
                                @method('PUT')
                                <div class="col-md-4 mb-2">
                                    <label class="font-weight-bold">اسم البنك</label>
                                    <input type="text" name="name" class="form-control" value="{{ $institution->name }}" required>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="font-weight-bold">Swift Code</label>
                                    <input type="text" name="swift_code" class="form-control" value="{{ $institution->swift_code }}">
                                </div>
                                <div class="col-md-4 mb-2">
                                    <button type="submit" class="btn btn-light-primary">حفظ بيانات البنك</button>
                                </div>
                            </form>
                        @endif

                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="thead-light">
                                    <tr>
                                        <th>صاحب الحساب</th>
                                        <th>رقم الحساب</th>
                                        <th>IBAN</th>
                                        <th>العملة</th>
                                        <th>الرصيد</th>
                                        <th>الإجراءات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($institution->accounts as $account)
                                        <tr>
                                            <td>
                                                <a href="{{ route('banktransactions.index', $account->id) }}">
                                                    {{ $account->account_holder ?: $account->name }}
                                                </a>
                                            </td>
                                            <td>{{ $account->account_number ?: '—' }}</td>
                                            <td>{{ $account->iban ?: '—' }}</td>
                                            <td>{{ $account->currencyLabel() ?: '—' }}</td>
                                            <td>{{ number_format($account->ledgerBalance(), 2) }}</td>
                                            <td>
                                                @if (auth()->user()->hasPermissionTo('banks.update'))
                                                    <a href="{{ route('banks.edit', $account->id) }}" class="btn btn-icon btn-light btn-hover-primary btn-sm">
                                                        <i class="fas fa-edit text-primary"></i>
                                                    </a>
                                                @endif
                                                @if (auth()->user()->hasPermissionTo('banks.delete'))
                                                    <button class="btn btn-icon btn-light btn-hover-danger btn-sm delete" onclick="Delete('{{ $account->id }}')">
                                                        <i class="fas fa-trash text-danger"></i>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-muted">لا توجد حسابات تحت هذا البنك.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif

        <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
            <div class="card-header border-0">
                <div class="card-title mb-0">
                    <h3 class="card-label mb-0">
                        {{ !empty($schemaReady) ? 'حسابات غير مربوطة ببنك' : 'البنوك' }}
                    </h3>
                </div>
                <div class="card-toolbar">
                    @if (auth()->user()->hasPermissionTo('banks.create'))
                        <a href="{{ route('banks.create') }}" class="btn btn-primary font-weight-bolder">
                            <i class="fas fa-plus" aria-hidden="true"></i>{{ __('admin.add') }}
                        </a>
                    @endif
                </div>
            </div>
            <div class="card-body">
                @if (!empty($schemaReady) && $banks->isNotEmpty())
                    <div class="alert alert-light mb-4">
                        لو البنك القديم هو نفس حساب من الحسابات الجديدة، اختاره من «دمج في حساب».
                        البنك القديم هيفضل بحركاته ورصيده، وياخد رقم الحساب والآيبان والعملة من الحساب الجديد، والحساب الجديد يتشال.
                    </div>
                @endif
                <table class="table table-responsive-xl no-datatable" id="table">
                    <thead class="thead-light">
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">اسم البنك</th>
                            <th scope="col">{{ __('main.balance') }}</th>
                            @if (!empty($schemaReady))
                                <th scope="col">دمج في حساب</th>
                            @endif
                            <th scope="col">الاجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($banks as $bank)
                            <tr>
                                <th scope="row">{{ $bank->id }}</th>
                                <td>
                                    <a href="{{ route('banktransactions.index', $bank->id) }}">
                                        {{ $bank->name }}
                                    </a>
                                </td>
                                <td>
                                    {{ number_format((float) $bank->amount, 2) }}
                                    @if ((float) ($bank->amount_usd ?? 0) != 0)
                                        <div class="text-muted">{{ number_format((float) $bank->amount_usd, 2) }} $</div>
                                    @endif
                                </td>
                                @if (!empty($schemaReady))
                                    <td style="min-width: 320px;">
                                        @if (auth()->user()->hasPermissionTo('banks.update') && ($mergeTargets ?? collect())->isNotEmpty())
                                            <form method="POST" action="{{ route('banks.merge', $bank) }}" class="d-flex" style="gap: 6px;"
                                                  onsubmit="return confirm('دمج الحساب الجديد في «{{ addslashes($bank->name) }}»؟ البنك القديم هيفضل بحركاته، والحساب الجديد هيتشال.');">
                                                @csrf
                                                <select name="account_id" class="form-control form-control-sm" required>
                                                    <option value="">اختر الحساب الجديد</option>
                                                    @foreach ($mergeTargets as $target)
                                                        <option value="{{ $target->id }}">{{ $target->displayName() }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-sm btn-light-primary font-weight-bolder">دمج</button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    @if (auth()->user()->hasPermissionTo('banks.update'))
                                        <a href="{{ route('banks.edit', $bank->id) }}" class="btn btn-icon btn-light btn-hover-primary btn-sm mx-3">
                                            <i class="fas fa-edit text-primary"></i>
                                        </a>
                                    @endif
                                    @if (auth()->user()->hasPermissionTo('banks.delete'))
                                        <button class="btn btn-icon btn-light btn-hover-danger btn-sm mx-3 delete" onclick="Delete('{{ $bank->id }}')">
                                            <i class="fas fa-trash text-danger"></i>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ !empty($schemaReady) ? 5 : 4 }}" class="text-muted">لا توجد حسابات في هذا القسم.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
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
                    var url = '{{ route('banks.destroy', ':id') }}';
                    url = url.replace(':id', id);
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
