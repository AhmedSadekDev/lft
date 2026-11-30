<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hi-Freight sheet fields for one reefer truck (a booking container of a type-4 booking).
 */
class BookingContainerReeferDetail extends Model
{
    protected $table = 'booking_container_reefer_details';

    protected $guarded = ['id'];

    /** Editable fields => Arabic label (order = form order). */
    public static function fields(): array
    {
        return [
            'permit_number' => 'رقم إذن الشحن',
            'destination_country' => 'دولة الوصول',
            'foreign_trailer' => 'الديل الأجنبي',
            'trailer_number' => 'رقم المقطورة',
            'driver_passport' => 'جواز السائق',
            'driver_phone' => 'تليفون السائق',
            'data_logger_1' => 'داتا لوجر 1',
            'data_logger_2' => 'داتا لوجر 2',
            'certificate_no' => 'رقم الشهادة',
            'bol_number' => 'رقم البوليصة الخارجية',
            'departure_port' => 'ميناء المغادرة (سفاجا / نويبع)',
            'disbursed_note' => 'ملاحظة الصرف',
        ];
    }

    public function bookingContainer(): BelongsTo
    {
        return $this->belongsTo(BookingContainer::class);
    }
}
