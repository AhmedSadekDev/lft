<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\BookingContainerReeferDetail;
use App\Models\DeliveryPolicy;
use App\Support\ReeferTripStages;

/**
 * Reefer shipments are ordinary bookings (type_of_action = 4) and each reefer truck is a
 * booking container. This service only adds the Hi-Freight sheet fields on top of that and
 * reads the rest (driver, car, custody, timeline) from the existing tables.
 */
class ReeferOrderService
{
    private static ?bool $detailsTableReady = null;

    /**
     * The side table comes from a reviewable SQL file. Until it is applied the reefer pages still
     * work (without the sheet fields) and the mobile apps must never fail because of it.
     */
    public static function detailsTableReady(): bool
    {
        if (self::$detailsTableReady === null) {
            try {
                self::$detailsTableReady = \Illuminate\Support\Facades\Schema::hasTable((new BookingContainerReeferDetail)->getTable());
            } catch (\Throwable $e) {
                self::$detailsTableReady = false;
            }
        }

        return self::$detailsTableReady;
    }

    public function isReeferBooking(?Booking $booking): bool
    {
        return $booking !== null && ShipmentWorkflow::of($booking) === ShipmentWorkflow::REEFER;
    }

    public function isReeferContainer(BookingContainer $container): bool
    {
        $container->loadMissing('booking');

        return $this->isReeferBooking($container->booking);
    }

    /** Most recent delivery policy of the truck (the one the agent app tracks). */
    public function latestPolicy(BookingContainer $container): ?DeliveryPolicy
    {
        $container->loadMissing('delivery_policies');

        return $container->delivery_policies->sortByDesc('id')->first();
    }

    public function saveDetails(BookingContainer $container, array $data, ?int $userId = null): BookingContainerReeferDetail
    {
        if (! self::detailsTableReady()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'permit_number' => 'جدول بيانات البراد غير جاهز — طبّق docs/sql/2026-11-30-reefer-details-on-booking-containers.sql',
            ]);
        }

        $clean = [];
        foreach (array_keys(BookingContainerReeferDetail::fields()) as $field) {
            if (array_key_exists($field, $data)) {
                $value = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
                $clean[$field] = $value === '' ? null : $value;
            }
        }
        if (array_key_exists('notes', $data)) {
            $notes = is_string($data['notes']) ? trim($data['notes']) : $data['notes'];
            $clean['notes'] = $notes === '' ? null : $notes;
        }
        $clean['updated_by'] = $userId;

        return BookingContainerReeferDetail::updateOrCreate(
            ['booking_container_id' => $container->id],
            $clean
        );
    }

    /**
     * Last timed stage that has a date (stage 11 is notes-only).
     *
     * @return array{stage:int,label:string,occurred_at:?string}|null
     */
    public function currentStage(?DeliveryPolicy $policy): ?array
    {
        if (! $policy) {
            return null;
        }
        $policy->loadMissing('reeferTripLegs');

        $leg = $policy->reeferTripLegs
            ->filter(fn ($l) => ! ReeferTripStages::isNotesOnly((int) $l->stage) && $l->occurred_at)
            ->sortByDesc('stage')
            ->first();

        if (! $leg) {
            return null;
        }

        return [
            'stage' => (int) $leg->stage,
            'label' => ReeferTripStages::label((int) $leg->stage),
            'occurred_at' => $leg->occurred_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * What the mobile apps receive for a reefer truck: sheet fields, driver/car and the current
     * timeline stage. Money (custody) is intentionally not repeated here — the apps already get it
     * through the delivery policy payload.
     */
    public function appPayload(BookingContainer $container): array
    {
        $info = $this->summary($container);
        unset($info['custody_egp'], $info['custody_usd']);

        return $info;
    }

    /**
     * One flat view of a reefer truck: sheet fields + driver/car/custody from the policy.
     * Used by the dashboard list and by the app resources.
     */
    public function summary(BookingContainer $container): array
    {
        $container->loadMissing(['delivery_policies.driver', 'delivery_policies.car', 'delivery_policies.money_transfer']);

        $detail = null;
        if (self::detailsTableReady()) {
            $container->loadMissing('reeferDetail');
            $detail = $container->reeferDetail;
        }
        $policy = $this->latestPolicy($container);
        $stage = $this->currentStage($policy);

        $out = [];
        foreach (array_keys(BookingContainerReeferDetail::fields()) as $field) {
            $out[$field] = $detail?->{$field};
        }
        $out['notes'] = $detail?->notes;

        return $out + [
            'driver_name' => $policy?->driver?->name,
            'car_number' => $policy?->car?->car_number,
            'delivery_policy_id' => $policy?->id,
            'custody_egp' => $policy ? (float) ($policy->money_transfer?->value ?? 0) : null,
            'custody_usd' => $policy && $policy->custody_usd !== null ? (float) $policy->custody_usd : null,
            'current_stage' => $stage,
            'current_status' => $stage['label'] ?? null,
        ];
    }
}
