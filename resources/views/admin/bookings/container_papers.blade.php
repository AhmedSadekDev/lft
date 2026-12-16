@extends('layouts.admin')
@section('content')
    <!--begin::Card-->
    <div class="card card-custom gutter-b">
        <div class="card-header">
            <div class="card-title">
                {{ __('admin.papers') }}
            </div>
            <div class="mt-3">
                <a href="{{ route('bookings.show', $booking->id) }}" class="btn btn-secondary float-right">
                    {{ __('main.back') }}
                </a>
            </div>
        </div>

        <div class="card-body">
            <div class="row">
                @foreach ($booking_papers as $paper)
                    @php
                        $isHiddenFromPdf = in_array((int) $paper->id, $hiddenPaperIds ?? [], true);
                    @endphp
                    <div class="col-md-4">
                        <div class="card card-custom gutter-b">
                            <div class="card-body">
                                <div class="row">
                                    @forelse ($paper->images as $paperImage)
                                        <div class="col-md-12 mb-3">
                                            <a href="{{ $paperImage->image }}" target="_blank" rel="noopener">
                                                <img src="{{ $paperImage->image }}" class="img-fluid" alt="">
                                            </a>
                                        </div>
                                    @empty
                                        <div class="col-md-12 text-muted">لا توجد صورة</div>
                                    @endforelse
                                    <div class="col-md-12 text-center">
                                        <span class="font-weight-bold d-block mb-2">{{ $paper->displayTypeLabel() }}</span>
                                        @if (!empty($invoice) && !empty($printOverridesSupported))
                                            <form action="{{ route('bookings.papers.toggle_invoice_pdf', $paper->id) }}"
                                                  method="POST">
                                                @csrf
                                                <input type="hidden" name="hidden" value="{{ $isHiddenFromPdf ? 0 : 1 }}">
                                                <button type="submit"
                                                        class="btn btn-sm {{ $isHiddenFromPdf ? 'btn-warning' : 'btn-outline-secondary' }}">
                                                    @if ($isHiddenFromPdf)
                                                        مخفية من فاتورة PDF — إظهار
                                                    @else
                                                        إخفاء من فاتورة PDF
                                                    @endif
                                                </button>
                                            </form>
                                        @elseif (empty($invoice))
                                            <small class="text-muted">إخفاء من PDF يتفعّل بعد إنشاء الفاتورة</small>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
