<?php

namespace App\Services;

use App\Models\Car;
use App\Models\DeliveryPolicy;
use App\Models\FleetDriverEntry;
use App\Models\FleetMaintenance;
use App\Models\FleetStockIssue;
use App\Models\FleetTrip;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FleetReportService
{
    public function driverBalance(int $driverId, ?string $until = null): float
    {
        $query = FleetDriverEntry::query()->where('driver_id', $driverId);
        if ($until) {
            $query->whereDate('entry_date', '<=', $until);
        }

        $balance = 0.0;
        foreach ($query->get(['kind', 'amount']) as $entry) {
            $balance += $entry->signedAmount();
        }

        return round($balance, 2);
    }

    /**
     * @return array{from: string, to: string, cars: Collection<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function carPeriod(?int $carId, string $from, string $to): array
    {
        $cars = Car::query()
            ->companyOwned()
            ->when($carId, fn ($q) => $q->where('id', $carId))
            ->orderBy('car_number')
            ->get();

        $rows = $cars->map(fn (Car $car) => $this->carRow($car, $from, $to));

        return [
            'from' => $from,
            'to' => $to,
            'cars' => $rows,
            'totals' => [
                'trip_amount' => round((float) $rows->sum('trip_amount'), 2),
                'driver_expenses' => round((float) $rows->sum('driver_expenses'), 2),
                'maintenance' => round((float) $rows->sum('maintenance'), 2),
                'parts' => round((float) $rows->sum('parts'), 2),
                'net' => round((float) $rows->sum('net'), 2),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function carRow(Car $car, string $from, string $to): array
    {
        $policies = DeliveryPolicy::query()
            ->where('car_id', $car->id)
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('date', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to) {
                        $inner->whereNull('date')->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']);
                    });
            })
            ->with(['driver', 'money_transfer', 'car_expenses'])
            ->orderBy('id')
            ->get();

        $trips = FleetTrip::query()
            ->where('car_id', $car->id)
            ->whereBetween('trip_date', [$from, $to])
            ->with('driver')
            ->orderBy('trip_date')
            ->orderBy('id')
            ->get();

        $driverExpenses = (float) FleetDriverEntry::query()
            ->where('car_id', $car->id)
            ->where('kind', 'expense')
            ->whereBetween('entry_date', [$from, $to])
            ->sum('amount');

        $policyExpenses = (float) $policies->sum(fn ($policy) => (float) $policy->car_expenses->sum('value'));

        $maintenance = (float) FleetMaintenance::query()
            ->where('car_id', $car->id)
            ->where('paid_from_custody', false)
            ->whereBetween('maintained_at', [$from, $to])
            ->sum('cost');

        $parts = (float) FleetStockIssue::query()
            ->where('car_id', $car->id)
            ->whereBetween('issued_at', [$from, $to])
            ->sum('total_cost');

        $tripAmount = (float) $policies->sum(fn ($policy) => (float) ($policy->cost ?? 0))
            + (float) $trips->sum('trip_amount');

        $expenses = round($driverExpenses + $policyExpenses, 2);
        $net = round($tripAmount - $expenses - $maintenance - $parts, 2);

        return [
            'car' => $car,
            'policies' => $policies,
            'trips' => $trips,
            'trip_amount' => round($tripAmount, 2),
            'driver_expenses' => $expenses,
            'maintenance' => round($maintenance, 2),
            'parts' => round($parts, 2),
            'net' => $net,
        ];
    }

    public function monthBounds(string $month): array
    {
        $start = Carbon::parse($month . '-01')->startOfMonth();

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }

    public function yearBounds(int $year): array
    {
        return [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)];
    }
}
