{{-- Reefer data for a booking page: one block per truck (booking container). --}}
@php
    $canManageReefer = has_app_permission('reefer_trips.manage');
    $reeferDetailFields = \App\Models\BookingContainerReeferDetail::fields();
    $reeferDetailsReady = \App\Services\ReeferOrderService::detailsTableReady();
@endphp

<div class="booking-section-card" id="reefer-panels">
    <div class="booking-section-head booking-section-head--blue">
        <h2 class="booking-section-title">
            <span class="booking-section-icon booking-section-icon--blue"><i class="fas fa-snowflake"></i></span>
            بيانات البراد ومساره
        </h2>
        <span class="booking-section-badge">{{ $reeferPanels->count() }}</span>
    </div>
    <div class="booking-section-body" style="direction:rtl">
        @if ($errors->any() && old('_reefer_container'))
            <div class="alert alert-danger"><ul class="mb-0 pr-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        @foreach ($reeferPanels as $panel)
            @php
                $container = $panel['container'];
                $policy = $panel['policy'];
                $info = $panel['info'];
                $timeline = $panel['timeline'];
                $history = $panel['history'];
                // Re-fill submitted values only in the block that was submitted.
                $isSubmitted = (string) old('_reefer_container') === (string) $container->id;
                $field = fn ($name) => $isSubmitted ? old($name, $info[$name] ?? '') : ($info[$name] ?? '');
            @endphp

            <div id="reefer-container-{{ $container->id }}" class="mb-10 pb-6 {{ ! $loop->last ? 'border-bottom' : '' }}">
                <div class="d-flex flex-wrap align-items-center justify-content-between mb-4" style="gap:8px;">
                    <h4 class="font-weight-bolder mb-0">
                        براد — حاوية {{ $container->container_no ?: '#'.$container->id }}
                        @if ($info['current_status'])
                            <span class="badge badge-light-success mr-2">{{ $info['current_status'] }}</span>
                        @endif
                    </h4>
                    <div style="gap:8px;" class="d-flex flex-wrap">
                        @if (has_app_permission('follow_ups.index'))
                            <a href="{{ route('follow_ups.show', array_filter(['booking_container_id' => $container->id, 'delivery_policy_id' => $policy?->id])) }}" class="btn btn-sm btn-light-primary">سجل المتابعة</a>
                        @endif
                        @if ($policy)
                            <a href="{{ route('bookings.delivery_policy_land_bol', $policy->id) }}" target="_blank" class="btn btn-sm btn-light-warning">
                                <i class="fas fa-print"></i> {{ __('main.land_bill_of_lading') }}
                            </a>
                        @endif
                    </div>
                </div>

                {{-- Data owned by the delivery policy (edited in its own screen) --}}
                <h6 class="font-weight-bolder mb-3">بيانات البوليصة</h6>
                <div class="row mb-5">
                    <div class="col-md-3 mb-2"><strong>رقم الحاوية:</strong> {{ $container->container_no ?: '—' }}</div>
                    <div class="col-md-3 mb-2"><strong>التحميل:</strong> {{ $container->loading?->title ?? '—' }}</div>
                    <div class="col-md-3 mb-2"><strong>الوصول:</strong> {{ $container->aging?->title ?? '—' }}</div>
                    <div class="col-md-3 mb-2"><strong>السائق:</strong> {{ $info['driver_name'] ?: '—' }}</div>
                    <div class="col-md-3 mb-2"><strong>العربية:</strong> {{ $info['car_number'] ?: '—' }}</div>
                    <div class="col-md-3 mb-2"><strong>عهدة EGP:</strong> {{ $policy ? number_format((float) $info['custody_egp'], 2) : '—' }}</div>
                    <div class="col-md-3 mb-2"><strong>عهدة USD:</strong> {{ $info['custody_usd'] !== null ? '$'.number_format($info['custody_usd'], 2) : '—' }}</div>
                    @if ($policy)
                        <div class="col-md-3 mb-2"><strong>المندوب كاتب البوليصة:</strong> {{ $policy->creatorAgent()?->name ?? '—' }}</div>
                    @endif
                    @if ($policy && $canManageReefer && (int) $policy->is_settled !== 1 && auth()->user()->hasPermissionTo('bookings.update'))
                        <div class="col-md-3 mb-2">
                            <a href="{{ route('bookings.delivery_policy_edit', ['deliveryPolicy' => $policy->id, 'return' => 'booking']) }}" class="btn btn-sm btn-light-warning">تعديل البوليصة والعهدة</a>
                        </div>
                    @endif
                    @unless ($policy)
                        <div class="col-12"><span class="text-muted">لم تُنشأ بوليصة لهذا البراد بعد (يعملها المندوب من التطبيق) — السائق والعربية والعهدة تظهر بعدها.</span></div>
                    @endunless
                </div>

                {{-- Hi-Freight sheet fields --}}
                <h6 class="font-weight-bolder mb-3">بيانات البراد (شيت هاي فريت)</h6>
                @unless ($reeferDetailsReady)
                    <div class="alert alert-warning">
                        حقول الشيت غير مفعّلة بعد — طبّق <code>docs/sql/2026-11-30-reefer-details-on-booking-containers.sql</code> ثم أعد تحميل الصفحة.
                    </div>
                @endunless
                @if ($canManageReefer && $reeferDetailsReady)
                    <form method="post" action="{{ route('bookings.reefer.details', $container->id) }}" class="mb-5">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_reefer_container" value="{{ $container->id }}">
                        <div class="row">
                            @foreach ($reeferDetailFields as $name => $label)
                                <div class="form-group col-md-3">
                                    <label class="font-weight-bold">{{ $label }}</label>
                                    <input type="text" name="{{ $name }}" class="form-control" maxlength="191" value="{{ $field($name) }}">
                                </div>
                            @endforeach
                            <div class="form-group col-md-12">
                                <label class="font-weight-bold">ملاحظات</label>
                                <textarea name="notes" rows="2" class="form-control" maxlength="5000">{{ $isSubmitted ? old('notes', $info['notes'] ?? '') : ($info['notes'] ?? '') }}</textarea>
                            </div>
                        </div>
                        <button class="btn btn-primary font-weight-bolder">حفظ بيانات البراد</button>
                    </form>
                @else
                    <div class="row mb-5">
                        @foreach ($reeferDetailFields as $name => $label)
                            <div class="col-md-3 mb-2"><strong>{{ $label }}:</strong> {{ $info[$name] ?: '—' }}</div>
                        @endforeach
                        <div class="col-12"><strong>ملاحظات:</strong> {{ $info['notes'] ?: '—' }}</div>
                    </div>
                @endif

                {{-- 11-stage timeline: same rows the agent app writes --}}
                <h6 class="font-weight-bolder mb-3">مسار الرحلة <small class="text-muted">(نفس مراحل التطبيق)</small></h6>
                @if (! $policy)
                    <div class="alert alert-light">المسار يبدأ بعد إنشاء بوليصة التسليم.</div>
                @else
                    <form method="post" action="{{ route('bookings.reefer.timeline', $container->id) }}" class="mb-5">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_reefer_container" value="{{ $container->id }}">
                        <div class="table-responsive">
                            <table class="table no-datatable">
                                <thead class="thead-light">
                                    <tr><th style="width:36px">#</th><th>المرحلة</th><th style="width:240px">الوقت</th><th>ملاحظات</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($timeline as $row)
                                        <tr>
                                            <td>{{ $row['stage'] }}</td>
                                            <td>{{ $row['label'] }}</td>
                                            <td>
                                                @if ($row['notes_only'])
                                                    <span class="text-muted">—</span>
                                                @elseif ($canManageReefer)
                                                    <input type="datetime-local" name="stages[{{ $row['stage'] }}][occurred_at]" class="form-control"
                                                           value="{{ $isSubmitted ? old('stages.'.$row['stage'].'.occurred_at', $row['occurred_at'] ? \Carbon\Carbon::parse($row['occurred_at'])->format('Y-m-d\TH:i') : '') : ($row['occurred_at'] ? \Carbon\Carbon::parse($row['occurred_at'])->format('Y-m-d\TH:i') : '') }}">
                                                @else
                                                    {{ $row['occurred_at'] ?: '—' }}
                                                @endif
                                            </td>
                                            <td>
                                                @if ($canManageReefer)
                                                    <input type="text" name="stages[{{ $row['stage'] }}][notes]" class="form-control" maxlength="2000"
                                                           value="{{ $isSubmitted ? old('stages.'.$row['stage'].'.notes', $row['notes']) : $row['notes'] }}">
                                                @else
                                                    {{ $row['notes'] ?: '—' }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($canManageReefer)
                            <div class="row">
                                <div class="form-group col-md-5">
                                    <label class="font-weight-bold">تسجيل حالة في سجل المتابعة (اختياري)</label>
                                    <input type="text" name="status_text" class="form-control" maxlength="255" placeholder="مثال: في الجمرك / في الطريق">
                                </div>
                                <div class="form-group col-md-5">
                                    <label class="font-weight-bold">ملاحظة الحالة</label>
                                    <input type="text" name="status_notes" class="form-control" maxlength="2000">
                                </div>
                            </div>
                            <small class="text-muted d-block mb-2">المراحل الفاضية لا تُمسح من هنا — تتحدث المراحل المكتوبة فقط.</small>
                            <button class="btn btn-primary font-weight-bolder">حفظ المسار</button>
                        @endif
                    </form>
                @endif

                <h6 class="font-weight-bolder mb-3">سجل المتابعة</h6>
                <table class="table no-datatable">
                    <thead class="thead-light">
                        <tr><th>الحالة</th><th>وقت الحدث</th><th>التسجيل</th><th>بواسطة</th><th>ملاحظات</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($history as $row)
                            <tr>
                                <td>{{ $row->status_text }}</td>
                                <td>{{ optional($row->occurred_at)->format('Y-m-d H:i') }}</td>
                                <td>{{ optional($row->recorded_at)->format('Y-m-d H:i') }}</td>
                                <td>{{ $row->creator?->name ?? '—' }}</td>
                                <td>{{ $row->notes ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">لا تحديثات</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
</div>
