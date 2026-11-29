@extends("layouts.admin")
@section("content")
    @php $canEditNotes = auth()->user()->hasPermissionTo('bookings.update'); @endphp

    <!--begin::Card-->
    <div class="card card-custom gutter-b">
        <div class="card-header">
            <div class="card-title">
                الملاحظات — حجز رقم {{ $booking->booking_number ?? $booking->id }}
                <span class="badge badge-secondary mr-2">{{ $notes->count() }}</span>
            </div>
            <div class="card-toolbar">
                <a href="{{ route('bookings.index') }}" class="btn btn-sm btn-light">
                    <i class="fas fa-arrow-right"></i> رجوع للحجوزات
                </a>
            </div>
        </div>

        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0 pr-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($canEditNotes)
                <form action="{{ route('bookings.booking_notes.store', $booking->id) }}" method="POST" enctype="multipart/form-data"
                    class="border rounded p-3 mb-6">
                    @csrf
                    <h6 class="font-weight-bold mb-3"><i class="fas fa-plus-circle text-primary"></i> إضافة ملاحظة جديدة</h6>
                    <div class="form-group">
                        <label for="note_text">نص الملاحظة</label>
                        <textarea name="notes" id="note_text" rows="3" maxlength="5000" class="form-control"
                            placeholder="اكتب الملاحظة هنا...">{{ old('notes') }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="note_images">صور (اختياري — حتى 10 صور)</label>
                        <input type="file" name="images[]" id="note_images" class="form-control-file" accept="image/*" multiple>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ الملاحظة
                    </button>
                </form>
            @endif

            <div class="row">
                @forelse ($notes as $note)
                    <div class="col-md-4">
                        <div class="card card-custom gutter-b border">
                            <div class="card-body">
                                @if ($note->images->isNotEmpty())
                                    <div class="image-gallery mb-3">
                                        @foreach ($note->images as $image)
                                            <a href="{{ $image->image }}" target="_blank" rel="noopener">
                                                <img src="{{ $image->image }}" class="img-fluid mb-2 rounded" alt="image">
                                            </a>
                                        @endforeach
                                    </div>
                                @endif

                                @if (filled($note->notes))
                                    <div class="note-content mb-3">
                                        <h6><strong>الملاحظة:</strong></h6>
                                        <p style="white-space: pre-line;">{{ $note->notes }}</p>
                                    </div>
                                @endif

                                <div class="note-owner text-muted small">
                                    <div>
                                        <strong>صاحب الملاحظة:</strong> {{ $note->attacher_name }}
                                        @if ($note->attacher_role_label)
                                            <span class="badge badge-light">{{ $note->attacher_role_label }}</span>
                                        @endif
                                    </div>
                                    <div><strong>التاريخ:</strong> {{ $note->created_at ? $note->created_at->format('Y-m-d H:i') : '—' }}</div>
                                </div>

                                @if ($canEditNotes)
                                    <form action="{{ route('bookings.booking_notes.destroy', [$booking->id, $note->id]) }}" method="POST"
                                        class="mt-3" onsubmit="return confirm('هل تريد حذف هذه الملاحظة؟');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-light-danger">
                                            <i class="fas fa-trash"></i> حذف
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="text-center text-muted py-10">لا توجد ملاحظات على هذا الحجز.</div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
@endsection
