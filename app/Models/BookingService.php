<?php

namespace App\Models;

use App\Services\AgentImageUploadService;
use App\Support\InvoiceCurrency;
use App\Traits\FileAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;
use App\Models\User;

class BookingService extends Model
{
    use HasFactory, FileAttributes;
    protected $imageFolder = 'services';
    protected $fillable = [
        'booking_id',
        'service_id',
        'note',
        'price',
        'currency',
        'foreign_amount',
        'exchange_rate',
        'image',
        'service_data', // TODO: HANDLE WHEN THESE SHLD BE ADDED
        'vault_id',
        'bank_id',
        'payment_type', // vault, bank, agent, supplier
        'agent_id',
        'supplier_id',
        'supplier_invoice_number',
        'created_by',
        'updated_by',
    ];

    /**
     * Extra receipt images (primary still lives in the `image` column).
     */
    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    /**
     * Primary receipt URL followed by every additional image URL.
     *
     * @return array<int, string>
     */
    public function allImageUrls(): array
    {
        $urls = [];
        $primary = $this->getRawOriginal('image');
        if (! empty($primary)) {
            $url = $this->image;
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }

        try {
            $extra = $this->relationLoaded('images') ? $this->images : $this->images()->get();
        } catch (\Throwable $e) {
            $extra = collect();
        }
        foreach ($extra as $image) {
            if (! empty($image->image)) {
                $urls[] = $image->image;
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * Store dashboard receipt uploads: primary `image` column + extra morph images.
     *
     * @param  array<int, UploadedFile>|UploadedFile|null  $extraFiles
     */
    public function storeUploadedReceiptImages(?UploadedFile $primary, $extraFiles = null): void
    {
        $uploader = app(AgentImageUploadService::class);
        $folder = 'services';

        if ($primary instanceof UploadedFile) {
            $stored = $uploader->storeUploadedFile($primary, $folder, AgentImageUploadService::STORAGE_DISK);
            if (! ($stored['ok'] ?? false)) {
                throw new \RuntimeException($stored['error'] ?? 'فشل رفع صورة الإيصال');
            }
            $this->image = $stored['filename'];
            $this->save();
        }

        $files = [];
        if ($extraFiles instanceof UploadedFile) {
            $files = [$extraFiles];
        } elseif (is_array($extraFiles)) {
            $files = array_values(array_filter($extraFiles, fn ($f) => $f instanceof UploadedFile));
        }

        foreach ($files as $file) {
            $stored = $uploader->storeUploadedFile($file, $folder, AgentImageUploadService::STORAGE_DISK);
            if (! ($stored['ok'] ?? false)) {
                throw new \RuntimeException($stored['error'] ?? 'فشل رفع صور الإيصال');
            }
            Image::create([
                'image' => $stored['path'],
                'imageable_id' => $this->id,
                'imageable_type' => self::class,
            ]);
        }
    }

    protected $attributes = [
        'currency' => InvoiceCurrency::EGP,
    ];

    protected $casts = [
        'price' => 'float',
        'foreign_amount' => 'float',
        'exchange_rate' => 'float',
    ];

    public function isUsd(): bool
    {
        return InvoiceCurrency::isUsd($this->currency ?? InvoiceCurrency::EGP);
    }

    public function egpAmount(): float
    {
        return round((float) ($this->price ?? 0), 2);
    }

    public function invoiceAmount(?string $invoiceCurrency = InvoiceCurrency::EGP): float
    {
        return InvoiceCurrency::invoiceLineAmount($this, $invoiceCurrency);
    }

    public function formattedMoney(?string $invoiceCurrency = InvoiceCurrency::EGP): string
    {
        return InvoiceCurrency::formatLine($this, $invoiceCurrency);
    }

    /**
     * رابط صورة الإيصال (مجلد public disk: storage/app/public/services)
     */
    public function getImageAttribute($value): ?string
    {
        $filename = $value ?? $this->attributes['image'] ?? null;
        if ($filename === null || $filename === '') {
            return null;
        }
        if (is_string($filename) && preg_match('#^https?://#i', $filename)) {
            return $filename;
        }
        $folder = trim($this->imageFolder ?? 'services', '/');
        $name = basename(str_replace('\\', '/', $filename));
        $relative = $folder . '/' . $name;

        return asset('storage/' . $relative);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    /** DEPRECATED: Get it through the service.service_category instead */
    public function serviceCategory()
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    public function getFullNameAttribute()
    {
        return $this->service->name
            . ' '
            . $this->service->serviceCategory->title;
    }

    public function vault()
    {
        return $this->belongsTo(Vault::class);
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getResponsibleNameAttribute(): ?string
    {
        return $this->agent?->name ?: $this->creator?->name;
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function agent()
    {
        return $this->belongsTo(Agent::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receipt()
    {
        return $this->hasOne(Receipt::class, 'booking_service_id');
    }
}
