<div class="d-flex flex-wrap mb-4" style="gap: 8px;">
    <a href="{{ route('fleet.index') }}" class="btn btn-sm {{ request()->routeIs('fleet.index') ? 'btn-primary' : 'btn-light' }}">أسطول الشركة</a>
    <a href="{{ route('fleet.garage') }}" class="btn btn-sm {{ request()->routeIs('fleet.garage') ? 'btn-primary' : 'btn-light' }}">مخزن الجراج</a>
    <a href="{{ route('fleet.drivers') }}" class="btn btn-sm {{ request()->routeIs('fleet.drivers') || request()->routeIs('fleet.driver') ? 'btn-primary' : 'btn-light' }}">حسابات السواقين</a>
    <a href="{{ route('fleet.report') }}" class="btn btn-sm {{ request()->routeIs('fleet.report') ? 'btn-primary' : 'btn-light' }}">تصفية شهرية وسنوية</a>
    @if(auth()->user()->hasPermissionTo('cars.index'))
        <a href="{{ route('cars.index') }}" class="btn btn-sm btn-light">تسجيل السيارات</a>
    @endif
</div>
