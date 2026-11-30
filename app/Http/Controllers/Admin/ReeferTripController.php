<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingContainer;
use App\Models\BookingContainerReeferDetail;
use App\Models\ContainerFollowUp;
use App\Services\ContainerFollowUpService;
use App\Services\ReeferOrderService;
use App\Services\ReeferTripTrackingService;
use App\Services\ShipmentWorkflow;
use App\Support\ReeferTripStages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reefer view over the normal bookings tables.
 *
 * A reefer shipment is a booking with type_of_action = 4 and each truck is one of its booking
 * containers. Nothing here creates a separate trip record: orders are created and edited in
 * the bookings screens, and this controller only adds the Hi-Freight sheet fields and the
 * 11-stage timeline (the same data the agent app reads and writes).
 */
class ReeferTripController extends Controller
{
    public function __construct(
        private ContainerFollowUpService $followUps,
        private ReeferOrderService $reefer,
        private ReeferTripTrackingService $tracking
    ) {
        $this->middleware('permission:reefer_trips.index')->only(['index', 'show']);
        $this->middleware('permission:reefer_trips.manage')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $detailsReady = ReeferOrderService::detailsTableReady();

        $with = [
            'booking:id,booking_number,public_code,type_of_action,company_id,created_at',
            'booking.company:id,name',
            'delivery_policies.driver:id,name',
            'delivery_policies.car:id,car_number',
            'delivery_policies.money_transfer',
            'delivery_policies.reeferTripLegs',
            'loading',
        ];
        if ($detailsReady) {
            $with[] = 'reeferDetail';
        }

        $query = BookingContainer::query()
            ->whereHas('booking', fn ($b) => ShipmentWorkflow::constrainBookings($b, [ShipmentWorkflow::REEFER]))
            ->with($with)
            ->latest('id');

        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $query->where(function ($inner) use ($q, $detailsReady) {
                $inner->where('container_no', 'like', "%{$q}%")
                    ->orWhereHas('booking', fn ($b) => $b->where('booking_number', 'like', "%{$q}%")
                        ->orWhere('public_code', 'like', "%{$q}%"))
                    ->orWhereHas('delivery_policies.driver', fn ($d) => $d->where('name', 'like', "%{$q}%"))
                    ->orWhereHas('delivery_policies.car', fn ($c) => $c->where('car_number', 'like', "%{$q}%"));
                if ($detailsReady) {
                    $inner->orWhereHas('reeferDetail', fn ($d) => $d->where('permit_number', 'like', "%{$q}%")
                        ->orWhere('foreign_trailer', 'like', "%{$q}%")
                        ->orWhere('bol_number', 'like', "%{$q}%")
                        ->orWhere('certificate_no', 'like', "%{$q}%"));
                }
            });
        }

        if ($detailsReady && $request->filled('country')) {
            $country = trim((string) $request->country);
            $query->whereHas('reeferDetail', fn ($d) => $d->where('destination_country', 'like', "%{$country}%"));
        }

        $containers = $query->paginate(30)->appends($request->query());
        $rows = $containers->getCollection()->map(fn (BookingContainer $c) => [
            'container' => $c,
            'info' => $this->reefer->summary($c),
        ]);

        return view('admin.reefer-trips.index', [
            'detailsReady' => $detailsReady,
            'containers' => $containers,
            'rows' => $rows,
            'q' => $request->get('q'),
            'country' => $request->get('country'),
        ]);
    }

    public function show(BookingContainer $reeferTrip)
    {
        $this->assertReefer($reeferTrip);

        $load = [
            'booking.company',
            'booking.factory',
            'loading',
            'departure',
            'aging',
            'delivery_policies.driver',
            'delivery_policies.car',
            'delivery_policies.money_transfer',
            'delivery_policies.reeferTripLegs',
        ];
        if (ReeferOrderService::detailsTableReady()) {
            $load[] = 'reeferDetail';
        }
        $reeferTrip->load($load);

        $policy = $this->reefer->latestPolicy($reeferTrip);
        $policyIds = $reeferTrip->delivery_policies->pluck('id')->all();

        $history = ContainerFollowUp::query()
            ->with('creator:id,name')
            ->where(function ($q) use ($reeferTrip, $policyIds) {
                $q->where('booking_container_id', $reeferTrip->id);
                if ($policyIds !== []) {
                    $q->orWhereIn('delivery_policy_id', $policyIds);
                }
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.reefer-trips.show', [
            'detailsReady' => ReeferOrderService::detailsTableReady(),
            'container' => $reeferTrip,
            'booking' => $reeferTrip->booking,
            'policy' => $policy,
            'info' => $this->reefer->summary($reeferTrip),
            'detailFields' => BookingContainerReeferDetail::fields(),
            'timeline' => $policy ? $this->tracking->buildTimeline($policy) : [],
            'history' => $history,
        ]);
    }

    public function updateDetails(Request $request, BookingContainer $reeferTrip)
    {
        $this->assertReefer($reeferTrip);

        $rules = ['notes' => 'nullable|string|max:5000'];
        foreach (array_keys(BookingContainerReeferDetail::fields()) as $field) {
            $rules[$field] = 'nullable|string|max:191';
        }
        $data = $request->validate($rules);

        $this->reefer->saveDetails($reeferTrip, $data, auth()->id());

        return back()->with('success', __('alerts.updated_successfully'));
    }

    public function updateTimeline(Request $request, BookingContainer $reeferTrip)
    {
        $this->assertReefer($reeferTrip);

        $policy = $this->reefer->latestPolicy($reeferTrip);
        if (! $policy) {
            return back()->with('error', 'لا توجد بوليصة تسليم لهذا البراد بعد — المسار يبدأ بعد إنشاء البوليصة.');
        }

        $rules = [
            'status_text' => 'nullable|string|max:255',
            'status_notes' => 'nullable|string|max:2000',
        ];
        foreach (ReeferTripStages::all() as $stage) {
            $rules["stages.$stage.occurred_at"] = 'nullable|date';
            $rules["stages.$stage.notes"] = 'nullable|string|max:2000';
        }
        $data = $request->validate($rules);

        try {
            DB::transaction(function () use ($data, $policy, $reeferTrip) {
                foreach (ReeferTripStages::all() as $stage) {
                    $occurred = $data['stages'][$stage]['occurred_at'] ?? null;
                    $notes = $data['stages'][$stage]['notes'] ?? null;

                    // Empty stages are left untouched (never cleared from here).
                    if (ReeferTripStages::isNotesOnly($stage) ? blank($notes) : blank($occurred)) {
                        continue;
                    }

                    $this->tracking->upsertStageForOffice($policy, $stage, $occurred, $notes);
                }

                $statusText = trim((string) ($data['status_text'] ?? ''));
                if ($statusText !== '') {
                    $this->followUps->record([
                        'booking_container_id' => $reeferTrip->id,
                        'delivery_policy_id' => $policy->id,
                        'status_text' => $statusText,
                        'notes' => $data['status_notes'] ?? null,
                    ], auth()->id());
                }
            });
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', __('alerts.updated_successfully'));
    }

    private function assertReefer(BookingContainer $container): void
    {
        abort_unless($this->reefer->isReeferContainer($container), 404);
    }
}
