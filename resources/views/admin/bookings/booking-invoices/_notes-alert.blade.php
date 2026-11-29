@php
    $bookingNotes = \App\Models\Note::forBooking($booking)->orderByDesc('id')->get();
@endphp
@if ($bookingNotes->isNotEmpty())
    <div class="alert alert-warning d-flex align-items-start mb-5" role="alert" style="direction: rtl;">
        <i class="fas fa-sticky-note mt-1 ml-3" style="font-size: 1.4rem;"></i>
        <div class="flex-grow-1">
            <div class="font-weight-bold mb-2">
                يوجد {{ $bookingNotes->count() }} ملاحظة على هذا الحجز
                <a href="{{ route('bookings.booking_notes', $booking->id) }}" target="_blank" class="btn btn-sm btn-warning mr-2">
                    عرض الملاحظات بالكامل
                </a>
            </div>
            <ul class="mb-0 pr-3">
                @foreach ($bookingNotes->take(3) as $bookingNote)
                    <li>
                        {{ \Illuminate\Support\Str::limit($bookingNote->notes ?: '(صورة مرفقة)', 140) }}
                        <small class="text-muted">— {{ $bookingNote->attacher_name }}</small>
                    </li>
                @endforeach
                @if ($bookingNotes->count() > 3)
                    <li class="text-muted">... و{{ $bookingNotes->count() - 3 }} ملاحظات أخرى</li>
                @endif
            </ul>
        </div>
    </div>
@endif
