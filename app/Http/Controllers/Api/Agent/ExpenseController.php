<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Agent\GeneralExpenseRequest;
use App\Http\Requests\Api\Agent\ReservationExpenseRequest;
use App\Http\Resources\Api\Agent\ExpenseResource;
use App\Models\Agent;
use App\Traits\HandlesAgentImageUploads;
use App\Traits\ImagesTrait;
use App\Models\AgentExpense;
use App\Models\BookingContainer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\Image;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    use HandlesAgentImageUploads, ImagesTrait;

    private function expenseFailure(\Throwable $e)
    {
        if ($e instanceof \Illuminate\Validation\ValidationException) {
            return $this->returnError(422, $e->validator->errors()->first());
        }
        if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            return $this->returnError(404, 'Receipt not found');
        }
        return $this->returnError($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getStatusCode() : 500, $e->getMessage());
    }

    private function expenseImage(Request $request)
    {
        $stored = $this->storeAdminExpenseImage($request, 'image', false);
        if ($stored instanceof \Illuminate\Http\JsonResponse) {
            throw new \RuntimeException(json_decode($stored->getContent(), true)['message'] ?? 'Image upload failed');
        }
        return $stored;
    }

    private const EXTRA_IMAGES_FOLDER = 'agent_expenses';

    /**
     * Store the extra receipt images sent under the new `images` key (primary `image` is untouched).
     *
     * @return array<int, string> stored relative paths (empty when the key was not sent)
     */
    private function storeExtraExpenseImages(Request $request): array
    {
        $result = $this->imageUploadService()->resolveRequestImages($request, 'images', self::EXTRA_IMAGES_FOLDER);
        if (! $result['ok']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'images' => [$result['error'] ?? 'Image upload failed'],
            ]);
        }

        return $result['paths'];
    }

    /**
     * @param array<int, string> $paths
     */
    private function attachExtraExpenseImages(int $expenseId, array $paths): void
    {
        foreach ($paths as $path) {
            $this->attachStoredImage($path, $expenseId, AgentExpense::class);
        }
    }

    /**
     * @param array<int, string> $paths
     */
    private function discardExtraExpenseImages(array $paths): void
    {
        if ($paths !== []) {
            $this->imageUploadService()->deleteStoredPaths($paths, self::EXTRA_IMAGES_FOLDER);
        }
    }

    /**
     * Stable hash of every image sent under `images` (null when none) for the idempotency fingerprint.
     */
    private function extraImagesHash(Request $request): ?string
    {
        $hashes = [];
        $files = $request->file('images');
        if ($files instanceof \Illuminate\Http\UploadedFile) {
            $files = [$files];
        }
        foreach (is_array($files) ? $files : [] as $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile && $file->getRealPath()) {
                $hashes[] = hash_file('sha256', $file->getRealPath());
            }
        }
        $input = $request->input('images');
        foreach (is_array($input) ? $input : [] as $value) {
            if (is_string($value) && $value !== '') {
                $hashes[] = hash('sha256', $value);
            }
        }

        return $hashes === [] ? null : hash('sha256', implode('|', $hashes));
    }

    public function update_expense(Request $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) { return $response; }
        try {
            $data = $request->validate([
                'id' => 'required|integer|exists:agent_expenses,id',
                'version' => 'required|integer|min:1',
                'value' => 'required|numeric|min:0.01',
                'service_id' => 'sometimes|integer|exists:services,id',
                'notes' => 'sometimes|nullable|string',
                'image' => 'sometimes|image|max:10000',
                'images' => 'sometimes|nullable|array|max:20',
                'images.*' => ['nullable', new \App\Rules\UploadedImageOrBase64()],
            ]);
            $expense = AgentExpense::findOrFail($data['id']);
            foreach (['booking_container_id', 'type_id'] as $field) {
                abort_if($request->has($field) && (string) $request->$field !== (string) $expense->$field, 422, 'Receipt container and stage cannot be changed');
            }
            unset($data['id'], $data['version'], $data['image'], $data['images']);
            $extraPaths = $this->storeExtraExpenseImages($request);
            try {
                app(\App\Services\StageExpenseService::class)->change(
                    auth('agent')->id(), $expense->id, (int) $request->version, $data,
                    $request->hasFile('image') ? fn () => $this->expenseImage($request) : null
                );
                $this->attachExtraExpenseImages($expense->id, $extraPaths);
            } catch (\Throwable $e) {
                $this->discardExtraExpenseImages($extraPaths);
                throw $e;
            }
            return $this->returnAllData(new ExpenseResource($expense->fresh()), __('alerts.success'));
        } catch (\Throwable $e) { return $this->expenseFailure($e); }
    }

    public function delete_expense(Request $request)
    {
        try {
            $request->validate(['id' => 'required|integer|exists:agent_expenses,id', 'version' => 'required|integer|min:1']);
            app(\App\Services\StageExpenseService::class)->change(auth('agent')->id(), (int) $request->id, (int) $request->version, null);
            return $this->returnResponseSuccessMessage(__('alerts.success'), 200);
        } catch (\Throwable $e) { return $this->expenseFailure($e); }
    }

    public function review_expenses(Request $request)
    {
        return $this->returnError(403, 'مراجعة المصروفات متاحة من لوحة التحكم فقط');
    }

    public function open_bookings(Request $request)
    {
        try {
            $word = trim((string) $request->word);
            $bookings = \App\Models\Booking::whereDoesntHave('invoice')
                ->when($word !== '', fn ($q) => $q->where(fn ($search) => $search
                    ->where('booking_number', 'LIKE', "%$word%")
                    ->orWhereHas('bookingContainers', fn ($containers) => $containers->where('container_no', 'LIKE', "%$word%"))))
                ->orderBy('id', 'desc')
                ->select(['id', 'booking_number'])
                ->paginate((int) $request->get('per_page', 20), ['*'], 'page', (int) $request->get('page', 1));

            return response()->json([
                'status' => true,
                'errNum' => "0000",
                'message' => __('alerts.success'),
                'data' => $bookings->getCollection()->map(fn ($booking) => ['id' => $booking->id, 'booking_number' => $booking->booking_number])->values(),
                'pagination' => [
                    'total' => $bookings->total(),
                    'per_page' => $bookings->perPage(),
                    'current_page' => $bookings->currentPage(),
                    'total_pages' => $bookings->lastPage(),
                ],
            ], 200);
        } catch (\Exception $exception) {
            return $this->returnError(500, $exception->getMessage());
        }
    }

    public function fetch_financial_custody()
    {
        try {

            $agent = auth()->guard('agent')->user();

            $underReviewAmount = (float) AgentExpense::where('agent_id', $agent->id)
                ->whereNull('wallet_debited_at')
                ->whereNull('delivery_policy_id')
                ->sum('value');
            $confirmedSpentToday = (float) $agent->sended_financial_custodies()->whereDate('created_at', now())->sum('value')
                + (float) $agent->expenses()->whereNotNull('wallet_debited_at')->whereDate('wallet_debited_at', now())->sum('value');

            $total_financial_custody  = (int)$agent->total_wallet;
            $spented_financial_custody  = $agent->spented_financial_custody;
            // Spendable balance: wallet not yet reduced for pending holds.
            $remaining_financial_custody  = (int) round((float) $agent->wallet - $underReviewAmount);

            //reponse
            $data["total_financial_custody"] = $total_financial_custody;
            $data["spented_financial_custody"] = $spented_financial_custody;
            $data["remaining_financial_custody"] = $remaining_financial_custody;
            $data["under_review_amount"] = $underReviewAmount;
            $data["confirmed_spent_today"] = $confirmedSpentToday;


            return $this->returnAllData((object) $data, __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(401, $Exception->getMessage());
        }
    }
    public function make_general_expenses(GeneralExpenseRequest $request)
    {
        return $this->createExpense($request, 1);
    }

    public function make_reservation_expenses(ReservationExpenseRequest $request)
    {
        return $this->createExpense($request, 2);
    }

    private function createExpense(Request $request, int $type)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) { return $response; }
        try {
            $request->validate([
                'request_key' => 'required|string|max:80',
                'image' => 'sometimes|image|max:10000',
                'images' => 'sometimes|nullable|array|max:20',
                'images.*' => ['nullable', new \App\Rules\UploadedImageOrBase64()],
            ]);
            $data = $request->only(['value', 'service_id', 'notes', 'booking_container_id', 'type_id']);
            $data['type'] = $type;
            if ($request->filled('booking_container_id')) {
                $container = BookingContainer::findOrFail($request->booking_container_id);
                abort_if($request->filled('booking_id') && (int) $request->booking_id !== (int) $container->booking_id, 422, 'Container does not belong to booking');
                $data['booking_id'] = $container->booking_id;
            } elseif ($request->filled('booking_id')) {
                // إيصال على مستوى البوكينج: أي مندوب يسجّل على حجز من غير فاتورة، حتى لو مش متكلف عليه.
                $data['booking_id'] = (int) $request->booking_id;
            }
            $fingerprintData = $data;
            ksort($fingerprintData);
            $fingerprintData['image_hash'] = $request->hasFile('image') ? hash_file('sha256', $request->file('image')->getRealPath()) : null;
            // Only present when the new `images` key is used, so existing fingerprints stay unchanged.
            if (($imagesHash = $this->extraImagesHash($request)) !== null) {
                $fingerprintData['images_hash'] = $imagesHash;
            }
            $fingerprint = hash('sha256', json_encode($fingerprintData));
            $extraPaths = $this->storeExtraExpenseImages($request);
            try {
                $expense = app(\App\Services\StageExpenseService::class)->create(
                    auth('agent')->id(), $data, $request->request_key, $fingerprint,
                    fn () => $request->hasFile('image') ? $this->expenseImage($request) : null
                );
            } catch (\Throwable $e) {
                $this->discardExtraExpenseImages($extraPaths);
                throw $e;
            }
            if ($expense->wasRecentlyCreated) {
                $this->attachExtraExpenseImages($expense->id, $extraPaths);
                $this->saveLogActivity(auth('agent')->id(), Agent::class, $expense->id, AgentExpense::class, (int) $expense->type_id);
            } else {
                // Idempotent replay: the receipt already exists, drop the duplicate uploads.
                $this->discardExtraExpenseImages($extraPaths);
            }
            return $this->returnAllData(new ExpenseResource($expense), __('alerts.Expense saved successfully'));
        } catch (\Throwable $e) { return $this->expenseFailure($e); }
    }

    /**
     * حوالات واردة للمندوب (مين حوّل له) + الصادر اليوم لسياق بوليصة التوصيل.
     */
    private function agentScreenMoneyTransfers($agent, bool $deliveryPolicyOnly = false)
    {
        $incoming = $agent->financial_custodies()
            ->with('transferer')
            ->whereDate('created_at', now())
            ->when($deliveryPolicyOnly, fn ($q) => $q->whereNotNull('delivery_policy_id'))
            ->get();

        $outgoing = $agent->sended_financial_custodies()
            ->with('transferer')
            ->whereDoesntHave('delivery_policy.booking_containers.booking.invoice')
            ->whereDate('created_at', now())
            ->when($deliveryPolicyOnly, fn ($q) => $q->whereNotNull('delivery_policy_id'), fn ($q) => $q)
            ->get();

        return $incoming->concat($outgoing)->unique('id')->values();
    }

    public function fetch_all_expenses()
    {
        try {
            $type = request()->type;
            $agent = auth()->guard('agent')->user();
            $financial_custodies = collect();
            $expenses = collect();

            // إذا كان هناك booking_id، يجب أن يكون له الأولوية
            if (request()->booking_id) {
                $bookingId = request()->booking_id;

                $expensesQuery = $agent->expenses()->with('images')->visibleToAgent()
                    ->where(function ($query) use ($bookingId) {
                        // المصروفات التي لها booking_id مباشرة يساوي الحجز المطلوب
                        $query->where('booking_id', $bookingId)
                              // أو المصروفات التي لها booking_container_id مرتبط بالحجز المطلوب فقط
                              ->orWhereHas('bookingContainer', function ($q) use ($bookingId) {
                                  $q->where('booking_id', $bookingId);
                              });
                    })
                    // استبعاد المصروفات التي لها booking_id مختلف عن الحجز المطلوب
                    ->where(function ($query) use ($bookingId) {
                        $query->whereNull('booking_id')
                              ->orWhere('booking_id', $bookingId);
                    });

                // إذا كان هناك type، أضف فلتر type
                if ($type == 2) {
                    $expensesQuery->where("type", 2);
                }

                $expenses = $expensesQuery->get();
            } elseif ($type == 1) {
                $financial_custodies = $this->agentScreenMoneyTransfers($agent, true);
                $expenses = $agent->expenses()->with('images')->onAgentScreen()
                    ->where("delivery_policy_id", "!=", null)
                    ->get();
            } elseif ($type == 2) {
                $expenses = $agent->expenses()->with('images')->onAgentScreen()
                    ->where("type", 2)
                    ->get();
            } elseif (request()->delivery_policy_id) {
                $expenses = $agent->expenses()->with('images')->visibleToAgent()
                    ->where("delivery_policy_id", request()->delivery_policy_id)
                    ->get();
            } else {
                $financial_custodies = $this->agentScreenMoneyTransfers($agent);
                $expenses = $agent->expenses()->with('images')->onAgentScreen()->get();
            }

            $merged = $financial_custodies->concat($expenses);

            $ordered = $merged->sortBy('created_at')->values();
            $total = $ordered->count();
            $perPage = (int) request()->get('per_page', 20);
            $page = (int) request()->get('page', 1);
            $slice = $ordered->slice(($page - 1) * $perPage, $perPage)->values();

            $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
                $slice,
                $total,
                $perPage,
                $page
            );

            $data = ExpenseResource::collection($slice);
            $pagination = [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'total_pages' => $paginator->lastPage(),
            ];

            return response()->json([
                'status' => true,
                'errNum' => "0000",
                'message' => __('alerts.success'),
                'data' => $data,
                'pagination' => $pagination,
            ], 200);
        } catch (\Exception $exception) {
            return $this->returnError(401, $exception->getMessage());
        }
    }
    public function fetch_latest_expenses()
    {
        try {

            $agent = auth()->guard('agent')->user();

            // Under-review receipts stay until dashboard review (not only today's).
            $financial_custodies = $this->agentScreenMoneyTransfers($agent);
            $expenses = $agent->expenses()->with('images')->onAgentScreen()->get();

            // Merge the collections
            $merged = $financial_custodies->concat($expenses);

            // Prefer under-review receipts, then newest activity.
            $ordered = $merged->sortByDesc(function ($item) {
                $raw = method_exists($item, 'getRawOriginal') ? $item->getRawOriginal('created_at') : $item->created_at;
                $ts = $raw ? strtotime((string) $raw) : 0;
                $underReview = ! ($item instanceof \App\Models\MoneyTransfer)
                    && ! $item->admin_approval
                    && ! $item->booking_service_id;

                return ($underReview ? 1_000_000_000_000 : 0) + $ts;
            })->take(3)->values();

            $data = ExpenseResource::collection($ordered);

            return $this->returnAllData($data, __('alerts.success'));
        } catch (\Exception $Exception) {
            return $this->returnError(401, $Exception->getMessage());
        }
    }
}
