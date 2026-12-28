<?php

namespace App\Http\Controllers\Admin\Booking;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BookingContainerRequest;
use App\Support\InvoiceCurrency;
use App\Mappers\BookingContainerStatusMapper;
use App\Models\Booking;
use App\Models\CitiesAndRegions;
use App\Models\Factory;
use App\Models\BookingContainer;
use App\Models\Invoice;
use App\Models\BookingContainerAgent;
use App\Models\Container;
use App\Models\DailyBookingContainer;
use App\Models\Yard;
use Illuminate\Support\Facades\DB;

class BookingContainerController extends Controller
{

    public function getCreateFormInputs(Booking $booking): array
    {
        // saving the caller page, as this page can be called from different sources
        $referer = request()->server('HTTP_REFERER');
        session(['booking_containers_edit_referrer' => $referer]);

        // قائمة أسعار النقل للشركة (مجمّعة حسب نوع الحاوية) — بنية ثابتة لـ JSON/JS
        $company_prices = [];
        if ($booking->company) {
            $company_prices = $booking->company
                ->transportations()
                ->select(
                    'container_id',
                    'departure_id',
                    'aging_id',
                    'loading_id',
                    'price'
                )
                ->get()
                ->groupBy('container_id')
                ->map(fn ($rows) => $rows->map(fn ($row) => [
                    'departure_id' => $row->departure_id,
                    'loading_id' => $row->loading_id,
                    'aging_id' => $row->aging_id,
                    'price' => $row->price,
                ])->values())
                ->toArray();
        }

        $factoriesQuery = Factory::whereHas('branches')->with('branches');
        if ($booking->factory_id) {
            $factoriesQuery->whereKey($booking->factory_id);
        }
        $factories = $factoriesQuery->get();

        $factory_branches = [];
        foreach ($factories as $factory)
            foreach ($factory->branches as $branch)
                $factory_branches[$factory->id][$branch->id] = $branch->name;

        return [
            'booking' => $booking,
            'factories' => $factories->pluck('name', 'id'),
            'factory_branches' => $factory_branches,
            'cities_and_regions' => CitiesAndRegions::pluck('title', 'id'),
            'company_prices' => $company_prices,
            'container_types' => Container::all()->pluck('full_name', 'id'),
            'available_statuses' => BookingContainerStatusMapper::getAll('ar'),
            'yards' => \Illuminate\Support\Facades\Schema::hasTable('yards') ? \App\Services\ReferenceDataService::getYardsPluck() : collect([])
        ];
    }

