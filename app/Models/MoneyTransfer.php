<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MoneyTransfer extends Model
{
    use HasFactory;

    const fromDashboard = 1;
    const transferAgent = 2;
    const deliveryPolicy = 3;
    const settle = 4;
    const officeCommission = 5; // دخان المكتب
    /** إرجاع مندوب → خزنة بانتظار موافقة الحسابات (بدون عمود approval — type فقط). */
    const vaultReturnPending = 6;
    const carPayment = 7; // سداد سيارة
    const supplierPayment = 8; // سداد مورد
    /** إرجاع مندوب → خزنة بعد موافقة الحسابات. */
    const vaultReturnApproved = 9;

    protected $guarded = [];

    public function transferer()
    {
        return $this->morphTo();
    }
    /** Agent who handed over the custody; only meaningful when transferer_type is Agent. */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'transferer_id');
    }
    public function transfered()
    {
        return $this->morphTo();
    }

    public function delivery_policy()
    {
        return $this->belongsTo(DeliveryPolicy::class);
    }

    public function getCreatedAtAttribute($value)
    {
        return date('Y-m-d', strtotime($value));
    }
    public function getTitleAttribute()
    {
        if ($this->type == self::officeCommission) {
            return __('main.office_commission') . '   -   ' . ($this->transfered?->name ?? "");
        }

        if ($this->type == self::settle) {
            return __('main.settle_delivery_policy') . '   -   ' . ($this->transfered?->name ?? "");
        }

        if ($this->type == self::deliveryPolicy) {
            return __('main.custody_transfer') . '   -   ' . ($this->transfered?->name ?? "");
        }

        if ((int) $this->type === self::vaultReturnPending) {
            $title = __('main.transfer_to_vault') . '   -   ' . ($this->transferer?->name ?? '') . ' (بانتظار المراجعة)';
            if ($this->notes) {
                $title .= '   -   ' . $this->notes;
            }

            return $title;
        }

        if ((int) $this->type === self::vaultReturnApproved) {
            $title = __('main.transfer_to_vault') . '   -   ' . ($this->transferer?->name ?? '');
            if ($this->notes) {
                $title .= '   -   ' . $this->notes;
            }

            return $title;
        }

        if ($this->type == self::transferAgent) {
            // If transfered is null or same as transferer, it's a vault transfer
            if (!$this->transfered || $this->transfered_id == $this->transferer_id) {
                $title = __('main.transfer_to_vault') . '   -   ' . ($this->transferer?->name ?? "");
                if ($this->notes) {
                    $title .= '   -   ' . $this->notes;
                }
                return $title;
            }
            return __('main.transfer_to_agent') . '   -   ' . ($this->transfered?->name ?? "");
        }

        if ($this->type == self::supplierPayment) {
            $supplierName = $this->transfered?->supplier?->name ?? '';
            $title = 'سداد مورد' . ($supplierName !== '' ? '   -   ' . $supplierName : '');
            if ($this->notes) {
                $title .= '   -   ' . $this->notes;
            }
            return $title;
        }

        if ($this->type == self::carPayment) {
            return 'سداد سيارة' . '   -   ' . ($this->transfered?->name ?? '');
        }

        return __('main.custody_transfer') . '   -   ' . ($this->transfered?->name ?? "");
    }

}
