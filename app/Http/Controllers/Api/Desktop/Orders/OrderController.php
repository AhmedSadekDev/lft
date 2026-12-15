<?php
namespace App\Http\Controllers\Api\Desktop\Orders;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Desktop\OrderResource;
use App\Models\Booking;
use App\Models\CompanyFatoorah;
use App\Services\DesktopEtaInvoiceBuilder;
use App\Services\EInvoiceService;
use App\Services\ReeferOrderService;
use App\Support\EtaInvoiceType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderController extends Controller
{
    protected $eInvoiceService;

    public function __construct(EInvoiceService $eInvoiceService)
    {
        $this->eInvoiceService = $eInvoiceService;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function logEta(string $step, array $context = [], string $level = 'info'): void
    {
        $payload = array_merge([
            'step' => $step,
            'controller' => self::class,
            'method' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? null,
            'timestamp' => now()->toIso8601String(),
        ], $context);

        Log::channel('desktop_eta')->{$level}("[Desktop-ETA] {$step}", $payload);
    }

    public function all(Request $request)
    {
        $this->logEta('all.start', [
            'search' => $request->search,
            'limit' => $request->limit,
            'page' => $request->page,
            'query' => $request->query(),
        ]);

        try {
            $bookings = Booking::query()->with([
                'company',
                'factory',
                'invoice',
                'bookingContainers.departure',
                'bookingContainers.loading',
                'bookingContainers.delivery_policies.driver',
                'bookingContainers.delivery_policies.car',
            ]);

            if (ReeferOrderService::detailsTableReady()) {
                $bookings->with('bookingContainers.reeferDetail');
            }

            if ($request->filled('search')) {
                $search = $request->search;
                $bookings->where(function ($q) use ($search) {
                    $q->whereHas('bookingContainers', function ($container) use ($search) {
                        $container->where('container_no', 'like', '%' . $search . '%');
                    })
                    ->orWhere('employee_name', 'like', '%' . $search . '%')
                    ->orWhereHas('invoice', function ($invoice) use ($search) {
                        $invoice->where('invoice_number', 'like', '%' . $search . '%');
                    });
                });
            }

            $bookings = OrderResource::collection(
                $bookings->orderBy('is_submitted', 'ASC')->paginate($request->limit)
            );

            $pagination = [
                'total' => $bookings->total(),
                'per_page' => $bookings->perPage(),
                'current_page' => $bookings->currentPage(),
                'total_pages' => $bookings->lastPage(),
            ];

            $this->logEta('all.success', [
                'total' => $pagination['total'],
                'current_page' => $pagination['current_page'],
                'per_page' => $pagination['per_page'],
            ]);

            return $this->returnData('data', ['orders' => $bookings, 'pagination' => $pagination], 'تم استرجاع الداتا');
        } catch (Throwable $e) {
            $this->logEta('all.error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ], 'error');

            throw $e;
        }
    }

    public function invoices(Request $request)
    {
        $this->logEta('invoices.start', [
            'company_id' => $request->company_id,
            'order_ids_raw' => $request->order_ids,
            'invoice_type' => $request->invoice_type,
            'request' => $request->except(['password']),
        ]);

        try {
            $company = CompanyFatoorah::find($request->company_id);

            if (! $company) {
                $this->logEta('invoices.company_not_found', [
                    'company_id' => $request->company_id,
                ], 'warning');

                return $this->returnError(404, 'الشركة غير موجودة');
            }

            $invoiceType = (string) $request->input('invoice_type', '');
            if (! EtaInvoiceType::isValid($invoiceType)) {
                $this->logEta('invoices.invalid_invoice_type', [
                    'invoice_type' => $invoiceType,
                ], 'warning');

                return $this->returnError(400, 'اختر نوع الفاتورة الإلكترونية (محلي / صادر / ترانزيت).');
            }

            $itemCode = $company->itemCodeForType($invoiceType);
            if ($itemCode === '') {
                return $this->returnError(400, 'كود الصنف لهذا النوع غير مضبوط على شركة التوقيع.');
            }

            $this->logEta('invoices.company_loaded', [
                'company_id' => $company->id,
                'company_name' => $company->displayName(),
                'issuer_id' => $company->issuer_id,
                'invoice_type' => $invoiceType,
                'itemCode' => $itemCode,
                'taxpayerActivityCode' => $company->taxpayerActivityCode,
            ]);

            $ids = json_decode($request->order_ids);

            if (! is_array($ids) || empty($ids)) {
                $this->logEta('invoices.invalid_order_ids', [
                    'order_ids_raw' => $request->order_ids,
                    'decoded' => $ids,
                    'json_error' => json_last_error_msg(),
                ], 'warning');

                return $this->returnError(400, 'معرفات الطلبات غير صحيحة');
            }

            $this->logEta('invoices.order_ids_parsed', [
                'order_ids' => $ids,
                'count' => count($ids),
            ]);

            $dateTime = new \DateTime('now', new \DateTimeZone('Africa/Cairo'));
            $dateTime->setTimezone(new \DateTimeZone('UTC'));
            $formattedDateTime = $dateTime->format('Y-m-d\TH:i:s\Z');

            $builder = app(DesktopEtaInvoiceBuilder::class);
            $invoiceOrders = [];

            foreach ($ids as $id) {
                $this->logEta('invoices.building_order', [
                    'booking_id' => $id,
                    'invoice_type' => $invoiceType,
                ]);

                $with = [
                    'bookingContainers.branch.factory',
                    'bookingContainers.delivery_policies.driver',
                    'bookingContainers.delivery_policies.car',
                    'bookingContainers.departure',
                    'bookingContainers.loading',
                    'company',
                    'factory',
                    'invoice',
                    'bookingServices.service.serviceCategory',
                ];
                if (ReeferOrderService::detailsTableReady()) {
                    $with[] = 'bookingContainers.reeferDetail';
                }
                $book = Booking::with($with)->findOrFail($id);

                try {
                    $built = $builder->build($book, $company, $invoiceType, $formattedDateTime);
                } catch (\InvalidArgumentException $e) {
                    $this->logEta('invoices.build_rejected', [
                        'booking_id' => $book->id,
                        'booking_number' => $book->booking_number,
                        'message' => $e->getMessage(),
                    ], 'warning');

                    return $this->returnError(400, $e->getMessage());
                }

                $linesCount = count($built['invoiceData']['invoiceLines'] ?? []);
                $totalAmount = (float) ($built['invoiceData']['totalAmount'] ?? 0);

                if ($linesCount === 0 || $totalAmount <= 0) {
                    $this->logEta('invoices.empty_payload', [
                        'booking_id' => $book->id,
                        'booking_number' => $book->booking_number,
                        'invoice_currency' => $book->invoice?->currency,
                        'lines_count' => $linesCount,
                        'total_amount' => $totalAmount,
                    ], 'warning');

                    return $this->returnError(
                        400,
                        'لا توجد بنود صالحة لإنشاء الفاتورة الإلكترونية لهذا الحجز.'
                    );
                }

                $invoiceOrders[] = $built;

                $this->logEta('invoices.order_built', [
                    'booking_id' => $book->id,
                    'booking_number' => $book->booking_number,
                    'invoice_type' => $invoiceType,
                    'item_code' => $itemCode,
                    'company_tax_no' => $book->company?->tax_no,
                    'company_name' => $book->company?->name,
                    'lines_count' => $linesCount,
                    'total_amount' => $built['invoiceData']['totalAmount'] ?? null,
                    'internalID' => $built['invoiceData']['internalID'] ?? null,
                    'dateTimeIssued' => $formattedDateTime,
                ]);
            }

            $this->logEta('invoices.success', [
                'company_id' => $request->company_id,
                'invoice_type' => $invoiceType,
                'orders_count' => count($invoiceOrders),
                'reference_ids' => collect($invoiceOrders)->pluck('reference_id')->all(),
            ]);

            return $this->returnData('data', [
                'invoiceOrders' => $invoiceOrders,
                'company_id' => $request->company_id,
                'invoice_type' => $invoiceType,
            ], 'تم استرجاع الداتا');
        } catch (Throwable $e) {
            $this->logEta('invoices.error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'company_id' => $request->company_id,
                'order_ids_raw' => $request->order_ids,
                'invoice_type' => $request->invoice_type,
            ], 'error');

            throw $e;
        }
    }

    public function submitInvoices(Request $request)
    {
        $this->logEta('submit.start', [
            'company_id' => $request->company_id,
            'invoiceOrders_raw' => $request->invoiceOrders,
            'request_keys' => array_keys($request->all()),
        ]);

        try {
            $company = CompanyFatoorah::find($request->company_id);

            if (! $company) {
                $this->logEta('submit.company_not_found', [
                    'company_id' => $request->company_id,
                ], 'warning');

                return $this->returnError(404, 'الشركة غير موجودة');
            }

            $this->logEta('submit.company_loaded', [
                'company_id' => $company->id,
                'company_name' => $company->displayName(),
            ]);

            $invoiceData = json_decode($request->invoiceOrders, true);

            $this->logEta('submit.invoice_data_decoded', [
                'json_error' => json_last_error_msg(),
                'is_array' => is_array($invoiceData),
                'top_level_keys' => is_array($invoiceData) ? array_keys($invoiceData) : null,
                'decoded_structure' => $invoiceData,
            ]);

            if (! $invoiceData || ! is_array($invoiceData)) {
                $this->logEta('submit.invalid_invoice_format', [
                    'invoiceOrders_raw' => $request->invoiceOrders,
                ], 'warning');

                return $this->returnError(400, 'صيغة بيانات الفواتير غير صحيحة');
            }

            // توضيح بنية البيانات — قد تكون مصفوفة من فواتير أو عنصر واحد
            $invoicesToProcess = $this->normalizeInvoicePayload($invoiceData);

            $this->logEta('submit.invoices_normalized', [
                'count' => count($invoicesToProcess),
                'reference_ids' => collect($invoicesToProcess)->pluck('reference_id')->filter()->values()->all(),
            ]);

            if (empty($invoicesToProcess)) {
                $this->logEta('submit.no_invoices_to_process', [
                    'invoiceData' => $invoiceData,
                ], 'warning');

                return $this->returnError(400, 'لا توجد فواتير للإرسال');
            }

            $accessToken = $this->eInvoiceService->getAccessToken(
                $company->ETA_CLIENT_ID,
                $company->ETA_CLIENT_SECRET
            );

            if (! $accessToken) {
                $this->logEta('submit.access_token_failed', [
                    'company_id' => $company->id,
                ], 'error');

                foreach ($invoicesToProcess as $invoiceItem) {
                    $referenceId = $invoiceItem['reference_id'] ?? null;
                    if ($referenceId) {
                        Booking::where('id', $referenceId)->update([
                            'invoice_status' => 'Failed',
                            'invoice_errors' => 'فشل في الحصول على Access Token',
                        ]);
                    }
                }

                return $this->returnError(500, 'فشل في الحصول على Access Token');
            }

            $results = [];
            $validCount = 0;
            $failedCount = 0;

            foreach ($invoicesToProcess as $index => $invoiceItem) {
                $referenceId = $invoiceItem['reference_id'] ?? null;
                $invoicePayload = $invoiceItem['invoiceData'] ?? $invoiceItem;
                $invoicePayloadJson = $invoiceItem['invoiceDataJson'] ?? null;

                if (is_string($invoicePayloadJson) && $invoicePayloadJson !== '' && ! is_array($invoicePayload)) {
                    $decodedPayload = json_decode($invoicePayloadJson, true);
                    if (is_array($decodedPayload)) {
                        $invoicePayload = $decodedPayload;
                    }
                }

                $this->logEta('submit.processing_invoice', [
                    'index' => $index,
                    'reference_id' => $referenceId,
                    'internalID' => is_array($invoicePayload) ? ($invoicePayload['internalID'] ?? null) : null,
                    'payload_keys' => is_array($invoicePayload) ? array_keys($invoicePayload) : null,
                    'has_raw_document_json' => is_string($invoicePayloadJson) && $invoicePayloadJson !== '',
                ]);

                if (! $referenceId) {
                    $this->logEta('submit.missing_reference_id', [
                        'index' => $index,
                        'invoiceItem' => $invoiceItem,
                    ], 'warning');

                    $results[] = [
                        'reference_id' => null,
                        'status' => 'Failed',
                        'message' => 'معرف الطلب مفقود',
                    ];
                    $failedCount++;
                    continue;
                }

                // Never mutate amounts after CAdES signing — ETA digests the exact
                // JSON number literals from the submitted document.
                $hasSignatures = is_array($invoicePayload)
                    && ! empty($invoicePayload['signatures']);

                if ($hasSignatures && (! is_string($invoicePayloadJson) || $invoicePayloadJson === '')) {
                    $this->logEta('submit.missing_raw_document_json', [
                        'reference_id' => $referenceId,
                    ], 'error');

                    $results[] = [
                        'reference_id' => $referenceId,
                        'status' => 'Failed',
                        'message' => 'نسخة سطح المكتب قديمة أو المستند الموقّع ناقص (invoiceDataJson). ثبّت الإصدار 1.0.8 ثم أعد التوقيع.',
                    ];
                    $failedCount++;
                    Booking::where('id', $referenceId)->update([
                        'invoice_status' => 'Failed',
                        'invoice_errors' => 'Missing invoiceDataJson for signed document',
                    ]);
                    continue;
                }

                $submitBody = (is_string($invoicePayloadJson) && $invoicePayloadJson !== '')
                    ? $invoicePayloadJson
                    : $invoicePayload;

                $this->logEta('submit.calling_eta_submit', [
                    'reference_id' => $referenceId,
                    'internalID' => is_array($invoicePayload) ? ($invoicePayload['internalID'] ?? null) : null,
                    'using_raw_document_json' => is_string($submitBody),
                    'invoice_payload' => is_array($invoicePayload) ? $invoicePayload : null,
                ]);

                $response = $this->eInvoiceService->submitInvoice($submitBody, $accessToken);

                $this->logEta('submit.eta_submit_response', [
                    'reference_id' => $referenceId,
                    'response' => $response,
                ]);

                if (! $response || ($response['status'] ?? false) === false) {
                    $errorMessage = $response['message'] ?? 'خطأ غير معروف';

                    $this->logEta('submit.eta_submit_failed', [
                        'reference_id' => $referenceId,
                        'message' => $errorMessage,
                        'response' => $response,
                    ], 'error');

                    Booking::where('id', $referenceId)->update([
                        'invoice_status' => 'Failed',
                        'invoice_errors' => $errorMessage,
                    ]);

                    $results[] = [
                        'reference_id' => $referenceId,
                        'status' => 'Failed',
                        'message' => $errorMessage,
                    ];
                    $failedCount++;
                    continue;
                }

                if (isset($response['data']['submissionId'], $response['data']['acceptedDocuments'][0]['uuid'])) {
                    $submissionId = $response['data']['submissionId'];
                    $uuid = $response['data']['acceptedDocuments'][0]['uuid'];

                    $this->logEta('submit.eta_accepted', [
                        'reference_id' => $referenceId,
                        'submission_id' => $submissionId,
                        'uuid' => $uuid,
                    ]);

                    $this->logEta('submit.waiting_for_validation', [
                        'reference_id' => $referenceId,
                        'uuid' => $uuid,
                        'sleep_seconds' => 10,
                    ]);

                    sleep(10);

                    $invoiceDetails = $this->eInvoiceService->getInvoiceDetails($uuid, $accessToken);
                    $invoiceStatus = $invoiceDetails['data']['status'] ?? 'Unknown';

                    $this->logEta('submit.invoice_details_fetched', [
                        'reference_id' => $referenceId,
                        'uuid' => $uuid,
                        'status' => $invoiceStatus,
                        'details' => $invoiceDetails,
                    ]);

                    if ($invoiceStatus === 'Valid') {
                        Booking::where('id', $referenceId)->update([
                            'submission_id' => $submissionId,
                            'invoice_uuid' => $uuid,
                            'invoice_status' => 'Valid',
                            'invoice_errors' => null,
                            'signature_date' => now(),
                            'signature_company' => $company->displayName(),
                            'signature_company_id' => $company->id,
                            'is_submitted' => 1,
                        ]);

                        $this->logEta('submit.invoice_valid', [
                            'reference_id' => $referenceId,
                            'uuid' => $uuid,
                            'submission_id' => $submissionId,
                        ]);

                        $results[] = [
                            'reference_id' => $referenceId,
                            'status' => 'Valid',
                            'uuid' => $uuid,
                            'submission_id' => $submissionId,
                            'message' => 'تم القبول',
                        ];
                        $validCount++;
                        continue;
                    }

                    $reasons = $this->formatEtaValidationErrors(
                        $invoiceDetails['data']['validationResults'] ?? null
                    );

                    Booking::where('id', $referenceId)->update([
                        'submission_id' => $submissionId,
                        'invoice_uuid' => $uuid,
                        'invoice_status' => 'Invalid',
                        'invoice_errors' => $reasons,
                    ]);

                    $this->logEta('submit.invoice_invalid', [
                        'reference_id' => $referenceId,
                        'uuid' => $uuid,
                        'status' => $invoiceStatus,
                        'reasons' => $reasons,
                        'validationResults' => $invoiceDetails['data']['validationResults'] ?? null,
                    ], 'warning');

                    $results[] = [
                        'reference_id' => $referenceId,
                        'status' => 'Invalid',
                        'uuid' => $uuid,
                        'submission_id' => $submissionId,
                        'message' => $reasons,
                    ];
                    $failedCount++;
                    continue;
                }

                $unexpectedError = 'استجابة غير متوقعة من ETA: ' . json_encode($response);

                Booking::where('id', $referenceId)->update([
                    'invoice_status' => 'Failed',
                    'invoice_errors' => $unexpectedError,
                ]);

                $this->logEta('submit.unexpected_eta_response', [
                    'reference_id' => $referenceId,
                    'response' => $response,
                ], 'error');

                $results[] = [
                    'reference_id' => $referenceId,
                    'status' => 'Failed',
                    'message' => 'استجابة غير متوقعة من ETA',
                ];
                $failedCount++;
            }

            $message = $failedCount === 0
                ? "تم إرسال وتوقيع {$validCount} فاتورة بنجاح."
                : "انتهى الإرسال: {$validCount} ناجحة و {$failedCount} غير ناجحة.";

            $this->logEta('submit.batch_completed', [
                'company_id' => $company->id,
                'valid_count' => $validCount,
                'failed_count' => $failedCount,
                'results' => $results,
            ]);

            return response()->json([
                'status' => $validCount > 0,
                'message' => $message,
                'data' => [
                    'results' => $results,
                    'valid_count' => $validCount,
                    'failed_count' => $failedCount,
                ],
            ], $validCount > 0 ? 200 : 400);
        } catch (Throwable $e) {
            $this->logEta('submit.error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'company_id' => $request->company_id,
                'invoiceOrders_raw' => $request->invoiceOrders,
            ], 'error');

            throw $e;
        }
    }

    public function updateStatus(Request $request)
    {
        $this->logEta('updateStatus.start', [
            'company_id' => $request->company_id,
            'invoice_uuid' => $request->invoice_uuid,
            'status' => $request->status,
            'reason' => $request->reason,
            'request' => $request->except(['password']),
        ]);

        try {
            $company = CompanyFatoorah::find($request->company_id);

            if (! $company) {
                $this->logEta('updateStatus.company_not_found', [
                    'company_id' => $request->company_id,
                ], 'warning');

                return $this->returnError(404, 'الشركة غير موجودة');
            }

            $accessToken = $this->eInvoiceService->getAccessToken(
                $company->ETA_CLIENT_ID,
                $company->ETA_CLIENT_SECRET
            );

            if (! $accessToken) {
                $this->logEta('updateStatus.access_token_failed', [
                    'company_id' => $company->id,
                    'invoice_uuid' => $request->invoice_uuid,
                ], 'error');

                return $this->returnError(500, 'فشل في الحصول على Access Token');
            }

            $this->logEta('updateStatus.calling_eta', [
                'invoice_uuid' => $request->invoice_uuid,
                'status' => $request->status,
                'reason' => $request->reason,
            ]);

            $response = $this->eInvoiceService->updateInvoiceState(
                $request->invoice_uuid,
                $request->status,
                $request->reason,
                $accessToken
            );

            $this->logEta('updateStatus.eta_response', [
                'invoice_uuid' => $request->invoice_uuid,
                'response' => $response,
            ]);

            if (isset($response['status']) && $response['status'] === false) {
                Booking::where('invoice_uuid', $request->invoice_uuid)->update([
                    'invoice_status' => 'Invalid',
                    'is_submitted' => 0,
                    'invoice_errors' => json_encode($response),
                ]);

                $this->logEta('updateStatus.failed', [
                    'invoice_uuid' => $request->invoice_uuid,
                    'message' => $response['message'] ?? null,
                    'response' => $response,
                ], 'error');

                return $this->returnError(400, $response['message']);
            }

            Booking::where('invoice_uuid', $request->invoice_uuid)->update([
                'invoice_status' => $request->status,
                'is_submitted' => 0,
            ]);

            $this->logEta('updateStatus.success', [
                'invoice_uuid' => $request->invoice_uuid,
                'new_status' => $request->status,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'تم تحديث حالة الفاتورة بنجاح',
                'data' => $response,
            ]);
        } catch (Throwable $e) {
            $this->logEta('updateStatus.error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'invoice_uuid' => $request->invoice_uuid,
            ], 'error');

            throw $e;
        }
    }

    /**
     * توحيد بنية invoiceOrders القادمة من Desktop (مصفوفة أو عنصر واحد).
     *
     * @return array<int, array<string, mixed>>
     */
    private function normalizeInvoicePayload(array $invoiceData): array
    {
        // [{ invoiceData, reference_id }, ...]
        if (isset($invoiceData[0]) && is_array($invoiceData[0]) && isset($invoiceData[0]['reference_id'])) {
            return $invoiceData;
        }

        // { invoiceData, reference_id }
        if (isset($invoiceData['reference_id'])) {
            return [$invoiceData];
        }

        // invoiceData[0] = { invoiceData, reference_id } — الشكل السابق
        if (isset($invoiceData[0]) && is_array($invoiceData[0]) && isset($invoiceData[0]['invoiceData'])) {
            return [$invoiceData[0]];
        }

        $this->logEta('submit.unrecognized_payload_shape', [
            'invoiceData' => $invoiceData,
        ], 'warning');

        return [];
    }

    /**
     * استخراج رسائل أخطاء التحقق من ETA (validationSteps / innerError).
     */
    private function formatEtaValidationErrors(mixed $validationResults): string
    {
        if (! is_array($validationResults)) {
            return 'سبب غير معروف';
        }

        $messages = [];
        $steps = $validationResults['validationSteps'] ?? [];

        foreach ($steps as $step) {
            if (! is_array($step) || ($step['status'] ?? null) !== 'Invalid') {
                continue;
            }

            $stepName = $step['stepName'] ?? 'validation';
            $error = $step['error'] ?? null;

            if (! is_array($error)) {
                $messages[] = $stepName;
                continue;
            }

            $parts = array_filter([
                $error['errorCode'] ?? null,
                $error['errorAr'] ?? null,
                $error['error'] ?? null,
            ]);

            $inner = $error['innerError'] ?? null;
            if (is_array($inner)) {
                foreach ($inner as $innerItem) {
                    if (! is_array($innerItem)) {
                        continue;
                    }
                    $parts = array_merge($parts, array_filter([
                        $innerItem['errorCode'] ?? null,
                        $innerItem['errorAr'] ?? null,
                        $innerItem['error'] ?? null,
                    ]));
                }
            }

            $detail = implode(' — ', array_unique(array_map('strval', $parts)));
            $messages[] = $detail !== '' ? "{$stepName}: {$detail}" : $stepName;
        }

        $messages = array_values(array_filter($messages));

        return $messages !== [] ? implode(' | ', $messages) : 'التوقيع أو بيانات الفاتورة غير صالحة';
    }
}
