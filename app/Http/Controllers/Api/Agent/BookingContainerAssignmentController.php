<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Agent\BookingResource;
use App\Http\Resources\Api\Agent\SimpleBookingContainer2Resource;
use App\Models\Agent;
use App\Models\Booking;
use App\Models\BookingContainer;
use App\Services\ShipmentWorkflow;
use Illuminate\Http\Request;

class BookingContainerAssignmentController extends Controller
{
    public function fetch_loading_assignments()
    {
        try {

            $agent = auth()->guard('agent')->user();
            /** @var Agent $agent */

            return $this->returnAllData($this->stageAssignments($agent->id, 1, [ShipmentWorkflow::EXPORT]), __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    /**
     * GET booking/fetch_workflow_assignments?stage=stuffing|clearance|inbound_release|inbound_empty_return|reefer_loading|reefer_unloading
     * نفس شكل التحميل (المرحلة الثانية) أو التعتيق (المرحلة الثالثة).
     */
    public function fetch_workflow_assignments(Request $request)
    {
        try {
            [$workflows, $slot] = ShipmentWorkflow::tab((string) $request->get('stage'));
            abort_unless(in_array($slot, [1, 2], true), 422, 'استخدم مسار التبويب الأساسي');

            return $this->returnAllData($this->stageAssignments(auth('agent')->id(), $slot, $workflows), __('alerts.success'));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->returnError($e->getStatusCode(), $e->getMessage());
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    /**
     * Second-stage tasks are grouped by yard, third-stage tasks by shipping agent.
     */
    private function stageAssignments(int $agentId, int $type, array $workflows): array
    {
        // Grouped by container rather than Yard::whereHas so bookings without a yard are not dropped.
        $containers = app(\App\Services\ContainerStageService::class)
            ->visibleContainers($agentId, $type, $workflows)
            ->with(['booking.company', 'booking.factory', 'booking.yard', 'booking.shippingAgent', 'branch.factory', 'container', 'stages'])
            ->orderByDesc('id')
            ->get();

        $byYard = $type === 1;

        return $containers
            ->groupBy(fn (BookingContainer $container) => (int) ($byYard ? ($container->booking?->yard_id ?: 0) : ($container->booking?->shipping_agent_id ?: 0)))
            ->sortKeysDesc()
            ->map(function ($group, $groupId) use ($byYard, $type) {
                /** @var BookingContainer $first */
                $first = $group->first();

                return [
                    'id' => (int) $groupId,
                    'title' => ($byYard ? $first->booking?->yard?->title : $first->booking?->shippingAgent?->title) ?? 'غير محدد',
                    'booking_containers' => $group->map(
                        fn (BookingContainer $container) => (new \App\Http\Resources\Api\Agent\BookingContainerResource($container))->forStage($type)
                    )->values(),
                ];
            })
            ->values()
            ->all();
    }

    public function fetch_specification_assignments()
    {
        try {
            $agent = auth()->guard('agent')->user();
            /** @var Agent $agent */

            // نفس أسلوب التحميل: حاويات المندوب مباشرة بدون اعتماد على Resource يعيد الاستعلام
            $containers = app(\App\Services\ContainerStageService::class)
                ->visibleContainers($agent->id, 0)
                ->with([
                    'booking.company',
                    'booking.factory',
                    'booking.yard',
                    'booking.shippingAgent',
                    'branch.factory',
                    'container',
                    'stages',
                ])
                ->orderByDesc('id')
                ->get();

            if ($containers->isEmpty()) {
                return $this->returnAllData([], __('alerts.success'));
            }

            $data = $containers
                ->groupBy(function (BookingContainer $container) {
                    $shippingId = $container->booking?->shipping_agent_id;
                    if ($shippingId) {
                        return 'sa_'.$shippingId;
                    }

                    return 'yard_'.($container->booking?->yard_id ?: 0);
                })
                ->map(function ($group) {
                    /** @var BookingContainer $first */
                    $first = $group->first();
                    $shippingId = $first->booking?->shipping_agent_id;
                    $title = $shippingId
                        ? ($first->booking?->shippingAgent?->title ?? 'غير محدد')
                        : ($first->booking?->yard?->title ?? 'غير محدد');

                    return [
                        'id' => $shippingId ?: ($first->booking?->yard_id ?: 0),
                        'title' => $title,
                        'bookings' => $group->groupBy('booking_id')->map(function ($bookingContainers) {
                            $booking = $bookingContainers->first()->booking;

                            return [
                                'id' => $booking?->id,
                                'booking_number' => $booking?->booking_number ?? '',
                                'booking_containers' => $bookingContainers->map(
                                    fn (BookingContainer $container) => (new \App\Http\Resources\Api\Agent\BookingContainerResource($container))->forStage(0)
                                )->values(),
                            ];
                        })->values(),
                    ];
                })
                ->values()
                ->all();

            return $this->returnAllData($data, __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    public function fetch_unloading_assignments()
    {
        try {

            $agent = auth()->guard('agent')->user();
            /** @var Agent $agent */

            return $this->returnAllData($this->stageAssignments($agent->id, 2, [ShipmentWorkflow::EXPORT]), __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }
    public function fetch_bookings(Request $request)
    {
        try {
            $word = $request->word;

            $perPage = (int) $request->get('per_page', 20);
            $page = (int) $request->get('page', 1);

            // Expense screens: every booking that has no invoice, whether or not this agent is assigned.
            $bookings = Booking::whereDoesntHave('invoice')
                ->when($word != null, function ($q) use ($word) {
                    $q->where(function ($search) use ($word) {
                        $search->where("booking_number", "LIKE", "%$word%")
                            ->orWhereHas("bookingContainers", fn ($containers) => $containers->where("container_no", "LIKE", "%$word%"));
                    });
                })
                ->orderBy("id", "desc")
                ->paginate($perPage, ['*'], 'page', $page);


            //return data
            $data = BookingResource::collection($bookings->items());
            $pagination = [
                'total' => $bookings->total(),
                'per_page' => $bookings->perPage(),
                'current_page' => $bookings->currentPage(),
                'total_pages' => $bookings->lastPage(),
            ];


            return response()->json([
                'status' => true,
                'errNum' => "0000",
                'message' => __('alerts.success'),
                'data' => $data,
                'pagination' => $pagination,
            ], 200);
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }
    public function fetch_booking_containers()
    {
        try {

            $perPage = (int) request()->get('per_page', 20);
            $page = (int) request()->get('page', 1);

            $word = trim((string) request()->get('word', ''));

            // Expense screens: containers of every booking that has no invoice, at any stage.
            $agent_booking_containers = \App\Models\BookingContainer::whereHas('booking', fn ($booking) => $booking->whereDoesntHave('invoice'))
                ->when($word !== '', function ($q) use ($word) {
                    $q->where(function ($search) use ($word) {
                        $search->where('container_no', 'LIKE', "%{$word}%")
                            ->orWhereHas('booking', fn ($b) => $b->where('booking_number', 'LIKE', "%{$word}%"));
                    });
                })
                ->with([
                    'booking.company',
                    'booking.employee',
                    'booking.factory',
                    'booking.yard',
                    'branch.factory',
                    'container',
                ])
                ->orderBy('id', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);

            //return data
            $data = SimpleBookingContainer2Resource::collection($agent_booking_containers->items());
            $pagination = [
                'total' => $agent_booking_containers->total(),
                'per_page' => $agent_booking_containers->perPage(),
                'current_page' => $agent_booking_containers->currentPage(),
                'total_pages' => $agent_booking_containers->lastPage(),
            ];


            return response()->json([
                'status' => true,
                'errNum' => "0000",
                'message' => __('alerts.success'),
                'data' => $data,
                'pagination' => $pagination,
            ], 200);
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    public function fetch_home_statistics()
    {
        try {

            $agent = auth()->guard('agent')->user();
            /** @var Agent $agent */
            $data = [];
            foreach (\App\Services\ContainerStageService::NAMES as $type => $name) {
                $query = app(\App\Services\ContainerStageService::class)->visibleContainers($agent->id, $type);
                $data[$name.'_assignments'] = [
                    'daily_'.$name.'_assignments_count' => (clone $query)->count(),
                    'finished_'.$name.'_assignments_count' => (clone $query)->where('status', '>=', $type + 1)->count(),
                ];
            }

            return $this->returnAllData($data, __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }
}
