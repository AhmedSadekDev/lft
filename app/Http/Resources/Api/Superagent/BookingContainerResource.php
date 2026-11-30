<?php

namespace App\Http\Resources\Api\Superagent;

use App\Models\DailyBookingContainer;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingContainerResource extends JsonResource
{

    public function toArray($request)
    {
        // dd($this);
        $superagent_id = auth()->guard("superagent")->id();
//["superagent_id","=",$superagent_id]
        $is_today = DailyBookingContainer::where([["booking_container_status","=",$this->status],["booking_container_id","=",$this->id]])->whereDate("created_at",now())->first();
        return [
            'id'                => $this->id,
            'is_specification_done' => (int) $this->resource->isStageCompleted(0),
            'is_waiting_done' => (int) ((int) $this->superagent_specification_approved === 1
                || $this->resource->isStageCompleted(1)
                || $this->resource->isStageCompleted(2)),
            'is_loading_done' => (int) $this->resource->isStageCompleted(1),
            'is_unloading_done' => (int) $this->resource->isStageCompleted(2),
            'company_name' => $this->booking->company->name ?? "",
            'factory_name' => $this->factory_name,
            'container_type'    => $this->container?->type ?? "",
            'branch'            => $this->branch?->name ?? "",
            'sail_of_number'    => $this->sail_of_number,
            'container_number'  => $this->container_no,
            'arrival_date'      => $this->arrival_date,
            "booking_number" => $this->booking?->booking_number ?? "",
            "certificate_number" => $this->booking?->certificate_number ?? "",
            "container_size" => $this->container?->size ?? "",
            "shipping_agent" => $this->booking?->shipping_agent ?? "",
            'date'              => $this->created_at ?? "",
            // إضافات مطلوبة: بوليصة المكتب وتاريخ الخروج
            'office_policy'     => optional($this->delivery_policies->first()?->money_transfer)->value ?? "",
            'exit_date'         => $this->delivery_policies->first()->date ?? "",
            // ميناء التعتيق من بوليصة السيارة (يُسجَّل على الحاوية عند إنشاء البوليصة)
            'aging_id' => $this->aging_id,
            'aging_port' => $this->aging?->title ?? '',
            'departure' => $this->departure?->title ?? '',
            'loading' => $this->loading?->title ?? '',
            // زر «عرض البوليصة» جنب الإيصالات — null = المندوب لسه ما عملش بوليصة.
            'has_delivery_policy' => (int) $this->delivery_policies->isNotEmpty(),
            'delivery_policy_id' => $this->delivery_policies->first()?->id,
            'delivery_policy' => ($policy = $this->delivery_policies->first()) ? [
                'id' => $policy->id,
                'driver_name' => $policy->driver?->name ?? '',
                'car_number' => $policy->car?->car_number ?? '',
                'value' => $policy->money_transfer?->value ?? '',
                'custody_usd' => $policy->custody_usd !== null ? (float) $policy->custody_usd : null,
                'date' => $policy->date ?? '',
                'address' => $policy->address ?? '',
                'is_settled' => $policy->is_settled,
                'agent_id' => $policy->money_transfer?->transferer_id,
                'image' => $policy->image?->image ?? '',
            ] : null,
            "yard_title" => $this?->booking?->yard?->title ?? "",
            "yard_id" => $this?->booking?->yard?->id ?? "",
            "notes" => NoteResource::collection($this->notes),
            "is_today" => $is_today ? 1 : 0,
            "booking_id" => $this->booking_id ?? "",
            'responsible_agents' => AgentResource::collection($this->agents()->wherePivot('stage_type', $request->filled('type_id') ? (int) $request->type_id : app(\App\Services\ContainerStageService::class)->currentType($this->resource))->get()),
            'specification_latter' => optional($this->bookingPapers->where('type', 0)->last())->image->image ?? '',
            'container_image' => optional($this->bookingPapers->where('type', 1)->last())->image->image ?? '',
            'loading_answer' => optional($this->bookingPapers->where('type', 6)->last())->image->image ?? '',
            'container_with_sail_image' => optional($this->bookingPapers->where('type', 2)->last())->image->image ?? '',
            'unloading_image' => optional($this->bookingPapers->where('type', 3)->last())->image->image ?? '',
            'specification_images' => $this->paperImageUrls(0),
            'container_images' => $this->paperImageUrls(1),
            'container_with_sail_images' => $this->paperImageUrls(2),
            'car_images' => $this->paperImageUrls(3),
            // صادر برادات فقط: بيانات شيت البراد + المرحلة الحالية (null لباقي أنواع العمليات).
            'reefer_details' => \App\Services\ShipmentWorkflow::of($this->booking) === \App\Services\ShipmentWorkflow::REEFER
                ? app(\App\Services\ReeferOrderService::class)->appPayload($this->resource)
                : null,
        ];
    }
}
