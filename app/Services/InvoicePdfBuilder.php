<?php

namespace App\Services;

use App\Models\BookingContainer;
use App\Models\BookingPaper;
use App\Models\BookingService;
use App\Models\Invoice;
use App\Support\InvoiceCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Mpdf\Mpdf;

/**
 * Builds a single PDF for a booking invoice: the printed invoice pages
 * followed by one page per attached receipt/service image.
 */
class InvoicePdfBuilder
{
    public const MODE_DETAILED = 'detailed';

    public const MODE_COMBINED = 'combined';

    public const MODE_WITH_IMAGES = 'with_images';

    private const IMAGE_MAX_PX = 1600;

    private const PAGE_MAX_W_MM = 174;

    private const PAGE_MAX_H_MM = 210;

    /**
     * @param  array  $printData  Output of InvoicePrintBuilder::build()
     * @param  string  $mode  detailed | combined | with_images
     * @return array{content: string, filename: string, images_count: int, images_skipped: int}
     */
    public function build(Invoice $invoice, array $printData, string $mode = self::MODE_WITH_IMAGES): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $mode = self::normalizeMode($mode);

        $invoice->loadMissing([
            'booking.company.privateCompany',
            'booking.employee',
            'booking.shippingAgent',
            'booking.bookingContainers.branch.factory',
            'booking.bookingPapers.images',
            'booking.bookingServices.images',
            'booking.expenses.images',
        ]);

        $currency = InvoiceCurrency::normalize($invoice->currency ?? InvoiceCurrency::EGP);
        $symbol = $printData['currency_symbol'] ?? InvoiceCurrency::symbol($currency);

        $groups = [];
        foreach (['tax', 'receipt', 'additional'] as $key) {
            $group = $printData[$key];
            $groups[$key] = [
                'label' => $group['label'] ?? '',
                'number' => $group['number'] ?? '',
                'rows' => $this->buildRows($group['items'] ?? collect(), $key, $currency),
                'subtotal' => (float) ($group['subtotal'] ?? 0),
                'vat' => (float) ($group['vat'] ?? 0),
                'total' => (float) ($group['total'] ?? 0),
                'usd_subtotal' => (float) ($group['usd_subtotal'] ?? 0),
            ];
        }

        $attachments = $mode === self::MODE_WITH_IMAGES
            ? $this->collectAttachments($invoice, $printData)
            : [];

        $viewData = [
            'invoice' => $invoice,
            'booking' => $invoice->booking,
            'groups' => $groups,
            'symbol' => $symbol,
            'currency' => $currency,
            'printData' => $printData,
            'logoSrc' => $this->resolveLogoSrc($invoice),
            'attachmentsSubtotal' => (float) ($groups['receipt']['total'] + $groups['additional']['total']),
            'hasAdditional' => count($groups['additional']['rows']) > 0,
            'imagesCount' => count($attachments),
            'pdfMode' => $mode,
            'usdInvoiceRows' => $this->buildRows(
                collect($printData['usd_invoice']['items'] ?? []),
                'usd',
                InvoiceCurrency::USD
            ),
            'usdInvoiceTotal' => (float) ($printData['usd_invoice']['total'] ?? 0),
            'usdInvoiceNumber' => (string) ($printData['usd_invoice']['number'] ?? ''),
        ];

        if ($mode === self::MODE_COMBINED) {
            $viewData['combinedRows'] = $this->buildRows(
                $printData['combined_items'] ?? collect(),
                'combined',
                $currency
            );
            $viewData['combinedTotal'] = (float) ($printData['combined_total'] ?? 0);
            $html = View::make('admin.bookings.booking-invoices.pdf-combined', $viewData)->render();
        } else {
            $html = View::make('admin.bookings.booking-invoices.pdf', $viewData)->render();
        }

