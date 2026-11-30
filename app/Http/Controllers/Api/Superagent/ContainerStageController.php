<?php

namespace App\Http\Controllers\Api\Superagent;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Agent\ExpenseResource;
use App\Models\AgentExpense;
use App\Models\BookingContainer;
use App\Models\BookingContainerStage;
use App\Models\DeliveryPolicy;
use App\Services\ContainerStageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContainerStageController extends Controller
{
    public function pending(Request $request)
    {
        $data = $request->validate(['type_id' => 'required|integer|in:1,2']);
        $type = (int) $data['type_id'];
        $containers = BookingContainer::query()
            ->select(['booking_containers.id', 'booking_containers.booking_id', 'booking_containers.container_no'])
            ->withoutInvoicedBooking()
            ->when($type === 1, fn ($q) => $q->where('superagent_specification_approved', 1)
                ->where(fn ($q) => $q->where('is_in_loading', 1)->orWhere('superagent_loading_approved', 1)))
            ->when($type === 2, fn ($q) => $q->where('superagent_loading_approved', 1))
            ->whereHas('agents', fn ($q) => $q->where('booking_container_agents.stage_type', $type))
            ->whereDoesntHave('stages', fn ($q) => $q->where('type_id', $type)->whereNotNull('receipts_closed_at'))
            ->with(['agents' => fn ($q) => $q
                ->where('booking_container_agents.stage_type', $type)
                ->select('agents.id')])
            ->addSelect([
                'receipts_version_sub' => BookingContainerStage::query()
                    ->select('version')
                    ->whereColumn('booking_container_id', 'booking_containers.id')
                    ->where('type_id', $type)
                    ->limit(1),
                'delivery_policy_id_sub' => DB::table('delivery_policy_containers')
                    ->select('delivery_policy_id')
                    ->whereColumn('booking_container_id', 'booking_containers.id')
                    ->orderByDesc('delivery_policy_id')
                    ->limit(1),
            ])
            ->orderBy('booking_containers.id')
            ->paginate(50);
        $containers->getCollection()->transform(fn ($container) => [
            'booking_container_id' => $container->id,
            'booking_id' => $container->booking_id,
            'container_number' => $container->container_no,
            'type_id' => $type,
            'agent_ids' => $container->agents->pluck('id')->unique()->values(),
            'receipts_version' => (int) ($container->receipts_version_sub ?? 1),
            'has_delivery_policy' => (int) ((int) ($container->delivery_policy_id_sub ?? 0) > 0),
            'delivery_policy_id' => $container->delivery_policy_id_sub ? (int) $container->delivery_policy_id_sub : null,
        ]);

        $pagination = [
            'total' => $containers->total(),
            'per_page' => $containers->perPage(),
            'current_page' => $containers->currentPage(),
            'total_pages' => $containers->lastPage(),
        ];

        return response()->json([
            'status' => true,
            'errNum' => "0000",
            'message' => __('alerts.success'),
            'data' => [
                'data' => $containers->items(),
                'current_page' => $containers->currentPage(),
                'per_page' => $containers->perPage(),
                'total' => $containers->total(),
                'last_page' => $containers->lastPage(),
                'pagination' => $pagination,
            ],
            'pagination' => $pagination,
        ], 200);
    }

    public function receipts(Request $request, ContainerStageService $service)
    {
        $data = $request->validate(['booking_container_id' => 'required|integer|exists:booking_containers,id', 'type_id' => 'required|integer|in:0,1,2']);

        return DB::transaction(function () use ($data, $service) {
            // Read path: lock only the stage row inside receipts(); no container-wide lock.
            $container = BookingContainer::findOrFail($data['booking_container_id']);
            $stage = $service->receipts($container, (int) $data['type_id']);
            $expenses = AgentExpense::query()
                ->with([
                    'service.serviceCategory',
                    'booking:id,booking_number',
                    'bookingContainer:id,booking_id',
                    'bookingContainer.booking:id,booking_number',
                ])
                ->where('booking_container_id', $container->id)
                ->where('type_id', $data['type_id'])
                ->get();
            AgentExpense::loadExtraImages($expenses);

            // Avoid pivot withTimestamps() (legacy DBs / test schemas may lack pivot timestamps).
            $policy = DeliveryPolicy::query()
                ->whereHas('booking_containers', fn ($q) => $q->where('booking_containers.id', $container->id))
                ->with(['driver', 'car', 'money_transfer', 'image', 'images'])
                ->orderByDesc('id')
                ->first();

            return $this->returnAllData([
                'booking_container_id' => $container->id,
                'type_id' => (int) $data['type_id'],
                'receipts_version' => $stage->version,
                'receipts_closed_at' => $stage->receipts_closed_at,
                'receipts_closed_by' => $stage->receipts_closed_by,
                'expenses' => ExpenseResource::collection($expenses)->resolve(),
                // جنب «عرض الإيصالات»: المدير يراجع بوليصة التحميل قبل التأكيد.
                'has_delivery_policy' => (int) ($policy !== null),
                'delivery_policy_id' => $policy?->id,
                'delivery_policy' => $policy ? [
                    'id' => $policy->id,
                    'driver_name' => $policy->driver?->name ?? '',
                    'car_number' => $policy->car?->car_number ?? '',
                    'value' => $policy->money_transfer?->value ?? '',
                    'date' => $policy->date ?? '',
                    'address' => $policy->address ?? '',
                    'is_settled' => $policy->is_settled,
                    'image' => $policy->image?->image ?? '',
                    'images' => $policy->images->pluck('image')->filter()->values()->toArray(),
                ] : null,
            ], __('alerts.success'));
        });
    }

    public function close(Request $request, ContainerStageService $service)
    {
        $data = $request->validate([
            'booking_container_id' => 'required|integer|exists:booking_containers,id',
            'type_id' => 'required|integer|in:0,1,2',
            'receipts_version' => 'required|integer|min:1',
        ]);
        $stage = $service->closeReceipts((int) $data['booking_container_id'], (int) $data['type_id'], auth('superagent')->id(), (int) $data['receipts_version']);

        return $this->returnAllData($stage, __('alerts.success'));
    }
}
