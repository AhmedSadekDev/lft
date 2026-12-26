<?php

namespace App\Models;

use App\Support\BankSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bank extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'craeted_at', 'updated_at'];

    public function bankTrnsaction()
    {
        return $this->hasMany(BankTrnsaction::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(BankInstitution::class, 'institution_id');
    }

    public function balance()
    {
        return $this->bankTrnsaction->where('type', 1)->sum('amount') - $this->bankTrnsaction->where('type', 0)->sum('amount');
    }

    public function scopeForTransfers(Builder $query, ?string $currency): Builder
    {
        if (! $currency || ! BankSchema::ready()) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($currency) {
            $inner->where('currency', $currency)
                ->orWhereNull('currency')
                ->orWhere('currency', '');
        });
    }

    public static function optionLabels(?string $currency = null): array
    {
        return static::query()
            ->when(BankSchema::ready(), fn (Builder $query) => $query->with('institution'))
            ->forTransfers($currency)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (self $bank) => [$bank->id => $bank->optionLabel()])
            ->all();
    }

    public function optionLabel(): string
    {
        $label = $this->displayName();
        $balance = $this->currency === 'USD'
            ? number_format((float) ($this->amount_usd ?? 0), 2) . ' $'
            : number_format((float) $this->amount, 2);

        return $label . ' (' . $balance . ')';
    }

    public function displayName(): string
    {
        if (! BankSchema::ready()) {
            return (string) $this->name;
        }

        $parts = array_filter([
            $this->institution?->name,
            $this->account_holder ?: null,
            $this->currencyLabel(),
            $this->account_number ?: null,
        ]);

        return $parts ? implode(' — ', $parts) : (string) $this->name;
    }

    public function currencyLabel(): ?string
    {
        return match ($this->currency) {
            'USD' => 'دولار',
            'EGP' => 'جنيه',
            default => null,
        };
    }

    public function ledgerBalance(): float
    {
        if ($this->currency === 'USD') {
            return round((float) ($this->amount_usd ?? 0), 2);
        }

        return round((float) $this->amount, 2);
    }

    public function refreshStoredName(): void
    {
        if (! BankSchema::ready()) {
            return;
        }

        $this->name = $this->displayName();
    }
}
