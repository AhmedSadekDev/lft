@if($method == 'POST')
    {!! Form::open(['url' => $action, 'method' => $method, 'enctype'=>'multipart/form-data', 'files' => true,
        'class' => 'lft-simple-form',
    ]) !!}
@elseif ($method == 'PUT')
    {!! Form::model($car, ['url' => [$action], 'method'=>$method , 'enctype'=>'multipart/form-data', 'files' => true]) !!}
@endif
        <div class="card-body">
            <div class="row">
                <!-- For loop this div -->
                <div class="col-md-6 col-sm-12">
                    <div class="form-group">
                        {!! Form::label("input_name", __('admin.car_number')) !!}
                        {!! Form::text('car_number' , old('car_number'), ["class" => "form-control", "id" => "input_name", "placeholder"=> __('admin.car_number')]) !!}
                        @error('car_number')
                            <small class="aleart text-danger">{{ $message }}</small>
                        @enderror
                    </div>
                </div>
                @if(\App\Support\FleetSchema::carsReady())
                    @php $fleetCar = $car ?? null; @endphp
                    <div class="col-md-6 col-sm-12">
                        <div class="form-group">
                            {!! Form::label('fleet_name', 'اسم العربية في الأسطول') !!}
                            {!! Form::text('fleet_name', old('fleet_name', $fleetCar->fleet_name ?? null), ['class' => 'form-control', 'placeholder' => 'اختياري']) !!}
                        </div>
                    </div>
                    <div class="col-md-6 col-sm-12">
                        <div class="form-group">
                            {!! Form::label('ownership', 'نوع السيارة') !!}
                            {!! Form::select('ownership', ['external' => 'سيارة غريبة', 'company' => 'سيارة شركة'], old('ownership', $fleetCar->ownership ?? 'external'), ['class' => 'form-control']) !!}
                            <small class="text-muted">سيارة الشركة فقط تدخل متابعة الأصول والصيانة وحساب السواق.</small>
                        </div>
                    </div>
                @endif
                <!-- For loop this div -->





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

