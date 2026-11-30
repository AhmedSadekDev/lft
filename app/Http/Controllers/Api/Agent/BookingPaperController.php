<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Agent\CarPaperRequest;
use App\Http\Requests\Api\Agent\LoadingBookingRequest;
use App\Http\Requests\Api\Agent\SpecificationBookingYardRequest;
use App\Http\Requests\Api\Agent\unloadingBookingSailRequest;
use App\Http\Resources\Api\Agent\BookingContainerResource;
use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\BookingPaper;
use App\Traits\HandlesAgentImageUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingPaperController extends Controller
{
    use HandlesAgentImageUploads;

    private const IMAGE_FOLDER = 'booking_papers';

    public function save_specification_booking_yard(SpecificationBookingYardRequest $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) {
            return $response;
        }

        try {
            return DB::transaction(function () use ($request) {
                $booking = Booking::whereId($request->booking_id)->firstOrFail();
                $containers = $booking->bookingContainers()->orderBy('id')->lockForUpdate()->get();
                foreach ($containers as $container) {
                    app(\App\Services\ContainerStageService::class)->assertAssigned($container, 0, auth('agent')->id());
                    abort_if($container->status >= 1, 409, 'Specification operational data is already completed');
                }


                $booking->update([
                    'yard_id' => $request->yard_id,
                ]);

                foreach ($containers as $container) {
                    $container->update([
                        'yard_id' => $request->yard_id,
                    ]);
                }

                if ($request->hasFile('image') || $request->has('image') || $request->has('images') || $request->hasFile('images')) {
                    $paths = $this->resolvePaperImagePaths($request, 'image', true);

                    if ($paths !== []) {
                        BookingPaper::where(['booking_id' => $request->booking_id, 'type' => 0])->delete();

                        $paper = BookingPaper::create([
                            'booking_id' => $booking->id,
                            'type' => 0,
                            'booking_container_id' => $request->booking_container_id,
                        ]);

                        foreach ($paths as $path) {
                            $this->attachStoredImage($path, $paper->id, BookingPaper::class);
                        }
                    }
                }

                return $this->returnSuccessMessage(__('alerts.success'));
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->returnError($e->getStatusCode(), $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->returnError(422, $e->getMessage());
        } catch (\Exception $e) {
            return $this->returnError(422, 'فشل حفظ بيانات التخصيص: ' . $e->getMessage());
        }
    }

    public function save_loading_booking_container(LoadingBookingRequest $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) {
            return $response;
        }

        try {
            return DB::transaction(function () use ($request) {
                $booking_container = BookingContainer::lockForUpdate()->findOrFail($request->booking_container_id);
                $service = app(\App\Services\ContainerStageService::class);
                $service->assertAssigned($booking_container, 1, auth('agent')->id());
                $service->assertAvailable($booking_container, 1);
                abort_if($booking_container->status >= 2, 409, 'Operational data is locked after completion; late receipts use the expenses endpoint');


                $booking_container->update([
                    'container_no' => $request->container_number,
                ]);

                $this->savePaperImage($request, 'image', 1, $booking_container);
                $this->savePaperImage($request, 'specification_latter', 0, $booking_container);
                $this->savePaperImage($request, 'loading_answer', 6, $booking_container);

                // صرف وارد: رقم + صورة + بوليصة كافية لإظهار اكتمال المندوب عند المسؤول.
                $service->completeInboundReleaseIfReady($booking_container->id, auth('agent')->id());

                return $this->returnAllData(
                    (new BookingContainerResource(
                        $booking_container->fresh(['bookingPapers.image', 'booking', 'stages', 'delivery_policies'])
                    ))->forStage(1),
                    __('alerts.success')
                );
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->returnError($e->getStatusCode(), $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->returnError(422, $e->getMessage());
        } catch (\Exception $e) {
            return $this->returnError(422, 'فشل حفظ بيانات التحميل: ' . $e->getMessage());
        }
    }

    public function save_unloading_booking_sail(unloadingBookingSailRequest $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) {
            return $response;
        }

        try {
            return DB::transaction(function () use ($request) {
                $booking_container = BookingContainer::lockForUpdate()->findOrFail($request->booking_container_id);
                $service = app(\App\Services\ContainerStageService::class);
                $service->assertAssigned($booking_container, 2, auth('agent')->id());
                $service->assertAvailable($booking_container, 2);
                abort_if($booking_container->status >= 3, 409, 'Operational data is locked after completion; late receipts use the expenses endpoint');


                $booking_container->update([
                    'sail_of_number' => $request->sail_of_number,
                ]);

                $this->savePaperImage($request, 'image', 2, $booking_container);
                $this->savePaperImage($request, 'unloading_image', 4, $booking_container);
                $this->savePaperImage($request, 'unloading_image_sail', 5, $booking_container);

                return $this->returnAllData(
                    new BookingContainerResource($booking_container->fresh(['bookingPapers.image'])),
                    __('alerts.success')
                );
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->returnError($e->getStatusCode(), $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->returnError(422, $e->getMessage());
        } catch (\Exception $e) {
            return $this->returnError(422, 'فشل حفظ بيانات التعتيق: ' . $e->getMessage());
        }
    }

    public function send_car_papers(CarPaperRequest $request)
    {
        if ($response = $this->rejectIfPayloadTooLarge($request)) {
            return $response;
        }

        try {
            return DB::transaction(function () use ($request) {
                $request->validate(['type_id' => 'required|integer|in:1,2']);
                $booking_container = BookingContainer::lockForUpdate()->findOrFail($request->booking_container_id);
                $service = app(\App\Services\ContainerStageService::class);
                $service->assertAssigned($booking_container, (int) $request->type_id, auth('agent')->id());
                $service->assertAvailable($booking_container, (int) $request->type_id);
                abort_if($booking_container->status >= (int) $request->type_id + 1, 409, 'Operational data is already completed');


                if ($request->hasFile('images') || $request->has('images')) {
                    if (! $request->hasFile('images')) {
                        throw new \RuntimeException('فشل رفع صور السيارة: الحجم كبير جداً أو انقطع الاتصال أثناء الرفع.');
                    }

                    $files = $request->file('images');
                    if (! is_array($files) || count($files) === 0) {
                        throw new \RuntimeException('لم يتم إرسال صور السيارة بشكل صحيح.');
                    }

                    $paper = BookingPaper::create([
                        'booking_container_id' => $booking_container->id,
                        'booking_id' => $booking_container->booking_id,
                        'type' => 3,
                    ]);

                    foreach ($files as $index => $file) {
                        $upload = $this->imageUploadService()->storeUploadedFile($file, self::IMAGE_FOLDER);
                        if (! $upload['ok']) {
                            throw new \RuntimeException($upload['error'] ?? "فشل رفع صورة السيارة رقم " . ($index + 1));
                        }

                        $this->attachStoredImage($upload['path'], $paper->id, BookingPaper::class);
                    }
                }

                return $this->returnAllData(
                    new BookingContainerResource($booking_container->fresh(['bookingPapers.image'])),
                    __('alerts.success')
                );
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $this->returnError($e->getStatusCode(), $e->getMessage());
        } catch (\RuntimeException $e) {
            return $this->returnError(422, $e->getMessage());
        } catch (\Exception $e) {
            return $this->returnError(422, 'فشل حفظ أوراق السيارة: ' . $e->getMessage());
        }
    }

    /**
     * Store the single-image field and, for the primary field, the optional multi-image `images`
     * key. Returns the stored relative paths (empty when nothing was sent).
     *
     * @return array<int, string>
     */
    private function resolvePaperImagePaths(Request $request, string $field, bool $acceptMulti): array
    {
        $paths = [];

        $upload = $this->imageUploadService()->resolveRequestImage(
            $request,
            $field,
            self::IMAGE_FOLDER,
            \App\Services\AgentImageUploadService::STORAGE_DISK,
            false
        );

        if (empty($upload['skipped'])) {
            if (empty($upload['ok']) || empty($upload['path'])) {
                throw new \RuntimeException($upload['error'] ?? "فشل رفع الصورة ({$field})");
            }
            $paths[] = $upload['path'];
        }

        if ($acceptMulti) {
            $multi = $this->imageUploadService()->resolveRequestImages(
                $request,
                'images',
                self::IMAGE_FOLDER
            );
            if (! $multi['ok']) {
                throw new \RuntimeException($multi['error'] ?? 'فشل رفع الصور');
            }
            $paths = array_merge($paths, $multi['paths']);
        }

        return $paths;
    }

    private function savePaperImage(Request $request, string $field, int $type, BookingContainer $booking_container): void
    {
        // The new `images` key adds more files to the primary paper ("image" field) of the stage.
        $paths = $this->resolvePaperImagePaths($request, $field, $field === 'image');

        if ($paths === []) {
            return;
        }

        BookingPaper::where([
            'booking_container_id' => $booking_container->id,
            'type' => $type,
            'agent_id' => auth('agent')->id(),
        ])->delete();

        $paper = BookingPaper::create([
            'agent_id' => auth('agent')->id(),
            'booking_container_id' => $booking_container->id,
            'booking_id' => $booking_container->booking_id,
            'type' => $type,
        ]);

        foreach ($paths as $path) {
            $this->attachStoredImage($path, $paper->id, BookingPaper::class);
        }
    }
}
