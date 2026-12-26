<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\FileAttributes;
use Illuminate\Support\Facades\Schema;
use Spatie\Translatable\HasTranslations;

class Setting extends Model
{
    use HasFactory, FileAttributes, HasTranslations;
    protected $logoFolder = 'settings';

    protected $fillable =[
        'phone',
        'email',
        'address',
        'whatsapp',
        'facebook',
        'twitter',
        'linkedin',
        'instagram',
        'logo'
    ];

    public $translatable = ['address'];

    public function publicAddress(?string $locale = null): ?string
    {
        $value = $this->translatedAddress($locale ?: app()->getLocale(), true);

        return $value !== '' ? $value : null;
    }

    public function translatedAddress(string $locale, bool $useFallback = false): string
    {
        if (!Schema::hasColumn($this->getTable(), 'address')) {
            return '';
        }

        return trim((string) ($this->getTranslation('address', $locale, $useFallback) ?: ''));
    }


    /*
    |--------------------------------------------------------------------------
    | MUTATORS
    |--------------------------------------------------------------------------
    */
    public function getLogoAttribute($value)
    {
        return asset('/storage/'.$this->logoFolder . '/' . $value);
    }

}
