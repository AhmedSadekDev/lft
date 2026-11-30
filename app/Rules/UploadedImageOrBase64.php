<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Http\UploadedFile;

/**
 * One item of a multi-image field (images[]): either an uploaded file or a base64 image string.
 */
class UploadedImageOrBase64 implements Rule
{
    /** @var array<int, string> */
    private array $extensions;

    private int $maxKilobytes;

    private string $failure = 'الصورة غير صالحة.';

    public function __construct(int $maxKilobytes = 10000, bool $allowPdf = false)
    {
        $this->maxKilobytes = $maxKilobytes;
        $this->extensions = ['png', 'jpg', 'jpeg', 'webp', 'gif'];
        if ($allowPdf) {
            $this->extensions[] = 'pdf';
        }
    }

    public function passes($attribute, $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if ($value instanceof UploadedFile) {
            if (! $value->isValid()) {
                $this->failure = 'تعذر رفع إحدى الصور.';

                return false;
            }

            $extension = strtolower((string) ($value->guessExtension() ?: $value->getClientOriginalExtension()));
            if ($extension === 'jpe') {
                $extension = 'jpg';
            }
            if (! in_array($extension, $this->extensions, true)) {
                $this->failure = 'صيغة الملف غير مدعومة (' . implode(', ', $this->extensions) . ').';

                return false;
            }

            if ($value->getSize() > $this->maxKilobytes * 1024) {
                $this->failure = 'حجم الصورة يجب ألا يتجاوز ' . $this->maxKilobytes . ' كيلوبايت.';

                return false;
            }

            return true;
        }

        // base64 payloads are decoded/validated by AgentImageUploadService.
        return is_string($value);
    }

    public function message(): string
    {
        return $this->failure;
    }
}
