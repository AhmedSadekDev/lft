@if($method == 'POST')
    {!! Form::open(['url' => $action, 'method' => $method, 'enctype'=>'multipart/form-data', 'files' => true,
        'class' => 'lft-simple-form',
    ]) !!}
@elseif ($method == 'PUT')
    {!! Form::model($driver, ['url' => [$action], 'method'=>$method , 'enctype'=>'multipart/form-data', 'files' => true]) !!}
@endif
        <div class="card-body">
            <div class="row">
                <!-- For loop this div -->
                <div class="col-md-6 col-sm-12">
                    <div class="form-group">
                        {!! Form::label("input_name", __('admin.name')) !!}
                        {!! Form::text('name' , old('name'), ["class" => "form-control", "id" => "input_name", "placeholder"=> __('admin.name')]) !!}
                        @error('name')
                            <small class="aleart text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                </div>
                <!-- For loop this div -->




                <!-- For loop this div -->
                <div class="col-md-6 col-sm-12">
                    <div class="form-group">
                        {!! Form::label("input_phone", __('admin.phone')) !!}
                        {!! Form::number( 'phone' , old('phone'), ["class" => "form-control", "id" => "input_phone", "placeholder"=> __('admin.phone')]) !!}
                        @error('phone')
                            <small class="aleart text-danger">{{ $message }}</small>
                        @enderror

                        @if(\App\Models\Driver::extraPhonesReady())
                            @php
                                $extraPhones = old('extra_phones_present')
                                    ? (array) old('extra_phones', [])
                                    : (isset($driver) ? $driver->extraPhones() : []);
                            @endphp
                            <input type="hidden" name="extra_phones_present" value="1">
                            <div id="driver-extra-phones">
                                @foreach(array_values($extraPhones) as $i => $extraPhone)
                                    <div class="driver-extra-phone mt-2">
                                        <div class="d-flex align-items-center">
                                            <input type="text" inputmode="numeric" name="extra_phones[]" class="form-control"
                                                   value="{{ is_scalar($extraPhone) ? $extraPhone : '' }}" placeholder="رقم هاتف إضافي">
                                            <button type="button" class="btn btn-light-danger btn-sm mx-2 driver-extra-phone-remove" title="حذف الرقم">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                        @error('extra_phones.'.$i)
                                            <small class="aleart text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>
                                @endforeach
                            </div>
                            @error('extra_phones')
                                <small class="aleart text-danger d-block">{{ $message }}</small>
                            @enderror
                            <button type="button" id="driver-extra-phone-add" class="btn btn-light-primary btn-sm mt-2">
                                <i class="fas fa-plus"></i> إضافة رقم آخر
                            </button>
                        @endif
                    </div>
                </div>
                <!-- For loop this div -->

                <div class="col-md-6 col-sm-12">
                    <div class="form-group">
                        {!! Form::label("input_national_id", __('admin.national_id')) !!}
                        <small class="text-muted d-block mb-1">{{ __('admin.optional') }}</small>
                        {!! Form::text('national_id', old('national_id'), ["class" => "form-control", "id" => "input_national_id", "placeholder"=> __('admin.national_id')]) !!}
                        @error('national_id')
                            <small class="aleart text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                </div>

                <div class="col-md-6 col-sm-12">
                    <div class="form-group">
                        {!! Form::label("input_passport_number", __('admin.passport_number')) !!}
                        <small class="text-muted d-block mb-1">{{ __('admin.optional') }}</small>
                        {!! Form::text('passport_number', old('passport_number'), ["class" => "form-control", "id" => "input_passport_number", "placeholder"=> __('admin.passport_number')]) !!}
                        @error('passport_number')
                            <small class="aleart text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                </div>

                @if(\App\Support\FleetSchema::driversReady())
                    @php $fleetDriver = $driver ?? null; @endphp
                    <div class="col-md-6 col-sm-12">
                        <div class="form-group">
                            {!! Form::label('ownership', 'نوع السواق') !!}
                            {!! Form::select('ownership', ['external' => 'سواق غريب', 'company' => 'سواق شركة'], old('ownership', $fleetDriver->ownership ?? 'external'), ['class' => 'form-control']) !!}
                            <small class="text-muted">سواق الشركة بس اللي بيظهر في حسابات السواقين ونقلات عربيات المكتب.</small>
                            @error('ownership')
                                <small class="aleart text-danger d-block">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>
                @endif

            </div>
        </div>

        <div class="card-footer lft-simple-form-footer">
            @if($method == 'POST')
                    {!! Form::submit(__('admin.save'), ["class"=>"btn btn-primary"]) !!}
                @elseif ($method == 'PUT')
                    {!! Form::submit(__('admin.update'), ["class"=>"btn btn-primary"]) !!}
                @endif
        </div>

</form>
{!! Form::close() !!}
<!-- /.card-body -->
    <script>
        (function () {
            var list = document.getElementById('driver-extra-phones');
            var add = document.getElementById('driver-extra-phone-add');
            if (!list || !add) return;

            add.addEventListener('click', function () {
                var row = document.createElement('div');
                row.className = 'driver-extra-phone mt-2';
                row.innerHTML = '<div class="d-flex align-items-center">'
                    + '<input type="text" inputmode="numeric" name="extra_phones[]" class="form-control" placeholder="رقم هاتف إضافي">'
                    + '<button type="button" class="btn btn-light-danger btn-sm mx-2 driver-extra-phone-remove" title="حذف الرقم"><i class="fas fa-times"></i></button>'
                    + '</div>';
                list.appendChild(row);
                row.querySelector('input').focus();
            });

            list.addEventListener('click', function (event) {
                var remove = event.target.closest('.driver-extra-phone-remove');
                if (remove) remove.closest('.driver-extra-phone').remove();
            });
        })();
    </script>

