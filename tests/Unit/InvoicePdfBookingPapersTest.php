<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\BookingPaper;
use App\Models\Image;
use App\Models\Invoice;
use App\Services\InvoicePdfBuilder;
use App\Services\InvoicePrintOverrideService;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Tests\TestCase;

class InvoicePdfBookingPapersTest extends TestCase
{
    public function test_booking_paper_type_labels_match_admin_ui(): void
    {
        $this->assertSame('جواب تخصيص', BookingPaper::typeLabel(0));
        $this->assertSame('صورة الحاوية', BookingPaper::typeLabel(1));
        $this->assertSame('بوليصة النقل', BookingPaper::typeLabel(10));
        $this->assertSame('صورة أخرى', BookingPaper::typeLabel(99));
    }

    public function test_paper_override_hidden_flag_is_read_from_print_overrides(): void
    {
        $invoice = new Invoice();
        $invoice->forceFill([
            'print_overrides' => [
                InvoicePrintOverrideService::KEY_BOOKING_PAPERS => [
                    '55' => ['hidden' => true],
                ],
            ],
        ]);

        $reader = new class extends InvoicePrintOverrideService {
            public function supportsOverrides(): bool
            {
                return true;
            }
        };

        $this->assertTrue($reader->isPaperHidden($invoice, 55));
        $this->assertFalse($reader->isPaperHidden($invoice, 56));
    }

    public function test_collect_attachments_includes_visible_papers_and_skips_hidden(): void
    {
        $tmp = storage_path('app/public/booking_papers');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0777, true);
        }

        $visibleFile = $tmp . DIRECTORY_SEPARATOR . 'unit_visible_' . uniqid('', true) . '.jpg';
        $hiddenFile = $tmp . DIRECTORY_SEPARATOR . 'unit_hidden_' . uniqid('', true) . '.jpg';
        file_put_contents($visibleFile, 'fake-image-bytes');
        file_put_contents($hiddenFile, 'fake-image-bytes');

        $visibleImage = new Image();
        $visibleImage->forceFill(['image' => 'booking_papers/' . basename($visibleFile)]);
        $hiddenImage = new Image();
        $hiddenImage->forceFill(['image' => 'booking_papers/' . basename($hiddenFile)]);

        $visiblePaper = new BookingPaper();
        $visiblePaper->forceFill(['id' => 101, 'type' => BookingPaper::specification]);
        $visiblePaper->setRelation('images', new Collection([$visibleImage]));

        $hiddenPaper = new BookingPaper();
        $hiddenPaper->forceFill(['id' => 202, 'type' => BookingPaper::loading]);
        $hiddenPaper->setRelation('images', new Collection([$hiddenImage]));

        $booking = new Booking();
        $booking->forceFill(['id' => 9]);
        $booking->setRelation('bookingPapers', new Collection([$visiblePaper, $hiddenPaper]));

        $invoice = new Invoice();
        $invoice->forceFill([
            'id' => 3,
            'print_overrides' => [
                InvoicePrintOverrideService::KEY_BOOKING_PAPERS => [
                    '202' => ['hidden' => true],
                ],
            ],
        ]);
        $invoice->setRelation('booking', $booking);

        $this->app->instance(InvoicePrintOverrideService::class, new class extends InvoicePrintOverrideService {
            public function supportsOverrides(): bool
            {
                return true;
            }
        });

        $builder = new InvoicePdfBuilder();
        $method = new ReflectionMethod(InvoicePdfBuilder::class, 'collectAttachments');
        $method->setAccessible(true);

        $printData = [
            'tax' => ['items' => []],
            'receipt' => ['items' => []],
            'additional' => ['items' => []],
        ];

        try {
            $attachments = $method->invoke($builder, $invoice, $printData);
        } finally {
            @unlink($visibleFile);
            @unlink($hiddenFile);
        }

        $this->assertCount(1, $attachments);
        $this->assertSame('جواب تخصيص', $attachments[0]['caption']);
        $this->assertTrue(
            str_ends_with(str_replace('\\', '/', $attachments[0]['path']), basename($visibleFile))
        );
    }
}
