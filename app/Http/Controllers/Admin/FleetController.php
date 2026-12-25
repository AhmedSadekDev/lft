<?php

namespace App\Http\Controllers\Admin;

use App\Exports\FleetPeriodExport;
use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\Driver;
use App\Models\FleetDriverEntry;
use App\Models\FleetMaintenance;
use App\Models\FleetStockBatch;
use App\Models\FleetStockIssue;
use App\Models\FleetTrip;
use App\Services\FleetReportService;
use App\Services\FleetStockService;
use App\Support\FleetSchema;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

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

    public function car(Car $car, FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }
        abort_unless($car->isCompanyOwned(), 404);

        $month = request('month', now()->format('Y-m'));
        [$from, $to] = $reports->monthBounds($month);
        $row = $reports->carRow($car, $from, $to);
        $drivers = Driver::query()->orderBy('name')->get(['id', 'name']);
        $maintenances = FleetMaintenance::query()->where('car_id', $car->id)->orderByDesc('maintained_at')->orderByDesc('id')->limit(50)->get();
        $issues = FleetStockIssue::query()->where('car_id', $car->id)->orderByDesc('issued_at')->orderByDesc('id')->limit(50)->get();
        $trips = FleetTrip::query()->where('car_id', $car->id)->with('driver')->orderByDesc('trip_date')->orderByDesc('id')->limit(50)->get();
        $entries = FleetDriverEntry::query()->where('car_id', $car->id)->with('driver')->orderByDesc('entry_date')->orderByDesc('id')->limit(50)->get();

        return view('admin.fleet.car', compact('car', 'row', 'month', 'drivers', 'maintenances', 'issues', 'trips', 'entries'));
    }

    public function garage(FleetStockService $stock)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $batches = FleetStockBatch::query()->orderBy('part_name')->orderBy('purchased_at')->orderBy('id')->get();
        $onHand = $batches->groupBy('part_name')->map(function ($rows, $name) {
            return [
                'part_name' => $name,
                'remaining_qty' => round((float) $rows->sum('remaining_qty'), 3),
                'value' => round((float) $rows->sum(fn ($row) => (float) $row->remaining_qty * (float) $row->unit_cost), 2),
            ];
        })->values();
        $cars = Car::query()->companyOwned()->orderBy('car_number')->get();
        $issues = FleetStockIssue::query()->with('car')->orderByDesc('issued_at')->orderByDesc('id')->limit(40)->get();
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

    public function storeMaintenance(Request $request, Car $car)
    {
        $this->ensureReady();
        abort_unless($car->isCompanyOwned(), 404);
        $data = $request->validate([
            'maintained_at' => 'required|date',
            'odometer' => 'nullable|integer|min:0',
            'title' => 'required|string|max:191',
            'cost' => 'required|numeric|min:0',
            'paid_from_custody' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
        ]);

        FleetMaintenance::create([
            'car_id' => $car->id,
            'maintained_at' => $data['maintained_at'],
            'odometer' => $data['odometer'] ?? null,
            'title' => $data['title'],
            'cost' => $data['cost'],
            'paid_from_custody' => $request->boolean('paid_from_custody'),
            'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);
        $this->rememberOdometer($car, $data['odometer'] ?? null);

        return back()->with('success', 'تم تسجيل الصيانة');
    }

    public function storeTrip(Request $request, Car $car)
    {
        $this->ensureReady();
        abort_unless($car->isCompanyOwned(), 404);
        $data = $request->validate([
            'driver_id' => 'nullable|exists:drivers,id',
            'trip_date' => 'required|date',
            'odometer' => 'nullable|integer|min:0',
            'kind' => 'required|in:external_office,reefer,container,other',
            'destination' => 'nullable|string|max:191',
            'counterparty' => 'nullable|string|max:191',
            'trip_amount' => 'required|numeric|min:0',
            'custody_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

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

        if (! empty($data['driver_id']) && (float) ($data['custody_amount'] ?? 0) > 0) {
            FleetDriverEntry::create([
                'driver_id' => $data['driver_id'],
                'car_id' => $car->id,
                'fleet_trip_id' => $trip->id,
                'entry_date' => $data['trip_date'],
                'kind' => 'custody',
                'amount' => $data['custody_amount'],
                'notes' => 'عهدة النقلة',
                'created_by' => auth()->id(),
            ]);
        }

        $this->rememberOdometer($car, $data['odometer'] ?? null);

        return back()->with('success', 'تم تسجيل النقلة');
    }

    public function drivers(FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $drivers = Driver::query()->orderBy('name')->get(['id', 'name', 'phone']);
        $balances = $drivers->mapWithKeys(fn (Driver $driver) => [$driver->id => $reports->driverBalance($driver->id)]);

        return view('admin.fleet.drivers', compact('drivers', 'balances'));
    }

    public function driver(Driver $driver, FleetReportService $reports)
    {
        if ($redirect = $this->missingSchema()) {
            return $redirect;
        }

        $entries = FleetDriverEntry::query()
            ->where('driver_id', $driver->id)
            ->with(['car', 'trip'])
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();
        $running = 0.0;
        $rows = $entries->map(function (FleetDriverEntry $entry) use (&$running) {
            $before = $running;
            $running = round($running + $entry->signedAmount(), 2);

            return ['entry' => $entry, 'before' => $before, 'after' => $running];
        });
        $cars = Car::query()->companyOwned()->orderBy('car_number')->get();
        $trips = FleetTrip::query()->with('car')->orderByDesc('trip_date')->limit(100)->get();
        $balance = $reports->driverBalance($driver->id);

        return view('admin.fleet.driver', compact('driver', 'rows', 'cars', 'trips', 'balance'));
    }

    public function storeDriverEntry(Request $request, Driver $driver)
    {
        $this->ensureReady();
        $data = $request->validate([
            'car_id' => 'nullable|exists:cars,id',
            'fleet_trip_id' => 'nullable|exists:fleet_trips,id',
            'entry_date' => 'required|date',
            'kind' => 'required|in:custody,expense,return',
            'category' => 'nullable|in:oil,fuel,tire,personal,maintenance,other',
            'amount' => 'required|numeric|gt:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (! empty($data['car_id'])) {
            $car = Car::query()->findOrFail($data['car_id']);
            abort_unless($car->isCompanyOwned(), 422, 'حساب السواق في الأسطول على سيارات الشركة');
        }

        FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $data['car_id'] ?? null,
            'fleet_trip_id' => $data['fleet_trip_id'] ?? null,
            'entry_date' => $data['entry_date'],
            'kind' => $data['kind'],
            'category' => $data['kind'] === 'expense' ? ($data['category'] ?? 'other') : null,
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'تم تسجيل حركة السواق');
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

    public function reportExcel(Request $request, FleetReportService $reports)
    {
        $this->ensureReady();
        [$from, $to, $label, $carId] = $this->reportPeriod($request, $reports);
        $report = $reports->carPeriod($carId, $from, $to);

        return Excel::download(new FleetPeriodExport($report), 'fleet-' . $from . '-' . $to . '.xlsx');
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

    private function rememberOdometer(Car $car, $odometer): void
    {
        if ($odometer === null || $odometer === '') {
            return;
        }
        $car->odometer = (int) $odometer;
        $car->save();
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