        $tempDir = storage_path('app/mpdf-tmp');
        File::ensureDirectoryExists($tempDir);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'default_font' => 'dejavusans',
            'directionality' => 'rtl',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 8,
            'margin_bottom' => 10,
            'margin_header' => 4,
            'margin_footer' => 4,
            'tempDir' => $tempDir,
        ]);
        // RTL for Arabic text; layout tables in the blade force direction:ltr with
        // visual cell order so mPDF column-mirroring cannot flip the paper.
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetTitle($this->buildFilename($invoice, false));
        $mpdf->showImageErrors = false;
        // Allow long invoice line tables to split; keep-with-table was pushing
        // the whole block to page 2 and leaving page 1 header-only / blank.
        $mpdf->use_kwt = false;
        $mpdf->shrink_tables_to_fit = 0;
        $mpdf->WriteHTML($html);

        $added = 0;
        $skipped = 0;
        foreach ($attachments as $index => $attachment) {
            $prepared = $this->prepareImage($attachment['path']);
            if ($prepared === null) {
                $skipped++;

                continue;
            }

            $varName = 'att' . $index;
            $mpdf->imageVars[$varName] = $prepared['binary'];

            $caption = e($attachment['caption']);
            $number = e((string) $invoice->invoice_number);
            $page = '<div style="border:1px solid #1E5A8C; border-radius:6px; padding:8px; direction:rtl;">'
                . '<div style="background-color:#ffffff; border:1px solid #1E5A8C; border-radius:6px; padding:6px 10px; margin-bottom:8px; color:#000000; font-weight:bold; font-size:10.5pt; text-align:center;">'
                . 'مرفق ' . ($added + 1) . ' — ' . $caption
                . ' &nbsp;|&nbsp; فاتورة <span dir="ltr">' . $number . '</span>'
                . '</div>'
                . '<div style="text-align:center;">'
                . '<img src="var:' . $varName . '" style="width:' . $prepared['w_mm'] . 'mm; height:' . $prepared['h_mm'] . 'mm;" />'
                . '</div>'
                . '</div>';

            $mpdf->AddPage();
            $mpdf->WriteHTML('<div dir="rtl">' . $page . '</div>');
            unset($mpdf->imageVars[$varName]);
            $added++;
        }

        $content = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);

        return [
            'content' => $content,
            'filename' => $this->buildFilename($invoice),
            'images_count' => $added,
            'images_skipped' => $skipped,
        ];
    }

    public static function normalizeMode(?string $mode): string
    {
        $mode = strtolower(trim((string) $mode));

        return match ($mode) {
            self::MODE_DETAILED, 'detailed_invoice', 'i_rs' => self::MODE_DETAILED,
            self::MODE_COMBINED, 'statement', 'account_statement' => self::MODE_COMBINED,
            default => self::MODE_WITH_IMAGES,
        };
    }

    /**
     * "{company} - {invoice number} - {booking number}.pdf"
     */
    public function buildFilename(Invoice $invoice, bool $withExtension = true): string
    {
        $invoice->loadMissing('booking.company');
        $company = $invoice->booking?->company?->name;

        $parts = array_filter([
            $this->sanitizeFilePart((string) $company),
            $this->sanitizeFilePart((string) $invoice->invoice_number),
            $this->sanitizeFilePart((string) ($invoice->booking?->booking_number ?? '')),
        ], fn ($p) => $p !== '');

        $name = $parts ? implode(' - ', $parts) : 'invoice-' . $invoice->id;

        return $withExtension ? $name . '.pdf' : $name;
    }

    private function sanitizeFilePart(string $value): string
    {
        $value = preg_replace('/\s*[\\\\\/]+\s*/u', '-', $value) ?? $value;
        $value = preg_replace('/[:*?"<>|\x00-\x1F]+/u', ' ', $value) ?? $value;
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value, " .\t\n\r");

        return mb_substr($value, 0, 80);
    }

    private function resolveLogoSrc(Invoice $invoice): ?string
    {
        $privateCompany = $invoice->booking?->company?->privateCompany;
        $file = $privateCompany?->getRawOriginal('logo');

        $absolute = null;
        if (is_string($file) && $file !== '') {
            $candidate = storage_path('app/public/private_companies/' . ltrim($file, '/'));
            if (is_file($candidate)) {
                $absolute = $candidate;
            }
        }

        // Default brand logo (same as the on-screen invoice).
        if ($absolute === null) {
            $default = public_path('assets/media/logos/leader-for-trans.png');
            if (! is_file($default)) {
                return null;
            }
            $absolute = $default;
        }

        $mime = @mime_content_type($absolute) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($absolute));
    }

    /**
     * @return array<int, array{no:int, title:string, details:array<int,string>, note:?string, amount:string, has_image:bool}>
     */
    private function buildRows(Collection $items, string $section, string $currency): array
    {
        $rows = [];
        $no = 0;

        foreach ($items as $item) {
            $no++;

            if ($item instanceof BookingContainer) {
                $rows[] = [
                    'no' => $no,
                    'title' => '',
                    'cols' => 3,
                    'fields' => [
                        ['رقم الحاوية:', (string) ($item->container_no ?? ''), true],
                        ['مقاس ونوع:', (string) ($item->container?->full_name ?? ''), false],
                        ['تاريخ الخروج:', (string) ($item->resolveInvoiceExitDate() ?? ''), false],
                        ['خروج:', (string) ($item->departure?->title ?? 'N/A'), false],
                        ['وجهة:', (string) ($item->loading?->title ?? 'N/A'), false],
                        ['تعتيق:', (string) ($item->aging?->title ?? 'N/A'), false],
                    ],
                    'note' => null,
                    'amount' => InvoiceCurrency::formatLine($item, $currency),
                    'has_image' => false,
                ];

                continue;
            }

            if ($item instanceof BookingService) {
                $name = $this->safeFullName($item);
                $rows[] = [
                    'no' => $no,
                    'title' => $this->displayServiceName($name, $section),
                    'cols' => 2,
                    'fields' => [],
                    'note' => filled($item->note) ? (string) $item->note : null,
                    'amount' => InvoiceCurrency::formatLine($item, $currency),
                    'has_image' => $this->resolveServiceImagePath($item) !== null,
                ];

                continue;
            }

            if (is_object($item) && ($item->type ?? null) === 'grouped_receipt') {
                $rawKey = trim((string) preg_replace('/\bوكيل\b/u', '', (string) ($item->group_key ?? 'عام')));
                $rawKey = $rawKey !== '' ? $rawKey : 'عام';
                $desc = trim((string) preg_replace('/^(ايصالات|إيصالات)\s*/iu', '', $rawKey));
                $title = trim((string) preg_replace('/\s+/u', ' ', 'إيصالات ' . $desc));

                $egp = (float) ($item->total_price ?? 0);
                $usd = (float) ($item->usd_total ?? 0);
                if ($usd > 0 && $egp > 0) {
                    $amount = number_format($egp, 2) . ' ج.م + ' . number_format($usd, 2) . ' $';
                } elseif ($usd > 0) {
                    $amount = number_format($usd, 2) . ' $';
                } else {
                    $amount = number_format($egp, 2) . ' ' . InvoiceCurrency::symbol($currency);
                }

                $notes = (array) ($item->notes ?? []);
                $hasImage = false;
                foreach ($item->services ?? [] as $service) {
                    if ($this->resolveServiceImagePath($service) !== null) {
                        $hasImage = true;
                        break;
                    }
                }
                foreach ($item->expenses ?? [] as $expense) {
                    if ($this->resolveExpenseImagePath($expense) !== null) {
                        $hasImage = true;
                        break;
                    }
                }

                $rows[] = [
                    'no' => $no,
                    'title' => $title,
                    'cols' => 2,
                    'fields' => [],
                    'note' => $notes ? implode(' - ', $notes) : null,
                    'amount' => $amount,
                    'has_image' => $hasImage,
                ];

                continue;
            }

            if (is_object($item) && ($item->type ?? null) === 'agent_expense_attachment' && isset($item->expense)) {
                $expense = $item->expense;
                $rows[] = [
                    'no' => $no,
                    'title' => $this->expenseTitle($expense, $section),
                    'cols' => 2,
                    'fields' => [],
                    'note' => filled($expense->notes ?? null) ? (string) $expense->notes : null,
                    'amount' => InvoiceCurrency::formatLine($expense, $currency),
                    'has_image' => $this->resolveExpenseImagePath($expense) !== null,
                ];

                continue;
            }

            $rows[] = [
                'no' => $no,
                'title' => '—',
                'cols' => 2,
                'fields' => [],
                'note' => null,
                'amount' => number_format((float) ($item->price ?? 0), 2),
                'has_image' => false,
            ];
        }

        return $rows;
    }

    private function safeFullName(BookingService $service): string
    {
        try {
            return trim((string) $service->full_name);
        } catch (\Throwable $e) {
            return trim((string) ($service->service->name ?? ''));
        }
    }

    private function displayServiceName(string $fullName, string $section): string
    {
        $normalized = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', mb_strtolower($fullName, 'UTF-8'));
        $normalized = str_replace(['ى', 'ی'], 'ي', $normalized);

        if (str_contains($normalized, 'ايصال') || str_contains($normalized, 'receipt')) {
            $parts = preg_split('/(ايصالات|إيصالات)/iu', $fullName, 2, PREG_SPLIT_DELIM_CAPTURE);
            $before = trim($parts[0] ?? '');
            $after = trim($parts[2] ?? '');
            $desc = $before !== '' ? $before : ($after !== '' ? $after : 'عام');

            return 'إيصالات ' . $desc;
        }

        if ($section === 'additional') {
            if (stripos($fullName, 'بيانه') !== false || stripos($fullName, 'بيانات') !== false || stripos($fullName, 'بياته') !== false) {
                return 'خدمات بياتة';
            }

            return trim((string) preg_replace('/^الخدمة\s*:?\s*/iu', '', $fullName)) ?: $fullName;
        }

        return $fullName !== '' ? $fullName : '—';
    }

    private function expenseTitle(object $expense, string $section): string
    {
        $fullName = trim(($expense->service->name ?? '') . ' ' . ($expense->service->serviceCategory?->title ?? ''));
        if ($fullName === '') {
            $fullName = (string) ($expense->title ?? 'خدمات بياتة');
        }
        $fullName = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/إيصالات\s*وكيل|ايصالات\s*وكيل|إيصال\s*\(?\s*وكيل\s*\)?/iu', '', $fullName)));
        if ($fullName === '') {
            $fullName = 'خدمات بياتة';
        }

        $normalized = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', mb_strtolower($fullName, 'UTF-8'));
        if ($section === 'receipt' || str_contains($normalized, 'ايصال')) {
            $parts = preg_split('/(ايصالات|إيصالات|ايصال|إيصال)/iu', $fullName, 2, PREG_SPLIT_DELIM_CAPTURE);
            $before = trim($parts[0] ?? '');
            $after = trim($parts[2] ?? '');
            $desc = $before !== '' ? $before : ($after !== '' ? $after : 'عام');
            $desc = trim((string) preg_replace('/\bوكيل\b/u', '', $desc));

            return trim((string) preg_replace('/\s+/u', ' ', 'إيصالات ' . ($desc !== '' ? $desc : 'عام')));
        }

        return $fullName;
    }

    /**
     * @return array<int, array{path:string, caption:string}>
     */
    private function collectAttachments(Invoice $invoice, array $printData): array
    {
        $out = [];
        $seen = [];

        $push = function (?string $path, string $caption) use (&$out, &$seen) {
            if ($path === null) {
                return;
            }
            $real = realpath($path) ?: $path;
            if (isset($seen[$real])) {
                return;
            }
            $seen[$real] = true;
            $out[] = ['path' => $path, 'caption' => $caption];
        };

        $sections = [
            'tax' => $printData['tax']['items'] ?? [],
            'receipt' => $printData['receipt']['items'] ?? [],
            'additional' => $printData['additional']['items'] ?? [],
            'usd' => $printData['usd_invoice']['items'] ?? [],
        ];

        foreach ($sections as $sectionKey => $sectionItems) {
            foreach ($sectionItems as $item) {
                if ($item instanceof BookingService) {
                    $this->pushServiceReceiptImages(
                        $item,
                        $this->displayServiceName($this->safeFullName($item), $sectionKey),
                        $push
                    );

                    continue;
                }

                if (is_object($item) && ($item->type ?? null) === 'grouped_receipt') {
                    $label = 'إيصالات ' . trim((string) preg_replace('/^(ايصالات|إيصالات)\s*/iu', '', (string) ($item->group_key ?? '')));
                    foreach ($item->services ?? [] as $service) {
                        $this->pushServiceReceiptImages($service, $label, $push);
                    }
                    foreach ($item->expenses ?? [] as $expense) {
                        $this->pushExpenseReceiptImages($expense, $label, $push);
                    }

                    continue;
                }

                if (is_object($item) && ($item->type ?? null) === 'agent_expense_attachment' && isset($item->expense)) {
                    $this->pushExpenseReceiptImages(
                        $item->expense,
                        $this->expenseTitle($item->expense, $sectionKey),
                        $push
                    );
                }
            }
        }

        $this->collectBookingPaperAttachments($invoice, $push);

        return $out;
    }

    /**
     * Append booking paper/document images (agent-assigned + admin uploads), skipping hidden papers.
     *
     * @param  callable(?string, string): void  $push
     */
    private function collectBookingPaperAttachments(Invoice $invoice, callable $push): void
    {
        $booking = $invoice->booking;
        if (! $booking) {
            return;
        }

        $overrides = app(InvoicePrintOverrideService::class);
        $papers = $booking->relationLoaded('bookingPapers')
            ? $booking->bookingPapers
            : $booking->bookingPapers()->with('images')->orderBy('id')->get();

        foreach ($papers as $paper) {
            if (! $paper instanceof BookingPaper) {
                continue;
            }

            if ($overrides->isPaperHidden($invoice, (int) $paper->id)) {
                continue;
            }

            $caption = $paper->displayTypeLabel();
            $images = $paper->relationLoaded('images') ? $paper->images : $paper->images()->orderBy('id')->get();

            foreach ($images as $image) {
                $push($this->resolvePaperImagePath($image), $caption);
            }
        }
    }

    private function resolvePaperImagePath(object $image): ?string
    {
        // Prefer attributes[] — getRawOriginal is empty on unsaved models, and the
        // Image accessor returns a public URL unsuitable for mPDF file reads.
        $raw = null;
        if (method_exists($image, 'getAttributes')) {
            $raw = $image->getAttributes()['image'] ?? null;
        }
        if ((! is_string($raw) || trim($raw) === '') && method_exists($image, 'getRawOriginal')) {
            $raw = $image->getRawOriginal('image');
        }
        if ((! is_string($raw) || trim($raw) === '') && isset($image->image) && is_string($image->image)
            && ! preg_match('#^https?://#i', $image->image)
        ) {
            $raw = $image->image;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $raw)) {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', $raw), '/');
        if (! str_contains($relative, '/')) {
            $relative = 'booking_papers/' . $relative;
        }

        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return null;
        }

        $candidates = [
            storage_path('app/public/' . $relative),
            public_path('storage/' . $relative),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Primary `image` column plus every extra morph image uploaded from the dashboard/app.
     *
     * @param  callable(?string, string): void  $push
     */
    private function pushServiceReceiptImages(object $service, string $caption, callable $push): void
    {
        $push($this->resolveServiceImagePath($service), $caption);

        foreach ($this->extraReceiptImages($service) as $image) {
            $push($this->resolveStoredImagePath($this->rawImageValue($image), ['services']), $caption);
        }
    }

    /**
     * Primary expense image plus every extra morph image.
     *
     * @param  callable(?string, string): void  $push
     */
    private function pushExpenseReceiptImages(object $expense, string $caption, callable $push): void
    {
        $push($this->resolveExpenseImagePath($expense), $caption);

        foreach ($this->extraReceiptImages($expense) as $image) {
            $push($this->resolveStoredImagePath($this->rawImageValue($image), ['expenses']), $caption);
        }
    }

    /**
     * @return iterable<int, object>
     */
    private function extraReceiptImages(object $model): iterable
    {
        try {
            if (method_exists($model, 'relationLoaded') && $model->relationLoaded('images')) {
                return $model->images ?? [];
            }
            if (method_exists($model, 'images')) {
                return $model->images()->orderBy('id')->get();
            }
        } catch (\Throwable $e) {
            return [];
        }

        return [];
    }

    private function rawImageValue(object $image): ?string
    {
        if (method_exists($image, 'getAttributes')) {
            $raw = $image->getAttributes()['image'] ?? null;
            if (is_string($raw) && trim($raw) !== '') {
                return $raw;
            }
        }
        if (method_exists($image, 'getRawOriginal')) {
            $raw = $image->getRawOriginal('image');
            if (is_string($raw) && trim($raw) !== '') {
                return $raw;
            }
        }

        $raw = $image->image ?? null;

        return is_string($raw) ? $raw : null;
    }

    private function resolveServiceImagePath(object $service): ?string
    {
        $raw = null;
        if (method_exists($service, 'getAttributes')) {
            $raw = $service->getAttributes()['image'] ?? null;
        }
        if ((! is_string($raw) || trim($raw) === '') && method_exists($service, 'getRawOriginal')) {
            $raw = $service->getRawOriginal('image');
        }

        return $this->resolveStoredImagePath(is_string($raw) ? $raw : null, ['services']);
    }

    private function resolveExpenseImagePath(object $expense): ?string
    {
        $raw = null;
        if (method_exists($expense, 'getAttributes')) {
            $raw = $expense->getAttributes()['image_agent_expenses'] ?? null;
        }
        if ((! is_string($raw) || trim($raw) === '') && method_exists($expense, 'getRawOriginal')) {
            $raw = $expense->getRawOriginal('image_agent_expenses');
        }

        return $this->resolveStoredImagePath(is_string($raw) ? $raw : null, ['expenses']);
    }

    /**
     * @param  array<int, string>  $folderHints
     */
    private function resolveStoredImagePath(?string $raw, array $folderHints): ?string
    {
        if (! is_string($raw) || trim($raw) === '' || preg_match('#^https?://#i', $raw)) {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', $raw), '/');
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return null;
        }

        $candidates = [];
        if (str_contains($relative, '/')) {
            $candidates[] = storage_path('app/public/' . $relative);
            $candidates[] = public_path('storage/' . $relative);
            $candidates[] = public_path('Admin/images/' . $relative);
        }

        $name = basename($relative);
        foreach ($folderHints as $folder) {
            $folder = trim($folder, '/');
            $candidates[] = storage_path('app/public/' . $folder . '/' . $name);
            $candidates[] = public_path('storage/' . $folder . '/' . $name);
            $candidates[] = public_path('Admin/images/' . $folder . '/' . $name);
        }

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Downscale, auto-rotate and re-encode as JPEG so the final PDF stays reasonably small.
     *
     * @return array{binary:string, w_mm:float, h_mm:float}|null
     */
    private function prepareImage(string $path): ?array
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        try {
            $data = @file_get_contents($path);
            if ($data === false || $data === '') {
                return null;
            }

            $src = @imagecreatefromstring($data);
            unset($data);
            if (! $src) {
                return null;
            }

            if (function_exists('exif_read_data') && preg_match('/\.jpe?g$/i', $path)) {
                $exif = @exif_read_data($path);
                $orientation = (int) ($exif['Orientation'] ?? 1);
                $angle = match ($orientation) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                if ($angle !== 0) {
                    $rotated = @imagerotate($src, $angle, 0);
                    if ($rotated) {
                        imagedestroy($src);
                        $src = $rotated;
                    }
                }
            }

            $w = imagesx($src);
            $h = imagesy($src);
            if ($w < 1 || $h < 1) {
                imagedestroy($src);

                return null;
            }

            $scale = min(1.0, self::IMAGE_MAX_PX / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));

            $dst = imagecreatetruecolor($nw, $nh);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);

            ob_start();
            imagejpeg($dst, null, 82);
            $binary = (string) ob_get_clean();
            imagedestroy($dst);

            if ($binary === '') {
                return null;
            }

            $ratio = min(self::PAGE_MAX_W_MM / $nw, self::PAGE_MAX_H_MM / $nh);

            return [
                'binary' => $binary,
                'w_mm' => round($nw * $ratio, 1),
                'h_mm' => round($nh * $ratio, 1),
            ];
        } catch (\Throwable $e) {
            Log::warning('Invoice PDF: image skipped', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
