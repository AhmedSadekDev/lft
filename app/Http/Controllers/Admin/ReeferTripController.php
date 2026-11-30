<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingContainer;
use App\Models\BookingContainerReeferDetail;
use App\Services\ContainerFollowUpService;
use App\Services\ReeferOrderService;
use App\Services\ReeferTripTrackingService;
use App\Support\ReeferTripStages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reefer write endpoints used by the booking page.
 *
 * A reefer shipment is a booking with type_of_action = 4 and each truck is one of its booking
 * containers. Nothing here creates a separate trip record: orders are created and edited in
 * the bookings screens (there is no standalone reefer-trips page), and this controller only
 * saves the Hi-Freight sheet fields and the 11-stage timeline (the same data the agent app
 * reads and writes).
 */
class ReeferTripController extends Controller
{
    public function __construct(
        private ContainerFollowUpService $followUps,
        private ReeferOrderService $reefer,
        private ReeferTripTrackingService $tracking
    ) {
        $this->middleware('permission:reefer_trips.manage');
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
