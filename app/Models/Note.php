<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Note extends Model
{
    use HasFactory;
    protected $table = 'notes';

    protected $guarded = [];

    public function attacher(){
        return $this->belongsTo($this->attacher_type,"attacher_id");
    }

    public function getAttacherNameAttribute(): string
    {
        try {
            if (empty($this->attacher_type) || ! class_exists($this->attacher_type)) {
                return '—';
            }

            return (string) ($this->attacher?->name ?? '—');
        } catch (\Throwable $e) {
            return '—';
        }
    }

    public function getAttacherRoleLabelAttribute(): string
    {
        return match ($this->attacher_type) {
            User::class => 'الداشبورد',
            Agent::class => 'مندوب',
            Superagent::class => 'مشرف',
            default => '',
        };
    }

    /**
     * Notes attached to a booking itself or to any of its containers (agent-app notes).
     */
    public static function forBooking(Booking $booking)
    {
        $containerIds = BookingContainer::where('booking_id', $booking->id)->pluck('id');

        return static::query()
            ->where(function ($q) use ($booking, $containerIds) {
                $q->where(function ($q) use ($booking) {
                    $q->where('attached_type', Booking::class)->where('attached_id', $booking->id);
                });
                if ($containerIds->isNotEmpty()) {
                    $q->orWhere(function ($q) use ($containerIds) {
                        $q->where('attached_type', BookingContainer::class)->whereIn('attached_id', $containerIds);
                    });
                }
            });
    }

    /**
     * Map of booking_id => notes count for the given bookings (one query, no N+1).
     *
     * @param  iterable<Booking>  $bookings  must have bookingContainers loaded
     * @return array<int,int>
     */
    public static function countsForBookings(iterable $bookings): array
    {
        $bookingIds = [];
        $containerToBooking = [];
        foreach ($bookings as $booking) {
            $bookingIds[] = $booking->id;
            foreach ($booking->bookingContainers as $container) {
                $containerToBooking[$container->id] = $booking->id;
            }
        }
        if (empty($bookingIds)) {
            return [];
        }

        $rows = static::query()
            ->selectRaw('attached_type, attached_id, COUNT(*) as aggregate')
            ->where(function ($q) use ($bookingIds, $containerToBooking) {
                $q->where(function ($q) use ($bookingIds) {
                    $q->where('attached_type', Booking::class)->whereIn('attached_id', $bookingIds);
                });
                if (! empty($containerToBooking)) {
                    $q->orWhere(function ($q) use ($containerToBooking) {
                        $q->where('attached_type', BookingContainer::class)
                            ->whereIn('attached_id', array_keys($containerToBooking));
                    });
                }
            })
            ->groupBy('attached_type', 'attached_id')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $bookingId = $row->attached_type === Booking::class
                ? (int) $row->attached_id
                : ($containerToBooking[(int) $row->attached_id] ?? null);
            if ($bookingId !== null) {
                $counts[$bookingId] = ($counts[$bookingId] ?? 0) + (int) $row->aggregate;
            }
        }

        return $counts;
    }

    public function getDateAttribute(){
        return $this->created_at ? Carbon::parse($this->created_at)->format('Y-m-d') : "";
    }

    public function getTimeAttribute(){
        return $this->created_at ? Carbon::parse($this->created_at)->format('g:i a') : "";
    }
    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }
}
