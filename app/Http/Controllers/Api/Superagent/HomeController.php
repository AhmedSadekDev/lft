<?php

namespace App\Http\Controllers\Api\Superagent;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Agent\YardResource;
use App\Http\Resources\Api\Superagent\ShippingAgentResource;
use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\shippingAgent;
use App\Models\Yard;
use App\Services\ContainerStageService;
use App\Services\ShipmentWorkflow;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    /**
     * Super home dashboard: stage cards (تخصيص / تحميل / تعتيق) + active yards.
     *
     * GET /api/superagent/fetch_home
     */
    public function fetch_home()
    {
        try {
            $data = [
                'specification' => $this->stageStats(0),
                'loading' => $this->stageStats(1),
                'unloading' => $this->stageStats(2),
            ];

            $activeYards = Yard::query()
                ->withActiveYardContainersCount()
                ->havingRaw('active_containers_count > 0')
                ->orderBy('title')
                ->get();

            $data['active_yards_count'] = $activeYards->count();
            $data['active_yards'] = YardResource::collection($activeYards);

            $shippingAgentIds = Booking::withoutInvoice()
                ->tap(fn ($q) => \App\Services\ShipmentWorkflow::constrainMobileBookings($q))
                ->whereHas('shippingAgent', function ($q) {
                    $q->whereHas('bookingContainers', function ($qc) {
                        $qc->whereIn('status', [0, 1]);
                    });
                })
                ->orderByDesc('id')
                ->pluck('shipping_agent_id')
                ->unique()
                ->filter()
                ->values()
                ->all();

            $data['shipping_agents'] = ShippingAgentResource::collection(
                shippingAgent::whereIn('id', $shippingAgentIds)->get()
            );

            return $this->returnAllData($data, __('alerts.success'));
        } catch (\Exception $ex) {
            return $this->returnError(500, $ex->getMessage());
        }
    }

    /**
     * @return array{daily: int, assigned: int, finished: int, completed: int, percent: int}
     */
    private function stageStats(int $status): array
    {
        $name = ContainerStageService::NAMES[$status];

        // Same containers as the matching stage list in the superagent app.
        $containers = BookingContainer::query()->withoutInvoicedBooking();
        ShipmentWorkflow::constrainContainers($containers, $name);

        $assignment = app(ContainerStageService::class)->forAssignmentStage(
            DB::table('booking_container_agents')
                ->selectRaw('1')
                ->whereColumn('booking_container_agents.booking_container_id', 'booking_containers.id'),
            $status
        );

        // Same completion rule as BookingContainer::isStageCompleted().
        $totals = $containers->toBase()
            ->selectRaw('COUNT(*) AS daily')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN EXISTS ('.$assignment->toSql().') THEN 1 ELSE 0 END), 0) AS assigned',
                $assignment->getBindings()
            )
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN booking_containers.{$name}_completed_at IS NOT NULL"
                .' OR booking_containers.status >= ?'
                ." OR booking_containers.superagent_{$name}_approved = 1"
                .' THEN 1 ELSE 0 END), 0) AS finished',
                [$status + 1]
            )
            ->first();

        $daily = (int) ($totals->daily ?? 0);
        $assigned = (int) ($totals->assigned ?? 0);
        $finished = (int) ($totals->finished ?? 0);

        return [
            'daily' => $daily,
            'assigned' => $assigned,
            'finished' => $finished,
            'completed' => $finished, // alias for UI: المكتمل
            'percent' => $daily > 0 ? (int) round(($finished / $daily) * 100) : 0,
        ];
    }
}
