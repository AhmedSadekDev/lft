@if ($method == 'POST')
    {!! Form::open([
        'url' => $action,
        'method' => $method,
        'class' => 'lft-simple-form',
    ]) !!}
@elseif ($method == 'PUT')
    {!! Form::model($bank, [
        'url' => [$action],
        'method' => $method,
        'class' => 'lft-simple-form',
    ]) !!}
@endif

<div class="card-body">
    @if (!empty($schemaReady))
        <div class="row">
            <div class="col-lg-6">
                <div class="form-group">
                    <label for="institution_id">البنك</label>
                    <select id="institution_id" name="institution_id" class="form-control" required>
                        <option value="">اختر البنك</option>
                        @foreach ($institutions as $institution)
                            <option value="{{ $institution->id }}" @selected((string) old('institution_id', isset($bank) ? $bank->institution_id : ($selectedInstitutionId ?? '')) === (string) $institution->id)>
                                {{ $institution->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('institution_id')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="col-lg-6">
                <div class="form-group">
                    <label for="account_holder">صاحب الحساب</label>
                    <input id="account_holder" name="account_holder" class="form-control" type="text" required
                           value="{{ old('account_holder', isset($bank) ? $bank->account_holder : '') }}"
                           placeholder="ليدر فور ترانس أو ليدر للنقل">
                    @error('account_holder')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="col-lg-6">
                <div class="form-group">
                    <label for="account_number">رقم الحساب</label>
                    <input id="account_number" name="account_number" class="form-control" type="text" required
                           value="{{ old('account_number', isset($bank) ? $bank->account_number : '') }}">
                    @error('account_number')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="col-lg-6">
                <div class="form-group">
                    <label for="iban">IBAN</label>
                    <input id="iban" name="iban" class="form-control" type="text"
                           value="{{ old('iban', isset($bank) ? $bank->iban : '') }}">
                    @error('iban')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="col-lg-6">
                <div class="form-group">
                    <label for="currency">العملة</label>
                    <select id="currency" name="currency" class="form-control" required>
                        <option value="EGP" @selected(old('currency', isset($bank) ? $bank->currency : 'EGP') === 'EGP')>جنيه مصري</option>
                        <option value="USD" @selected(old('currency', isset($bank) ? $bank->currency : '') === 'USD')>دولار</option>
                    </select>
                    @error('currency')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="col-lg-6">
                <div class="form-group mb-0">
                    <label for="amount">{{ __('main.balance') }}</label>
                    <input id="amount" name="amount" class="form-control" type="number" step="0.01" min="0" required
                           value="{{ old('amount', isset($bank) ? (($bank->currency ?? '') === 'USD' ? ($bank->amount_usd ?? 0) : $bank->amount) : 0) }}">
                    @error('amount')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    @else
        <div class="row">
            <div class="col-lg-6 col-md-8">
                <div class="form-group">
                    <label for="name">{{ __('admin.name') }}</label>
                    <input id="name" value="{{ isset($bank) ? old('name', $bank->name) : old('name') }}" class="form-control" type="text" name="name" required>
                    @error('name')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="col-lg-6 col-md-8">
                <div class="form-group mb-0">
                    <label for="amount">{{ __('main.balance') }}</label>
                    <input id="amount" value="{{ isset($bank) ? old('amount', $bank->amount) : old('amount') }}" class="form-control" type="number" name="amount" step="0.01" min="0" required>
                    @error('amount')
                        <div class="text-danger mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    @endif
</div>

<div class="card-footer lft-simple-form-footer">
    <button type="submit" class="btn btn-primary">
        <i class="fas fa-save ml-1"></i>
        {{ $method == 'POST' ? __('admin.save') : __('admin.update') }}
    </button>
    <a href="{{ route('banks.index') }}" class="btn btn-secondary">
        <i class="fas fa-times ml-1"></i>
        {{ __('main.back') }}
    </a>
</div>

{!! Form::close() !!}
