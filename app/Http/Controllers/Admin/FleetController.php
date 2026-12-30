<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\Driver;
use App\Models\FleetDriverEntry;
use App\Models\FleetExpenseCategory;
use App\Models\FleetMaintenance;
use App\Models\FleetStockBatch;
use App\Models\FleetStockIssue;
use App\Models\FleetTrip;
use App\Services\FleetExportService;
use App\Services\FleetReportService;
use App\Services\FleetStockService;
use App\Support\FleetSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FleetController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(has_app_permission('fleet.index'), 403);

            return $next($request);
        });
        $this->middleware(function ($request, $next) {
            abort_unless(has_app_permission('fleet.manage'), 403);

            return $next($request);
        })->only([
            'purchase', 'issue', 'storeMaintenance', 'storeTrip', 'storeDriverEntry',
            'markCompanyCars', 'markCompanyDrivers', 'updateTrip', 'destroyTrip', 'updateMaintenance', 'destroyMaintenance',
            'storeExpenseCategory',
            'updateDriverEntry', 'destroyDriverEntry', 'destroyIssue', 'destroyBatch',
        ]);
    }

    public function index(FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $cars = Car::query()->companyOwned()->orderBy('car_number')->get();
        $month = now()->format('Y-m');
        [$from, $to] = $reports->monthBounds($month);
        $report = $reports->carPeriod(null, $from, $to);

        return view('admin.fleet.index', compact('cars', 'report', 'month'));
    }

    public function markCompanyCars(Request $request)
    {
        $this->ensureReady();
        $data = $request->validate([
            'car_ids' => 'required|array|min:1',
            'car_ids.*' => 'integer|exists:cars,id',
        ]);

        Car::query()->whereIn('id', $data['car_ids'])->update(['ownership' => Car::OWNERSHIP_COMPANY]);

        return back()->with('success', 'تم تعليم السيارات كسيارات شركة');
    }

    public function car(Car $car, FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }
        abort_unless($car->isCompanyOwned(), 404);

        $month = request('month', now()->format('Y-m'));
        [$from, $to] = $reports->monthBounds($month);
        $row = $reports->carRow($car, $from, $to);
        $maintenances = FleetMaintenance::query()->where('car_id', $car->id)->with('driver')->whereBetween('maintained_at', [$from, $to])->orderByDesc('maintained_at')->orderByDesc('id')->get();
        $issues = FleetStockIssue::query()->where('car_id', $car->id)->whereBetween('issued_at', [$from, $to])->orderByDesc('issued_at')->orderByDesc('id')->get();
        $trips = FleetTrip::query()->where('car_id', $car->id)->with(['driver', 'entries'])->whereBetween('trip_date', [$from, $to])->orderByDesc('trip_date')->orderByDesc('id')->get();
        $entries = FleetDriverEntry::query()->where('car_id', $car->id)->with('driver')->whereBetween('entry_date', [$from, $to])->orderByDesc('entry_date')->orderByDesc('id')->get();
        // Edit forms keep the driver already recorded on a movement even if he is not a company driver.
        $usedDriverIds = $maintenances->pluck('driver_id')->merge($trips->pluck('driver_id'))->merge($entries->pluck('driver_id'))->filter()->unique()->values();
        $drivers = Driver::query()
            ->when(FleetSchema::driversReady(), fn ($q) => $q->where(fn ($w) => $w->companyOwned()->orWhereIn('id', $usedDriverIds)))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.fleet.car', compact('car', 'row', 'month', 'drivers', 'maintenances', 'issues', 'trips', 'entries'));
    }

    public function garage(FleetStockService $stock)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $batches = FleetStockBatch::query()->orderBy('part_name')->orderBy('purchased_at')->orderBy('id')->get();
        $onHand = $batches->groupBy(fn ($batch) => FleetStockService::canonicalPartName((string) $batch->part_name))->map(function ($rows, $name) {
            return [
                'part_name' => $name,
                'remaining_qty' => round((float) $rows->sum('remaining_qty'), 3),
                'value' => round((float) $rows->sum(fn ($row) => (float) $row->remaining_qty * (float) $row->unit_cost), 2),
            ];
        })->values();
        $cars = Car::query()->companyOwned()->orderBy('car_number')->get();
        $issues = FleetStockIssue::query()->with('car')->orderByDesc('issued_at')->orderByDesc('id')->limit(80)->get();
        $garageValue = $stock->garageValue();

        return view('admin.fleet.garage', compact('batches', 'onHand', 'cars', 'issues', 'garageValue'));
    }

    public function purchase(Request $request, FleetStockService $stock)
    {
        $this->ensureReady();
        $data = $request->validate([
            'part_name' => 'required|string|max:191',
            'quantity' => 'required|numeric|gt:0',
            'unit_cost' => 'required|numeric|min:0',
            'purchased_at' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ]);
        $stock->purchase($data, auth()->id());

        return back()->with('success', 'تم إدخال الصنف للمخزن');
    }

    public function issue(Request $request, FleetStockService $stock)
    {
        $this->ensureReady();
        $data = $request->validate([
            'part_name' => 'required|string|max:191',
            'car_id' => 'required|exists:cars,id',
            'quantity' => 'required|numeric|gt:0',
            'issued_at' => 'required|date',
            'odometer' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);
        $stock->issueToCar($data, auth()->id());

        return back()->with('success', 'تم صرف القطعة على العربية ونقل تكلفتها من الجراج');
    }

    public function destroyIssue(FleetStockIssue $issue, FleetStockService $stock)
    {
        $this->ensureReady();
        $stock->reverseIssue($issue);

        return back()->with('success', 'اترجع الصرف للمخزن');
    }

    public function destroyBatch(FleetStockBatch $batch, FleetStockService $stock)
    {
        $this->ensureReady();
        $stock->deleteUnusedBatch($batch);

        return back()->with('success', 'اتشالت دفعة الشراء من المخزن');
    }

    public function storeMaintenance(Request $request, Car $car)
    {
        $this->ensureReady();
        abort_unless($car->isCompanyOwned(), 404);
        $data = $this->validatedMaintenance($request);

        DB::transaction(function () use ($car, $data, $request) {
            $maintenance = FleetMaintenance::create([
                'car_id' => $car->id,
                'driver_id' => $data['driver_id'] ?? null,
                'maintained_at' => $data['maintained_at'],
                'odometer' => $data['odometer'] ?? null,
                'title' => $data['title'],
                'cost' => $data['cost'],
                'paid_from_custody' => $request->boolean('paid_from_custody'),
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);
            $this->syncMaintenanceCustody($maintenance);
            $car->rememberOdometer($data['odometer'] ?? null);
        });

        return back()->with('success', 'تم تسجيل الصيانة');
    }

    public function updateMaintenance(Request $request, FleetMaintenance $maintenance)
    {
        $this->ensureReady();
        $car = Car::query()->findOrFail($maintenance->car_id);
        abort_unless($car->isCompanyOwned(), 404);
        $data = $this->validatedMaintenance($request);

        DB::transaction(function () use ($maintenance, $car, $data, $request) {
            $maintenance->fill([
                'driver_id' => $data['driver_id'] ?? null,
                'maintained_at' => $data['maintained_at'],
                'odometer' => $data['odometer'] ?? null,
                'title' => $data['title'],
                'cost' => $data['cost'],
                'paid_from_custody' => $request->boolean('paid_from_custody'),
                'notes' => $data['notes'] ?? null,
            ])->save();
            $this->syncMaintenanceCustody($maintenance->fresh());
            $car->rememberOdometer($data['odometer'] ?? null);
        });

        return back()->with('success', 'تم تعديل الصيانة');
    }

    public function destroyMaintenance(FleetMaintenance $maintenance)
    {
        $this->ensureReady();
        DB::transaction(function () use ($maintenance) {
            if ($maintenance->driver_entry_id) {
                FleetDriverEntry::query()->where('id', $maintenance->driver_entry_id)->delete();
            }
            FleetDriverEntry::query()->where('fleet_maintenance_id', $maintenance->id)->delete();
            $maintenance->delete();
        });

        return back()->with('success', 'اتشالت الصيانة');
    }

    public function storeTrip(Request $request, Car $car)
    {
        $this->ensureReady();
        abort_unless($car->isCompanyOwned(), 404);
        $data = $this->validatedTrip($request);

        DB::transaction(function () use ($car, $data) {
            $trip = FleetTrip::create([
                'car_id' => $car->id,
                'driver_id' => $data['driver_id'] ?? null,
                'trip_date' => $data['trip_date'],
                'odometer' => $data['odometer'] ?? null,
                'kind' => $data['kind'],
                'destination' => $data['destination'] ?? null,
                'counterparty' => $data['counterparty'] ?? null,
                'trip_amount' => $data['trip_amount'],
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);
            $this->syncTripCustody($trip, $data['custody_amount'] ?? null);
            $car->rememberOdometer($data['odometer'] ?? null);
        });

        return back()->with('success', 'تم تسجيل النقلة');
    }

    public function updateTrip(Request $request, FleetTrip $trip)
    {
        $this->ensureReady();
        $car = Car::query()->findOrFail($trip->car_id);
        abort_unless($car->isCompanyOwned(), 404);
        $data = $this->validatedTrip($request);

        DB::transaction(function () use ($trip, $car, $data) {
            $trip->fill([
                'driver_id' => $data['driver_id'] ?? null,
                'trip_date' => $data['trip_date'],
                'odometer' => $data['odometer'] ?? null,
                'kind' => $data['kind'],
                'destination' => $data['destination'] ?? null,
                'counterparty' => $data['counterparty'] ?? null,
                'trip_amount' => $data['trip_amount'],
                'notes' => $data['notes'] ?? null,
            ])->save();
            $this->syncTripCustody($trip->fresh(), $data['custody_amount'] ?? null);
            $car->rememberOdometer($data['odometer'] ?? null);
        });

        return back()->with('success', 'تم تعديل النقلة');
    }

    public function destroyTrip(FleetTrip $trip)
    {
        $this->ensureReady();
        DB::transaction(function () use ($trip) {
            FleetDriverEntry::query()->where('fleet_trip_id', $trip->id)->delete();
            $trip->delete();
        });

        return back()->with('success', 'اتشالت النقلة');
    }

    public function drivers(FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $driversReady = FleetSchema::driversReady();
        $driverColumns = $driversReady ? ['id', 'name', 'phone', 'ownership'] : ['id', 'name', 'phone'];
        if (Driver::extraPhonesReady()) {
            $driverColumns[] = 'extra_phones';
        }
        $allDrivers = Driver::query()->orderBy('name')->get($driverColumns);
        $balances = $allDrivers->mapWithKeys(fn (Driver $driver) => [$driver->id => $reports->driverBalance($driver->id)]);

        // An outside driver who still holds fleet money stays listed so no balance is hidden.
        $drivers = $driversReady
            ? $allDrivers->filter(fn (Driver $driver) => $driver->isCompanyOwned() || abs((float) ($balances[$driver->id] ?? 0)) >= 0.01)->values()
            : $allDrivers;
        $unmarkedDrivers = $driversReady
            ? $allDrivers->reject(fn (Driver $driver) => $driver->isCompanyOwned())->values()
            : collect();

        return view('admin.fleet.drivers', compact('drivers', 'balances', 'driversReady', 'unmarkedDrivers'));
    }

    public function markCompanyDrivers(Request $request)
    {
        $this->ensureReady();
        abort_unless(FleetSchema::driversReady(), 422, 'شغّل ملف SQL نوع السواق الأول');
        $data = $request->validate([
            'driver_ids' => 'required|array|min:1',
            'driver_ids.*' => 'integer|exists:drivers,id',
        ]);

        Driver::query()->whereIn('id', $data['driver_ids'])->update(['ownership' => Driver::OWNERSHIP_COMPANY]);

        return back()->with('success', 'تم تعليم السواقين كسواقين شركة');
    }

    public function driver(Driver $driver, FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $running = 0.0;
        $rows = collect($reports->driverMovements($driver->id))->map(function (array $movement) use (&$running) {
            $before = $running;
            if (! empty($movement['counts'])) {
                $running = round($running + $movement['signed'], 2);
            }

            return $movement + ['before' => $before, 'after' => $running];
        });
        $cars = Car::query()->companyOwned()->orderBy('car_number')->get();
        $balance = $reports->driverBalance($driver->id);
        $categories = FleetDriverEntry::categoryOptions();
        $categoriesReady = FleetExpenseCategory::ready();

        return view('admin.fleet.driver', compact('driver', 'rows', 'cars', 'balance', 'categories', 'categoriesReady'));
    }

    public function storeExpenseCategory(Request $request)
    {
        $this->ensureReady();
        abort_unless(FleetExpenseCategory::ready(), 503, 'شغّل ملف SQL بنود المصاريف الأول');
        $name = trim((string) $request->input('name'));
        $request->merge(['name' => $name]);
        $request->validate(['name' => 'required|string|max:40']);

        if (in_array($name, FleetDriverEntry::CATEGORIES, true) || FleetExpenseCategory::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'البند ده موجود بالفعل']);
        }

        FleetExpenseCategory::create(['name' => $name, 'created_by' => auth()->id()]);

        return back()->with('success', 'اتضاف البند '.$name);
    }

    public function storeDriverEntry(Request $request, Driver $driver, FleetReportService $reports)
    {
        $this->ensureReady();
        $data = $this->validatedDriverEntry($request, $driver, $reports);

        FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $data['car_id'] ?? null,
            'entry_date' => $data['entry_date'],
            'kind' => $data['kind'],
            'category' => $data['kind'] === 'expense' ? ($data['category'] ?? 'other') : null,
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
            'source' => 'manual',
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'تم تسجيل حركة السواق');
    }

    public function updateDriverEntry(Request $request, FleetDriverEntry $entry, FleetReportService $reports)
    {
        $this->ensureReady();
        abort_unless($entry->isManual(), 422, 'الحركة دي مربوطة بنقلة أو صيانة، عدّلها من مكانها');
        $driver = Driver::query()->findOrFail($entry->driver_id);
        $data = $this->validatedDriverEntry($request, $driver, $reports);

        $entry->fill([
            'car_id' => $data['car_id'] ?? null,
            'entry_date' => $data['entry_date'],
            'kind' => $data['kind'],
            'category' => $data['kind'] === 'expense' ? ($data['category'] ?? 'other') : null,
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
        ])->save();

        return back()->with('success', 'تم تعديل حركة السواق');
    }

    public function destroyDriverEntry(FleetDriverEntry $entry)
    {
        $this->ensureReady();
        abort_unless($entry->isManual(), 422, 'الحركة دي مربوطة بنقلة أو صيانة، امسحها من مكانها');
        $entry->delete();

        return back()->with('success', 'اتشالت حركة السواق');
    }

    public function report(Request $request, FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        [$from, $to, $label, $carId] = $this->reportPeriod($request, $reports);
        $report = $reports->carPeriod($carId, $from, $to);
        $cars = Car::query()->companyOwned()->orderBy('car_number')->get();

        return view('admin.fleet.report', compact('report', 'cars', 'label', 'carId', 'from', 'to'));
    }

    public function reportExcel(Request $request, FleetReportService $reports, FleetExportService $exports)
    {
        return $this->reportExport($request, 'excel', $reports, $exports);
    }

    public function reportPdf(Request $request, FleetReportService $reports, FleetExportService $exports)
    {
        return $this->reportExport($request, 'pdf', $reports, $exports);
    }

    public function indexExport(string $format, FleetReportService $reports, FleetExportService $exports)
    {
        $this->ensureReady();

        return $exports->download($exports->fleet($this->index($reports)->getData()), $format);
    }

    public function carExport(Car $car, string $format, FleetReportService $reports, FleetExportService $exports)
    {
        $this->ensureReady();

        return $exports->download($exports->car($this->car($car, $reports)->getData()), $format);
    }

    public function garageExport(string $format, FleetStockService $stock, FleetExportService $exports)
    {
        $this->ensureReady();
        $issues = FleetStockIssue::query()->with('car')->orderByDesc('issued_at')->orderByDesc('id')->get();

        return $exports->download($exports->garage($this->garage($stock)->getData(), $issues), $format);
    }

    public function driversExport(string $format, FleetReportService $reports, FleetExportService $exports)
    {
        $this->ensureReady();

        return $exports->download($exports->drivers($this->drivers($reports)->getData()), $format);
    }

    public function driverExport(Driver $driver, string $format, FleetReportService $reports, FleetExportService $exports)
    {
        $this->ensureReady();

        return $exports->download($exports->driver($this->driver($driver, $reports)->getData()), $format);
    }

    private function reportExport(Request $request, string $format, FleetReportService $reports, FleetExportService $exports)
    {
        $this->ensureReady();
        [$from, $to, $label, $carId] = $this->reportPeriod($request, $reports);

        return $exports->download($exports->report($reports->carPeriod($carId, $from, $to), $label), $format);
    }

    private function validatedMaintenance(Request $request): array
    {
        $data = $request->validate([
            'maintained_at' => 'required|date',
            'odometer' => 'nullable|integer|min:0',
            'title' => 'required|string|max:191',
            'cost' => 'required|numeric|min:0',
            'paid_from_custody' => 'nullable|boolean',
            'driver_id' => 'nullable|exists:drivers,id',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($request->boolean('paid_from_custody') && empty($data['driver_id'])) {
            throw ValidationException::withMessages(['driver_id' => 'الصيانة المدفوعة من العهدة لازم يتحدد لها السواق']);
        }
        if ($request->boolean('paid_from_custody') && (float) $data['cost'] <= 0) {
            throw ValidationException::withMessages(['cost' => 'تكلفة الصيانة من العهدة لازم تكون أكبر من صفر']);
        }

        return $data;
    }

    private function validatedTrip(Request $request): array
    {
        return $request->validate([
            'driver_id' => 'nullable|exists:drivers,id',
            'trip_date' => 'required|date',
            'odometer' => 'nullable|integer|min:0',
            'kind' => 'required|in:external_office,reefer,other',
            'destination' => 'nullable|string|max:191',
            'counterparty' => 'nullable|string|max:191',
            'trip_amount' => 'required|numeric|min:0',
            'custody_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);
    }

    private function validatedDriverEntry(Request $request, Driver $driver, FleetReportService $reports): array
    {
        $data = $request->validate([
            'car_id' => 'nullable|exists:cars,id',
            'entry_date' => 'required|date',
            'kind' => 'required|in:custody,expense,return',
            'category' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(FleetDriverEntry::categoryOptions()))],
            'amount' => 'required|numeric|gt:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($data['kind'] === 'expense' && empty($data['car_id'])) {
            throw ValidationException::withMessages(['car_id' => 'المصروف لازم يتسجل على عربية']);
        }
        if ($data['kind'] === 'expense' && empty($data['category'])) {
            throw ValidationException::withMessages(['category' => 'اختار بند المصروف']);
        }

        if (! empty($data['car_id'])) {
            $car = Car::query()->findOrFail($data['car_id']);
            abort_unless($car->isCompanyOwned(), 422, 'حساب السواق في الأسطول على سيارات الشركة');
        }

        if ($reports->duplicatePolicyMovement(
            $driver->id,
            isset($data['car_id']) ? (int) $data['car_id'] : null,
            $data['entry_date'],
            $data['kind'],
            (float) $data['amount']
        )) {
            throw ValidationException::withMessages([
                'amount' => 'المبلغ ده متسجل بالفعل على بوليصة نفس السواق والعربية في نفس اليوم',
            ]);
        }

        return $data;
    }

    private function syncMaintenanceCustody(FleetMaintenance $maintenance): void
    {
        $entry = $maintenance->driver_entry_id
            ? FleetDriverEntry::query()->find($maintenance->driver_entry_id)
            : FleetDriverEntry::query()->where('fleet_maintenance_id', $maintenance->id)->first();

        if (! $maintenance->paid_from_custody) {
            if ($entry) {
                $entry->delete();
            }
            $maintenance->driver_entry_id = null;
            $maintenance->save();

            return;
        }

        $payload = [
            'driver_id' => $maintenance->driver_id,
            'car_id' => $maintenance->car_id,
            'fleet_maintenance_id' => $maintenance->id,
            'entry_date' => $maintenance->maintained_at,
            'kind' => 'expense',
            'category' => 'maintenance',
            'amount' => $maintenance->cost,
            'notes' => 'صيانة من العهدة: ' . $maintenance->title,
            'source' => 'maintenance',
            'created_by' => $maintenance->created_by,
        ];

        if ($entry) {
            $entry->fill($payload)->save();
        } else {
            $entry = FleetDriverEntry::create($payload);
        }

        $maintenance->driver_entry_id = $entry->id;
        $maintenance->save();
    }

    private function syncTripCustody(FleetTrip $trip, $custodyAmount): void
    {
        $entry = FleetDriverEntry::query()->where('fleet_trip_id', $trip->id)->where('kind', 'custody')->first();
        $amount = round((float) ($custodyAmount ?? 0), 2);

        if ($amount <= 0 || empty($trip->driver_id)) {
            $entry?->delete();

            return;
        }

        $payload = [
            'driver_id' => $trip->driver_id,
            'car_id' => $trip->car_id,
            'fleet_trip_id' => $trip->id,
            'entry_date' => $trip->trip_date,
            'kind' => 'custody',
            'amount' => $amount,
            'notes' => 'عهدة النقلة',
            'source' => 'trip',
            'created_by' => $trip->created_by,
        ];

        if ($entry) {
            $entry->fill($payload)->save();
        } else {
            FleetDriverEntry::create($payload);
        }
    }

    private function reportPeriod(Request $request, FleetReportService $reports): array
    {
        $carId = $request->filled('car_id') ? (int) $request->car_id : null;
        if ($request->filled('year')) {
            $year = (int) $request->year;
            [$from, $to] = $reports->yearBounds($year);

            return [$from, $to, 'سنة ' . $year, $carId];
        }

        $month = $request->input('month', now()->format('Y-m'));
        [$from, $to] = $reports->monthBounds($month);

        return [$from, $to, 'شهر ' . $month, $carId];
    }

    private function missingSchema()
    {
        if (FleetSchema::ready()) {
            return null;
        }

        return response()->view('admin.fleet.missing-schema', [], 503);
    }

    private function ensureReady(): void
    {
        abort_unless(FleetSchema::ready(), 503, 'جداول متابعة الأسطول غير موجودة');
    }
}
