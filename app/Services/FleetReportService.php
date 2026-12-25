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
use Illuminate\Support\Facades\Schema;

class FleetReportService
{
    public function driverBalance(int $driverId, ?string $until = null): float
    {
        $balance = 0.0;
        foreach ($this->driverMovements($driverId, $until) as $movement) {
            if (! empty($movement['counts'])) {
                $balance += $movement['signed'];
            }
        }

        return round($balance, 2);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function driverMovements(int $driverId, ?string $until = null): array
    {
        $movements = [];

        $entries = FleetDriverEntry::query()
            ->where('driver_id', $driverId)
            ->with('car')
            ->when($until, fn ($q) => $q->whereDate('entry_date', '<=', $until))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            $date = $entry->entry_date?->format('Y-m-d') ?? (string) $entry->getRawOriginal('entry_date');
            $movements[] = [
                'date' => $date,
                'sort' => $date . '-2-' . str_pad((string) $entry->id, 8, '0', STR_PAD_LEFT),
                'kind_label' => $entry->kindLabel(),
                'category_label' => $entry->categoryLabel(),
                'car_label' => $entry->car?->fleetLabel() ?? '—',
                'amount' => round((float) $entry->amount, 2),
                'signed' => $entry->signedAmount(),
                'notes' => $entry->notes ?: '—',
                'counts' => true,
                'locked' => ! $entry->isManual(),
                'entry' => $entry,
            ];
        }

        foreach ($this->policyMovements($driverId, $until) as $movement) {
            $movements[] = $movement;
        }

        usort($movements, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return $movements;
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
        $policies = collect();
        if ($this->policiesReady()) {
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
        }

        $trips = FleetTrip::query()
            ->where('car_id', $car->id)
            ->where('kind', '!=', 'container')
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

    public function duplicatePolicyMovement(int $driverId, ?int $carId, string $date, string $kind, float $amount): bool
    {
        if (! $carId || ! $this->policiesReady()) {
            return false;
        }

        $car = Car::query()->find($carId);
        if (! $car || ! $car->isCompanyOwned()) {
            return false;
        }

        $policies = DeliveryPolicy::query()
            ->where('driver_id', $driverId)
            ->where('car_id', $carId)
            ->where(function ($q) use ($date) {
                $q->whereDate('date', $date)
                    ->orWhere(function ($inner) use ($date) {
                        $inner->whereNull('date')->whereDate('created_at', $date);
                    });
            })
            ->with(['money_transfer', 'car_expenses'])
            ->get();

        $amount = round($amount, 2);
        foreach ($policies as $policy) {
            if ($kind === 'custody' && round((float) ($policy->money_transfer?->value ?? 0), 2) === $amount) {
                return true;
            }
            if ($kind === 'expense') {
                foreach ($policy->car_expenses as $expense) {
                    if (round((float) $expense->value, 2) === $amount) {
                        return true;
                    }
                }
            }
        }

        return false;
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

    /**
     * @return list<array<string, mixed>>
     */
    private function policyMovements(int $driverId, ?string $until): array
    {
        if (! $this->policiesReady()) {
            return [];
        }

        $carIds = Car::query()->companyOwned()->pluck('id');
        if ($carIds->isEmpty()) {
            return [];
        }

        $policies = DeliveryPolicy::query()
            ->where('driver_id', $driverId)
            ->whereIn('car_id', $carIds)
            ->with(['car', 'money_transfer', 'car_expenses'])
            ->orderBy('id')
            ->get();

        $movements = [];
        foreach ($policies as $policy) {
            $date = $this->policyDate($policy);
            if ($until && $date > $until) {
                continue;
            }
            $settled = (int) ($policy->is_settled ?? 0) === 1;
            $carLabel = $policy->car?->fleetLabel() ?? '—';
            $custody = round((float) ($policy->money_transfer?->value ?? 0), 2);
            if ($custody > 0) {
                $movements[] = [
                    'date' => $date,
                    'sort' => $date . '-1-' . str_pad((string) $policy->id, 8, '0', STR_PAD_LEFT) . '-1',
                    'kind_label' => 'عهدة بوليصة',
                    'category_label' => '—',
                    'car_label' => $carLabel,
                    'amount' => $custody,
                    'signed' => $custody,
                    'notes' => 'بوليصة ' . $policy->id . ($settled ? ' — متسوّاة' : ''),
                    'counts' => ! $settled,
                    'locked' => true,
                    'entry' => null,
                ];
            }

            foreach ($policy->car_expenses as $expense) {
                $expenseDate = $expense->getRawOriginal('created_at')
                    ? substr((string) $expense->getRawOriginal('created_at'), 0, 10)
                    : $date;
                if ($until && $expenseDate > $until) {
                    continue;
                }
                $value = round((float) $expense->value, 2);
                if ($value <= 0) {
                    continue;
                }
                $movements[] = [
                    'date' => $expenseDate,
                    'sort' => $expenseDate . '-1-' . str_pad((string) $expense->id, 8, '0', STR_PAD_LEFT) . '-2',
                    'kind_label' => 'مصروف بوليصة',
                    'category_label' => 'تشغيل',
                    'car_label' => $carLabel,
                    'amount' => $value,
                    'signed' => -$value,
                    'notes' => 'بوليصة ' . $policy->id . ($settled ? ' — متسوّاة' : ''),
                    'counts' => ! $settled,
                    'locked' => true,
                    'entry' => null,
                ];
            }
        }

        return $movements;
    }

    private function policyDate(DeliveryPolicy $policy): string
    {
        $date = $policy->getRawOriginal('date');
        if ($date) {
            return substr((string) $date, 0, 10);
        }

        $created = $policy->getRawOriginal('created_at');

        return $created ? substr((string) $created, 0, 10) : now()->toDateString();
    }

    private function policiesReady(): bool
    {
        return Schema::hasTable('delivery_policies')
            && Schema::hasTable('money_transfers')
            && Schema::hasTable('agent_expenses')
            && Schema::hasColumn('delivery_policies', 'driver_id')
            && Schema::hasColumn('delivery_policies', 'car_id');
    }
}
