<?php

namespace Tests\Unit;

use App\Models\AgentExpense;
use App\Models\BookingService;
use App\Models\Image;
use App\Models\Invoice;
use App\Services\InvoicePdfBuilder;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Tests\TestCase;

class InvoicePdfReceiptImagesTest extends TestCase
{
    public function test_collect_attachments_includes_primary_and_extra_dashboard_receipt_images(): void
    {
        $dir = storage_path('app/public/services');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $files = [];
        for ($i = 1; $i <= 6; $i++) {
            $path = $dir . DIRECTORY_SEPARATOR . 'unit_receipt_' . $i . '_' . uniqid('', true) . '.jpg';
            file_put_contents($path, 'fake-image-bytes-' . $i);
            $files[] = $path;
        }

        $service = new BookingService();
        $service->forceFill([
            'id' => 41,
            'image' => basename($files[0]),
        ]);

        $extras = [];
        for ($i = 1; $i <= 5; $i++) {
            $image = new Image();
            $image->forceFill(['image' => 'services/' . basename($files[$i])]);
            $extras[] = $image;
        }
        $service->setRelation('images', new Collection($extras));
        $service->setRelation('service', (object) [
            'name' => 'إيصال',
            'serviceCategory' => (object) ['title' => 'نولون'],
        ]);

        $invoice = new Invoice();
        $invoice->forceFill(['id' => 8]);

        $builder = new InvoicePdfBuilder();
        $method = new ReflectionMethod(InvoicePdfBuilder::class, 'collectAttachments');
        $method->setAccessible(true);

        try {
            $attachments = $method->invoke($builder, $invoice, [
                'tax' => ['items' => []],
                'receipt' => ['items' => [(object) [
                    'type' => 'grouped_receipt',
                    'group_key' => 'نولون',
                    'services' => [$service],
                    'expenses' => [],
                ]]],
                'additional' => ['items' => []],
            ]);
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }

        $this->assertCount(6, $attachments);
        foreach ($files as $index => $file) {
            $this->assertTrue(
                str_ends_with(str_replace('\\', '/', $attachments[$index]['path']), basename($file)),
                'Missing receipt image #' . ($index + 1)
            );
        }
    }

    public function test_collect_attachments_includes_extra_expense_receipt_images(): void
    {
        $adminDir = public_path('Admin/images/expenses');
        $storageDir = storage_path('app/public/expenses');
        foreach ([$adminDir, $storageDir] as $dir) {
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
        }

        $primary = $adminDir . DIRECTORY_SEPARATOR . 'unit_exp_primary_' . uniqid('', true) . '.jpg';
        $extra = $storageDir . DIRECTORY_SEPARATOR . 'unit_exp_extra_' . uniqid('', true) . '.jpg';
        file_put_contents($primary, 'primary-expense');
        file_put_contents($extra, 'extra-expense');

        $expense = new AgentExpense();
        $expense->forceFill([
            'id' => 77,
            'image_agent_expenses' => basename($primary),
        ]);
        $extraImage = new Image();
        $extraImage->forceFill(['image' => 'expenses/' . basename($extra)]);
        $expense->setRelation('images', new Collection([$extraImage]));

        $invoice = new Invoice();
        $invoice->forceFill(['id' => 9]);

        $builder = new InvoicePdfBuilder();
        $method = new ReflectionMethod(InvoicePdfBuilder::class, 'collectAttachments');
        $method->setAccessible(true);

        try {
            $attachments = $method->invoke($builder, $invoice, [
                'tax' => ['items' => []],
                'receipt' => ['items' => [(object) [
                    'type' => 'agent_expense_attachment',
                    'expense' => $expense,
                ]]],
                'additional' => ['items' => []],
            ]);
        } finally {
            @unlink($primary);
            @unlink($extra);
        }

        $this->assertCount(2, $attachments);
        $this->assertTrue(str_ends_with(str_replace('\\', '/', $attachments[0]['path']), basename($primary)));
        $this->assertTrue(str_ends_with(str_replace('\\', '/', $attachments[1]['path']), basename($extra)));
    }
}
