<?php

namespace App\Services;

use App\Models\Car;
use App\Models\FleetStockBatch;
use App\Models\FleetStockIssue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FleetStockService
{
    public static function canonicalPartName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $name = strtr($name, [
            'ة' => 'ه',
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ى' => 'ي',
        ]);

        return mb_strtolower($name, 'UTF-8');
    }

    public function purchase(array $data, ?int $userId): FleetStockBatch
    {
        $qty = round((float) $data['quantity'], 3);
        $unit = round((float) $data['unit_cost'], 2);

        return FleetStockBatch::create([
            'part_name' => self::canonicalPartName($data['part_name']),
            'quantity' => $qty,
            'remaining_qty' => $qty,
            'unit_cost' => $unit,
            'purchased_at' => $data['purchased_at'],
            'notes' => $data['notes'] ?? null,
            'created_by' => $userId,
        ]);
    }

    /**
     * Issue garage stock to a company car. Cost leaves the garage on the purchase batch (FIFO).
     *
     * @return list<FleetStockIssue>
     */
    public function issueToCar(array $data, ?int $userId): array
    {
        return DB::transaction(function () use ($data, $userId) {
            $car = Car::query()->lockForUpdate()->findOrFail($data['car_id']);
            if (! $car->isCompanyOwned()) {
                throw ValidationException::withMessages(['car_id' => 'الصرف للعربية يتم على سيارات الشركة فقط']);
            }
            $part = self::canonicalPartName($data['part_name']);
            $needed = round((float) $data['quantity'], 3);
            $batches = FleetStockBatch::query()
                ->where('remaining_qty', '>', 0)
                ->orderBy('purchased_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (FleetStockBatch $batch) => self::canonicalPartName((string) $batch->part_name) === $part)
                ->values();

            $available = round((float) $batches->sum('remaining_qty'), 3);
            if ($needed <= 0 || $available + 0.0001 < $needed) {
                throw ValidationException::withMessages([
                    'quantity' => 'الكمية المتاحة في الجراج من ' . $part . ' هي ' . number_format($available, 3),
                ]);
            }

            $issues = [];
            foreach ($batches as $batch) {
                if ($needed <= 0) {
                    break;
                }
                $take = min($needed, (float) $batch->remaining_qty);
                $take = round($take, 3);
                if ($take <= 0) {
                    continue;
                }

                $batch->remaining_qty = round((float) $batch->remaining_qty - $take, 3);
                $batch->save();

                $issues[] = FleetStockIssue::create([
                    'batch_id' => $batch->id,
                    'car_id' => $car->id,
                    'part_name' => $part,
                    'quantity' => $take,
                    'unit_cost' => $batch->unit_cost,
                    'total_cost' => round($take * (float) $batch->unit_cost, 2),
                    'issued_at' => $data['issued_at'],
                    'odometer' => $data['odometer'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $userId,
                ]);

                $needed = round($needed - $take, 3);
            }

            $car->rememberOdometer($data['odometer'] ?? null);

            return $issues;
        });
    }

    public function reverseIssue(FleetStockIssue $issue): void
    {
        DB::transaction(function () use ($issue) {
            $locked = FleetStockIssue::query()->lockForUpdate()->findOrFail($issue->id);
            $batch = FleetStockBatch::query()->lockForUpdate()->find($locked->batch_id);
            if (! $batch) {
                throw ValidationException::withMessages(['issue' => 'دفعة الشراء المرتبطة بالصرف غير موجودة']);
            }

            $batch->remaining_qty = round((float) $batch->remaining_qty + (float) $locked->quantity, 3);
            if ((float) $batch->remaining_qty - (float) $batch->quantity > 0.0001) {
                throw ValidationException::withMessages(['issue' => 'إرجاع الصرف هيزوّد رصيد الدفعة عن الكمية المشتراة']);
            }
            $batch->save();
            $locked->delete();
        });
    }

    public function deleteUnusedBatch(FleetStockBatch $batch): void
    {
        DB::transaction(function () use ($batch) {
            $locked = FleetStockBatch::query()->lockForUpdate()->findOrFail($batch->id);
            if (abs((float) $locked->remaining_qty - (float) $locked->quantity) > 0.0001) {
                throw ValidationException::withMessages(['batch' => 'الدفعة اتصرف منها، ارجع الصرف الأول']);
            }
            if (FleetStockIssue::query()->where('batch_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['batch' => 'الدفعة عليها صرف، ارجع الصرف الأول']);
            }
            $locked->delete();
        });
    }

    public function garageValue(): float
    {
        return round((float) FleetStockBatch::query()
            ->selectRaw('COALESCE(SUM(remaining_qty * unit_cost), 0) as total')
            ->value('total'), 2);
    }
}
