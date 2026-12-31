<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\BookingContainer;
use App\Models\CitiesAndRegions;
use App\Models\DeliveryPolicy;
use App\Models\Driver;
use App\Models\Image;
use App\Models\LogActivity;
use App\Models\MoneyTransfer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeliveryPolicyCreateService
{
    /**
     * Create a delivery policy for one container, using the same custody rules as the agent app.
     *
     * @param  array{
     *     agent_id:int,
     *     driver_id:int,
     *     car_id:int,
     *     value:float|int|string,
     *     office_commission?:float|int|string|null,
     *     departure_id:int,
     *     loading_id:int,
     *     aging_id:int,
     *     date?:string|null,
     *     custody_usd?:float|int|string|null
     * }  $data
     */
    public function create(BookingContainer $container, array $data, ?UploadedFile $image = null): DeliveryPolicy
    {
        return DB::transaction(function () use ($container, $data, $image) {
            $container = BookingContainer::query()->lockForUpdate()->findOrFail($container->id);
            $container->load(['booking.invoice', 'delivery_policies']);

            if (! $container->booking) {
                throw new RuntimeException('الطلب غير موجود.');
            }

            if ($container->booking->invoice) {
                throw new RuntimeException('لا يمكن إضافة بوليصة لطلب صدرت له فاتورة.');
            }

            if ($container->delivery_policies->isNotEmpty()) {
                throw new RuntimeException('هذه الحاوية عليها بوليصة توصيل بالفعل.');
            }

            $agent = Agent::query()->lockForUpdate()->find($data['agent_id']);
            if (! $agent) {
                throw new RuntimeException('المندوب غير موجود.');
            }

            $value = round((float) $data['value'], 2);
            $commission = round((float) ($data['office_commission'] ?? 0), 2);
            if ($commission > $value) {
                throw new RuntimeException('دخان المكتب لا يمكن أن يكون أكبر من قيمة البوليصة.');
            }

            $actualDeduction = round($value - $commission, 2);
            if ((float) $agent->wallet < $actualDeduction) {
                throw new RuntimeException(__('main.you dont have enougth money'));
            }

            $loading = CitiesAndRegions::query()->find($data['loading_id']);
            if (! $loading) {
                throw new RuntimeException('مكان التحميل غير موجود.');
            }

            $isReefer = ShipmentWorkflow::of($container->booking) === ShipmentWorkflow::REEFER;
            $date = $data['date'] ?? now()->toDateString();
            $address = trim(($loading->address ?? '').' '.($loading->city ?? ''));

            $policy = DeliveryPolicy::query()->create([
                'car_id' => (int) $data['car_id'],
                'driver_id' => (int) $data['driver_id'],
                'date' => $date,
                'address' => $address,
                'office_commission' => $commission,
                'custody_usd' => $isReefer && array_key_exists('custody_usd', $data) && $data['custody_usd'] !== null && $data['custody_usd'] !== ''
                    ? round((float) $data['custody_usd'], 2)
                    : null,
            ]);

            $policy->booking_containers()->attach($container->id);

            $container->update([
                'departure_id' => (int) $data['departure_id'],
                'loading_id' => (int) $data['loading_id'],
                'aging_id' => (int) $data['aging_id'],
            ]);
            $container->refresh();
            app(CompanyTransportationPriceResolver::class)->applyToContainer($container);

            $moneyTransfer = MoneyTransfer::query()->create([
                'value' => $value,
                'type' => MoneyTransfer::deliveryPolicy,
                'transferer_type' => Agent::class,
                'transferer_id' => $agent->id,
                'transfered_type' => Driver::class,
                'transfered_id' => (int) $data['driver_id'],
                'delivery_policy_id' => $policy->id,
                'date' => $date,
                'address' => $address,
            ]);
            $this->log($agent->id, $moneyTransfer->id);

            if ($commission > 0) {
                $commissionTransfer = MoneyTransfer::query()->create([
                    'value' => $commission,
                    'type' => MoneyTransfer::officeCommission,
                    'transferer_type' => Driver::class,
                    'transferer_id' => (int) $data['driver_id'],
                    'transfered_type' => Agent::class,
                    'transfered_id' => $agent->id,
                    'delivery_policy_id' => $policy->id,
                    'date' => $date,
                    'address' => $address,
                ]);
                $this->log($agent->id, $commissionTransfer->id);
            }

            if ($image) {
                Image::query()->create([
                    'image' => $image->store('delivery_policies', 'public'),
                    'imageable_id' => $policy->id,
                    'imageable_type' => DeliveryPolicy::class,
                ]);
            }

            $agent->update([
                'wallet' => round((float) $agent->wallet - $actualDeduction, 2),
            ]);

            app(ContainerStageService::class)->completeInboundReleaseIfReady((int) $container->id, (int) $agent->id);

            return $policy->fresh(['booking_containers', 'money_transfer']);
        });
    }

    private function log(int $agentId, int $transferId): void
    {
        LogActivity::query()->create([
            'attacher_id' => $agentId,
            'attacher_type' => Agent::class,
            'log_id' => $transferId,
            'log_type' => MoneyTransfer::class,
            'container_status' => 0,
        ]);
    }
}
