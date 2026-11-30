<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Agent\DeliveryPolicyDetailsRequest;
use App\Http\Requests\Api\Agent\DeliveryPolicyRequest;
use App\Http\Resources\Api\Agent\CarExpenseResource;
use App\Http\Resources\Api\Agent\DeliveryPolicyDetailsResource;
use App\Http\Resources\Api\Agent\DeliveryPolicyResource;
use App\Http\Resources\Api\Agent\MoneyTransferResource;
use App\Models\Agent;
use App\Models\BookingContainer;
use App\Models\DeliveryPolicy;
use App\Models\CitiesAndRegions;
use App\Models\Image;
use App\Models\MoneyTransfer;
use App\Services\AgentImageUploadService;
use App\Services\CompanyTransportationPriceResolver;
use App\Services\ReeferTripTrackingService;
use App\Services\ShipmentWorkflow;
use App\Traits\HandlesAgentImageUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryPolicyController extends Controller
{
    use HandlesAgentImageUploads;

    private const IMAGE_FOLDER = 'delivery_policies';

    public function create_delivery_policy(DeliveryPolicyRequest $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) {
            return $response;
        }

        try {
            // dd($request->all());
            $agent = auth()->guard('agent')->user();

            $bookingContainer = BookingContainer::with('booking')->find($request->booking_container_ids[0]);

            if (! $bookingContainer) {
                return $this->returnError(422, __('validation.exists', ['attribute' => 'booking_container_ids']));
            }

            if ($bookingContainer->delivery_policies->count() > 0) {
                return $this->returnResponseSuccessMessage(__('This Container Alread Has Delivery Plicy'), 200);
            }

            $isReefer = $bookingContainer->booking
                && ShipmentWorkflow::of($bookingContainer->booking) === ShipmentWorkflow::REEFER;

            $officeCommission = $request->office_commission ?? 0;
            $actualDeduction = $request->value - $officeCommission; // المبلغ الفعلي المخصوم

            // التحقق من أن المحفظة تكفي للمبلغ الفعلي المخصوم
            if ($agent->wallet < $actualDeduction) {
                return $this->returnError(200, __('main.you dont have enougth money'));
            }

            $city = CitiesAndRegions::find($request->loading_id);
            
            DB::beginTransaction();

            //create delivery_policy
            $delivery_policy_data["car_id"] = $request->car_id;
            $delivery_policy_data["driver_id"] = $request->driver_id;
            $delivery_policy_data["date"] = $request->date;
            $delivery_policy_data["address"] = $city->address . " " . $city->city;
            $delivery_policy_data["office_commission"] = $officeCommission;
            // USD: optional record-only on reefer policies; never debits wallet / settlement.
            if ($isReefer && $request->filled('custody_usd')) {
                $delivery_policy_data['custody_usd'] = $request->custody_usd;
            }
            $delivery_policy = DeliveryPolicy::create($delivery_policy_data);

            $delivery_policy->booking_containers()->attach($request->booking_container_ids);

            if ($bookingContainer) {
                if ($request->filled("departure_id")) {
                    $bookingContainer->update([
                        'departure_id' => $request->departure_id
                    ]);
                }

                if ($request->filled("loading_id")) {
                    $bookingContainer->update([
                        'loading_id' => $request->loading_id
                    ]);
                }

                if ($request->filled("aging_id")) {
                    $bookingContainer->update([
                        'aging_id' => $request->aging_id
                    ]);
                }
            }

            // Price must be company-scoped (النساجون ≠ تشيك بوينت on the same route).
            $bookingContainer->refresh();
            app(CompanyTransportationPriceResolver::class)->applyToContainer($bookingContainer);

            // إنشاء معاملة العهدة للسائق (type 3)
            $data["value"] = $request->value;
            $data["type"] = 3;
            $data["transferer_type"] = "App\Models\Agent";
            $data["transferer_id"] = $agent->id;
            $data["transfered_type"] = "App\Models\Driver";
            $data["transfered_id"] = $request->driver_id;
            $data["delivery_policy_id"] = $delivery_policy->id;
            $data["date"] = $request->date ?? now();
            $data["address"] = $city->address . " " . $city->city;
            $moneyTransfer = MoneyTransfer::create($data);

            $this->saveLogActivity($agent->id, Agent::class, $moneyTransfer->id, MoneyTransfer::class);

            // إنشاء معاملة دخان المكتب (type 5) - إرجاع للمندوب
            if ($officeCommission > 0) {
                $commissionData["value"] = $officeCommission;
                $commissionData["type"] = 5; // نوع جديد: دخان المكتب
                $commissionData["transferer_type"] = "App\Models\Driver";
                $commissionData["transferer_id"] = $request->driver_id;
                $commissionData["transfered_type"] = "App\Models\Agent";
                $commissionData["transfered_id"] = $agent->id;
                $commissionData["delivery_policy_id"] = $delivery_policy->id;
                $commissionData["date"] = $request->date ?? now();
                $commissionData["address"] = $city->address . " " . $city->city;
                $officeCommissionTransfer = MoneyTransfer::create($commissionData);

                $this->saveLogActivity($agent->id, Agent::class, $officeCommissionTransfer->id, MoneyTransfer::class);
            }

            if ($request->hasFile('image') || $request->has('image')) {
                $stored = $this->storeMorphImageFromRequest(
                    $request,
                    'image',
                    self::IMAGE_FOLDER,
                    $delivery_policy->id,
                    DeliveryPolicy::class,
                    false
                );
                if ($stored instanceof \Illuminate\Http\JsonResponse) {
                    DB::rollBack();
                    return $stored;
                }
            }

            // Multi-image: extra images sent under the `images` key.
            $storedMany = $this->storeMorphImagesFromRequest($request, $delivery_policy->id, DeliveryPolicy::class, self::IMAGE_FOLDER);
            if ($storedMany instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();
                return $storedMany;
            }

            // خصم المبلغ الفعلي فقط (القيمة - دخان المكتب)
            $agent->update([
                'wallet' => $agent->wallet - $actualDeduction
            ]);

            // صرف وارد: بعد إنشاء البوليصة، لو الرقم والصورة موجودين → علّم التحميل مكتمل للمسؤول.
            foreach ($request->booking_container_ids as $containerId) {
                app(\App\Services\ContainerStageService::class)
                    ->completeInboundReleaseIfReady((int) $containerId, (int) $agent->id);
            }

            DB::commit();

            return $this->returnResponseSuccessMessage(__('alerts.success'), 200);
        } catch (\Exception $Exception) {
            DB::rollBack();
            return $this->returnError(500, $Exception->getMessage());
        }
    }
    public function fetch_delivery_policies()
    {
        try {

            $agent = auth()->guard('agent')->user();


            $perPage = (int) request()->get('per_page', 20);
            $page = (int) request()->get('page', 1);

            $delivery_policies = DeliveryPolicy::whereDoesntHave('booking_containers.booking.invoice')->with([
                'car',
                'driver',
                'money_transfer',
                'image',
                'images',
                'booking_containers' => function ($query) {
                    $query->with(['booking', 'branch']);
                }
            ])->whereHas("money_transfer", function ($q) use ($agent) {
                return $q->where("transferer_id", $agent->id);
            })
            ->orderBy('id', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

            $data = DeliveryPolicyResource::collection($delivery_policies->items());
            $pagination = [
                'total' => $delivery_policies->total(),
                'per_page' => $delivery_policies->perPage(),
                'current_page' => $delivery_policies->currentPage(),
                'total_pages' => $delivery_policies->lastPage(),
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
    public function delivery_policy_details(DeliveryPolicyDetailsRequest $request)
    {
        try {

            $agent = auth()->guard('agent')->user();

            $delivery_policy = DeliveryPolicy::whereId($request->delivery_policy_id)->first();


            $data = new DeliveryPolicyDetailsResource($delivery_policy);


            return $this->returnAllData($data, __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    public function delivery_policy_expenses(DeliveryPolicyDetailsRequest $request)
    {
        try {

            $agent = auth()->guard('agent')->user();

            $delivery_policy = DeliveryPolicy::whereId($request->delivery_policy_id)->first();

            $delivery_policy->load('car_expenses.images');
            $data["car_expenses"] = CarExpenseResource::collection($delivery_policy->car_expenses);
            $data["driver_dues"] = $delivery_policy->driver_dues;
            $data["money_transfer"] = new MoneyTransferResource($delivery_policy->money_transfer);
            $data["settled_money_transfer"] = $delivery_policy->settled_money_transfer ? new MoneyTransferResource($delivery_policy->settled_money_transfer) : null;


            return $this->returnAllData($data, __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }
    public function settle_delivery_policy(DeliveryPolicyDetailsRequest $request)
    {
        try {

            $agent = auth()->guard('agent')->user();

            $delivery_policy = DeliveryPolicy::whereId($request->delivery_policy_id)->first();

            if ($delivery_policy->is_settled == 1) {
                return $this->returnError(200, __('main.delivery_policy is settled'));
            }

            if ($delivery_policy->driver_dues < 0 && $agent->wallet < abs($delivery_policy->driver_dues)) {
                return $this->returnError(200, __('main.you dont have enougth money'));
            }



            $delivery_policy->update([
                "is_settled" => 1
            ]);
            //create MoneyTransfer

            $data["value"] = $delivery_policy->driver_dues;
            $data["type"] = 4;
            $data["transferer_type"] = "App\Models\Agent";
            $data["transfered_type"] = "App\Models\Driver";
            $data["transferer_id"] = $delivery_policy->driver_id;
            $data["transfered_id"] = $agent->id;
            $data["delivery_policy_id"] = $delivery_policy->id;
            $moneyTransfer = MoneyTransfer::create($data);

            $this->saveLogActivity($agent->id, Agent::class, $moneyTransfer->id, MoneyTransfer::class);

            if ($request->hasFile('image') || $request->has('image')) {
                $stored = $this->storeMorphImageFromRequest(
                    $request,
                    'image',
                    self::IMAGE_FOLDER,
                    $delivery_policy->id,
                    DeliveryPolicy::class,
                    false
                );
                if ($stored instanceof \Illuminate\Http\JsonResponse) {
                    return $stored;
                }
            }

            $storedMany = $this->storeMorphImagesFromRequest($request, $delivery_policy->id, DeliveryPolicy::class, self::IMAGE_FOLDER);
            if ($storedMany instanceof \Illuminate\Http\JsonResponse) {
                return $storedMany;
            }

            return $this->returnResponseSuccessMessage(__('alerts.success'), 200);
        } catch (\Exception $Exception) {
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    public function update_delivery_policy(Request $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) {
            return $response;
        }

        try {
            $request->validate([
                'id' => 'required|exists:delivery_policies,id',
                'value' => 'sometimes|numeric',
                'office_commission' => 'nullable|numeric|min:0',
                'custody_usd' => 'sometimes|nullable|numeric|min:0',
                'car_id'  => 'sometimes|exists:cars,id',
                'driver_id'  => 'sometimes|exists:drivers,id',
                'booking_container_ids' => 'sometimes|array',
                'booking_container_ids.*' => 'exists:booking_containers,id',
                'departure_id' => 'sometimes|exists:cities_and_regions,id',
                'loading_id' => 'sometimes|exists:cities_and_regions,id',
                'aging_id' => 'sometimes|exists:cities_and_regions,id',
                'date' => 'sometimes|date',
                'image' => 'sometimes',
                'images' => 'sometimes|nullable|array|max:20',
                'images.*' => ['nullable', new \App\Rules\UploadedImageOrBase64(10000, true)],
            ]);

            $agent = auth()->guard('agent')->user();
            $delivery_policy = DeliveryPolicy::with(['money_transfer', 'booking_containers.booking'])->findOrFail($request->id);

            if ($delivery_policy->is_settled == 1) {
                return $this->returnError(200, __('main.delivery_policy is settled'));
            }

            if (($delivery_policy->money_transfer?->transferer_id) !== $agent->id) {
                return $this->returnError(403, __('main.not_allowed'));
            }

            $isReefer = app(ReeferTripTrackingService::class)->policyIsReefer($delivery_policy);
            // Non-reefer: ignore custody_usd from agent app (optional field, never required).

            $oldValue = (float) ($delivery_policy->money_transfer?->value ?? 0);
            $oldCommission = (float) ($delivery_policy->office_commission ?? 0);
            $oldActualDeduction = $oldValue - $oldCommission; // المبلغ القديم المخصوم فعلياً

            $newValue = $request->has('value') ? (float) $request->value : $oldValue;
            $newCommission = $request->has('office_commission') ? (float) $request->office_commission : $oldCommission;
            $newActualDeduction = $newValue - $newCommission; // المبلغ الجديد المخصوم فعلياً

            $actualDiff = $newActualDeduction - $oldActualDeduction; // الفرق الفعلي

            if ($actualDiff > 0 && $agent->wallet < $actualDiff) {
                return $this->returnError(200, __('main.you dont have enougth money'));
            }

            DB::beginTransaction();

            if ($request->filled('loading_id')) {
                $city = CitiesAndRegions::find($request->loading_id);
                if ($city) {
                    $delivery_policy->address = $city->address . ' ' . $city->city;
                }
            }

            if ($request->filled('car_id')) {
                $delivery_policy->car_id = $request->car_id;
            }
            if ($request->filled('driver_id')) {
                $delivery_policy->driver_id = $request->driver_id;
            }
            if ($request->filled('date')) {
                $delivery_policy->date = $request->date;
            }
            if ($request->has('office_commission')) {
                $delivery_policy->office_commission = $newCommission;
            }
            // USD record-only: update field without wallet / MoneyTransfer side effects.
            // Only overwrite when a value is actually sent. The app re-sends the policy when the
            // container is assigned to a car; an empty/null custody_usd must not wipe the USD custody
            // (send 0 explicitly to zero it).
            if ($isReefer && $request->filled('custody_usd')) {
                $delivery_policy->custody_usd = $request->input('custody_usd');
            }
            $delivery_policy->save();

            if ($request->filled('booking_container_ids')) {
                $delivery_policy->booking_containers()->sync($request->booking_container_ids);
            }

            // Keep container route + company-scoped price in sync when cities change.
            if ($request->filled('departure_id') || $request->filled('loading_id') || $request->filled('aging_id')) {
                $routeContainer = $delivery_policy->booking_containers()->with('booking')->first();
                if ($routeContainer) {
                    $routePatch = array_filter([
                        'departure_id' => $request->input('departure_id'),
                        'loading_id' => $request->input('loading_id'),
                        'aging_id' => $request->input('aging_id'),
                    ], fn ($v) => $v !== null);
                    if ($routePatch !== []) {
                        $routeContainer->update($routePatch);
                        $routeContainer->refresh();
                        app(CompanyTransportationPriceResolver::class)->applyToContainer($routeContainer);
                    }
                }
            }

            // تحديث معاملة العهدة (type 3)
            if ($delivery_policy->money_transfer) {
                $delivery_policy->money_transfer->update([
                    'value' => $newValue,
                    'transfered_id' => $request->input('driver_id', $delivery_policy->money_transfer->transfered_id),
                ]);
            }

            // تحديث أو إنشاء معاملة دخان المكتب (type 5)
            $officeCommissionTransfer = MoneyTransfer::where('delivery_policy_id', $delivery_policy->id)
                ->where('type', 5)
                ->first();

            if ($newCommission > 0) {
                if ($officeCommissionTransfer) {
                    $officeCommissionTransfer->update(['value' => $newCommission]);
                } else {
                    // إنشاء معاملة دخان المكتب إذا لم تكن موجودة
                    $commissionData["value"] = $newCommission;
                    $commissionData["type"] = 5;
                    $commissionData["transferer_type"] = "App\Models\Driver";
                    $commissionData["transferer_id"] = $delivery_policy->driver_id;
                    $commissionData["transfered_type"] = "App\Models\Agent";
                    $commissionData["transfered_id"] = $agent->id;
                    $commissionData["delivery_policy_id"] = $delivery_policy->id;
                    $commissionData["date"] = $delivery_policy->date ?? now();
                    $commissionData["address"] = $delivery_policy->address;
                    MoneyTransfer::create($commissionData);
                }
            } elseif ($officeCommissionTransfer && $newCommission == 0) {
                // حذف معاملة دخان المكتب إذا أصبحت صفر
                $officeCommissionTransfer->delete();
            }

            // تحديث محفظة المندوب بناءً على الفرق الفعلي
            if ($actualDiff !== 0.0) {
                $agent->update(['wallet' => $agent->wallet - $actualDiff]);
            }

            if ($request->hasFile('image') || $request->has('image')) {
                $upload = $this->resolveAgentImageUpload(
                    $request,
                    'image',
                    self::IMAGE_FOLDER,
                    AgentImageUploadService::STORAGE_DISK,
                    false
                );

                if ($upload instanceof \Illuminate\Http\JsonResponse) {
                    DB::rollBack();
                    return $upload;
                }

                if (! $upload['skipped'] && ! empty($upload['path'])) {
                    if ($delivery_policy->image) {
                        $delivery_policy->image->update(['image' => $upload['path']]);
                    } else {
                        $this->attachStoredImage($upload['path'], $delivery_policy->id, DeliveryPolicy::class);
                    }
                }
            }

            // Multi-image: extra images sent under the `images` key are appended.
            $storedMany = $this->storeMorphImagesFromRequest($request, $delivery_policy->id, DeliveryPolicy::class, self::IMAGE_FOLDER);
            if ($storedMany instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();
                return $storedMany;
            }

            DB::commit();

            return $this->returnResponseSuccessMessage(__('alerts.success'), 200);
        } catch (\Exception $Exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            return $this->returnError(500, $Exception->getMessage());
        }
    }

    public function delete_delivery_policy(Request $request)
    {
        try {
            $request->validate([
                'id' => 'required|exists:delivery_policies,id',
            ]);

            $agent = auth()->guard('agent')->user();
            $delivery_policy = DeliveryPolicy::findOrFail($request->id);

            if ($delivery_policy->is_settled == 1) {
                return $this->returnError(200, __('main.delivery_policy is settled'));
            }

            if (($delivery_policy->money_transfer?->transferer_id) !== $agent->id) {
                return $this->returnError(403, __('main.not_allowed'));
            }

            DB::beginTransaction();

            // حساب المبلغ الذي يجب إرجاعه (القيمة - دخان المكتب)
            $valueToRefund = (float) ($delivery_policy->money_transfer?->value ?? 0);
            $officeCommission = (float) ($delivery_policy->office_commission ?? 0);
            $actualRefund = $valueToRefund - $officeCommission; // المبلغ الفعلي الذي تم خصمه

            if ($actualRefund > 0) {
                $agent->update(['wallet' => $agent->wallet + $actualRefund]);
            }

            if ($delivery_policy->image) {
                $delivery_policy->image()->delete();
            }

            $delivery_policy->booking_containers()->detach();

            // حذف معاملة العهدة (type 3)
            if ($delivery_policy->money_transfer) {
                $delivery_policy->money_transfer()->delete();
            }

            // حذف معاملة دخان المكتب (type 5) إن وجدت
            MoneyTransfer::where('delivery_policy_id', $delivery_policy->id)
                ->where('type', 5)
                ->delete();

            $delivery_policy->delete();

            DB::commit();

            return $this->returnResponseSuccessMessage(__('alerts.success'), 200);
        } catch (\Exception $Exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            return $this->returnError(500, $Exception->getMessage());
        }
    }
}
