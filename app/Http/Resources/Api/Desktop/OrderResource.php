<?php

namespace App\Http\Resources\Api\Desktop;

use App\Models\Invoice;
use App\Services\ReeferOrderService;
use App\Services\ShipmentWorkflow;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $invoice = $this->relationLoaded('invoice')
            ? $this->invoice
            : Invoice::where('booking_id', $this->id)->first();

        return [
            'id' => $this->id,
            'company_name' => $this->company?->name ?? '__',
            'signature_company' => $this->signature_company ?? '',
            'signature_company_id' => $this->signature_company_id ?? '',
            'signature_date' => $this->signature_date
                ? Carbon::parse($this->signature_date)->format('Y-m-d h:i a')
                : '',
            'factory_name' => $this->factory?->name ?? '__',
            'booking_number' => $invoice?->invoice_number ?? '',
            'taxed' => $this->company?->taxed ?? 0,
            'taxed_invoice' => $this->taxed_invoice,
            'type_of_action' => $this->type_of_action,
            'is_reefer' => (int) $this->type_of_action === ShipmentWorkflow::REEFER,
            'created_at' => Carbon::parse($this->created_at)->format('Y-m-d h:i a'),
            'submission_id' => $this->submission_id ?? '',
            'invoice_uuid' => $this->invoice_uuid ?? '',
            'invoice_status' => $this->invoice_status ?? '',
            'invoice_errors' => $this->invoice_errors ?? '',
            'is_submitted' => $this->invoice_status == 'Valid' ? 1 : 0,
            'invoice_link' => $this->is_submitted
                ? route('bookings.previewInvoicePDF', [$this->signature_company_id, $this->invoice_uuid])
                : '',
            'reefer_details' => $this->reeferDetailsPayload(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reeferDetailsPayload(): array
    {
        if ((int) $this->type_of_action !== ShipmentWorkflow::REEFER) {
            return [];
        }

        $reefer = app(ReeferOrderService::class);
        $rows = [];

        foreach ($this->bookingContainers ?? [] as $container) {
            $summary = $reefer->summary($container);

            $rows[] = [
                'container_id' => $container->id,
                'container_no' => $container->container_no ?? '',
                'driver_name' => $summary['driver_name'] ?? null,
                'car_number' => $summary['car_number'] ?? null,
                'trailer_number' => $summary['trailer_number'] ?? null,
                'foreign_trailer' => $summary['foreign_trailer'] ?? null,
                'loading_location' => $container->departure?->title
                    ?? $container->departure?->name
                    ?? null,
                'final_destination' => $container->loading?->title
                    ?? $container->loading?->name
                    ?? $summary['destination_country']
                    ?? null,
                'bol_number' => $summary['bol_number'] ?? null,
                'permit_number' => $summary['permit_number'] ?? null,
            ];
        }

        return $rows;
    }
}