    public function create(Booking $booking)
    {
        $formInputs = $this->getCreateFormInputs($booking);
        $inputs = array_merge(
            $formInputs,
            [
                'method'    => 'POST',
                'action'    => route(
                    'booking-containers.store',
                    ['booking' => $booking->id]
                ),
                'branches' => $booking->factory_id
                    ? ($formInputs['factory_branches'][$booking->factory_id] ?? [])
                    : [],
            ]
        );

        return view(
            'admin.bookings.booking-containers.create',
            $inputs
        );
    }
    public function store(
    BookingContainerRequest $request,
    Booking $booking
    ) {
        try {
            // Begin transaction if needed
            DB::beginTransaction();

            // Get validated data and exclude factory_id (not stored in booking_containers table)
            $validatedData = $request->validated();
            unset($validatedData['factory_id']);

            $money = InvoiceCurrency::normalizeLine($request->only(['currency', 'price', 'exchange_rate']));
            $validatedData = array_merge($validatedData, $money);

            // Insert booking container record
            $op = BookingContainer::create(
                array_merge(
                    $validatedData,
                    ['booking_id' => $booking->id]
                )
            );
            // Fill from company Excel tariff only when the form left price empty.
            if ((float) ($op->price ?? 0) <= 0 && (float) ($op->foreign_amount ?? 0) <= 0) {
                app(\App\Services\CompanyTransportationPriceResolver::class)->applyToContainer($op);
            }

            // Clearance: dashboard-only — skip app stages and wait for invoice.
            \App\Services\ShipmentWorkflow::markClearanceReadyForInvoice($booking->fresh());

            Invoice::refreshUsdAmountForBooking($booking->fresh());

            // Commit the transaction
            DB::commit();

            // Handling Redirection
            $referer = session('booking_containers_edit_referrer')
                ?? route('bookings.show', ['booking' => $booking->id]);
            session()->forget('booking_containers_edit_referrer');

            return redirect($referer)->with(['success' => __('alerts.updated_successfully')]);
        } catch (\Throwable $th) {
            // Roll back the transaction in case of an error
            DB::rollBack();

            // Log only the message and stack trace to avoid serialization issues
            \Illuminate\Support\Facades\Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);

            // Redirect back with the error message
            return redirect()->back()->with(['error' => $th->getMessage()]);
        }
    }

    public function edit(
        BookingContainer $booking_container
    ) {
        $booking = $booking_container->booking;
        $booking_container->factory_id = $booking?->factory_id ?? $booking_container->branch?->factory_id;
        $formInputs = $this->getCreateFormInputs($booking);
        $inputs = array_merge(
            $formInputs,
            [
                'branches' => $booking_container->factory_id
                    ? ($formInputs['factory_branches'][$booking_container->factory_id] ?? [])
                    : ($booking_container->branch?->factory?->branches->pluck('name', 'id')->toArray() ?? []),
                'booking_container' => $booking_container,
                'method'    => 'PUT',
                'action'    => route(
                    'booking-containers.update',
                    ['booking_container' => $booking_container->id]
                )
            ]
        );

        return view(
            'admin.bookings.booking-containers.edit',
            $inputs
        );
    }

    public function update(
        BookingContainerRequest $request,
        BookingContainer $booking_container
    ) {

        DB::beginTransaction();
        try {
            // Get validated data and exclude factory_id (not stored in booking_containers table)
            $validatedData = $request->validated();
            unset($validatedData['factory_id']);

            $money = InvoiceCurrency::normalizeLine($request->only(['currency', 'price', 'exchange_rate']));
            $validatedData = array_merge($validatedData, $money);

            $booking_container = BookingContainer::lockForUpdate()->findOrFail($booking_container->id);
            $targetStatus = isset($validatedData['status']) ? (int) $validatedData['status'] : (int) $booking_container->status;
            if ($targetStatus < (int) $booking_container->status) {
                app(\App\Services\ContainerStageService::class)->rewind($booking_container->id, $targetStatus);
                $booking_container->refresh();
            }
            unset($validatedData['status'], $validatedData['superagent_specification_approved'], $validatedData['superagent_loading_approved'], $validatedData['superagent_unloading_approved']);
            $oldStatus = (int) $booking_container->status;
            $booking_container->update($validatedData);
            $stages = app(\App\Services\ContainerStageService::class);
            if ($targetStatus > $oldStatus && \App\Services\ShipmentWorkflow::isDashboardOnlyBooking($booking_container->booking)) {
                // Clearance has no app stages: moving it forward closes the container.
                $booking_container->update(\App\Services\ShipmentWorkflow::finishedContainerValues());
            } else {
                for ($type = $oldStatus; $type < $targetStatus; $type++) {
                    // Approving the last stage of a short path already closes the later slots.
                    if ((int) $booking_container->refresh()->status > $type) {
                        continue;
                    }
                    // An admin moving past التحميل on a path with الانتظار moves it to loading first.
                    if ($type === 1 && ! $booking_container->is_in_loading && ! $booking_container->superagent_loading_approved
                        && \App\Services\ShipmentWorkflow::hasWaiting($stages->workflow($booking_container))) {
                        $stages->moveToLoading([$booking_container->id], true);
                    }
                    $stages->approve($booking_container->id, $type, null, true);
                }
            }
            $booking_container->refresh();
            // Fill from company Excel tariff only when price is still empty after save.
            if ((float) ($booking_container->price ?? 0) <= 0 && (float) ($booking_container->foreign_amount ?? 0) <= 0) {
                app(\App\Services\CompanyTransportationPriceResolver::class)->applyToContainer($booking_container);
            }

            Invoice::refreshUsdAmountForBooking($booking_container->booking()->first() ?? $booking_container->booking);

            DB::commit();

            // Handling Redirection
            $referer = session('booking_containers_edit_referrer')
                ?? route('bookings.show', ['booking' => $booking_container->booking->id]);
            session()->forget('booking_containers_edit_referrer');

            return redirect($referer)->with(['success' => __('alerts.updated_successfully')]);
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($th instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return redirect()->back()->withInput()->with(['error' => $th->getMessage()]);
            }
            \Illuminate\Support\Facades\Log::error($th);
            return redirect()->back()->withInput()->with(['error' => __('alerts.error_occurred')]);
        }

    }

    public function returnToPreviousStage(\Illuminate\Http\Request $request, BookingContainer $booking_container)
    {
        $data = $request->validate(['expected_status' => ['required', 'integer', 'between:1,3']]);
        app(\App\Services\ContainerStageService::class)->returnToPreviousStage(
            $booking_container->id,
            (int) $data['expected_status']
        );

        return response()->json(['message' => __('container_stages.returned')]);
    }

    public function destroy(BookingContainer $booking_container)
    {
        $booking_container->delete();
        return response()->json([
            'status' => true,
            'message' => __('alerts.added_successfully')
        ], 200);
    }
}
