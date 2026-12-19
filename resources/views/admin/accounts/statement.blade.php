@extends("layouts.admin")

@section("content")
<div class="container-fluid lft-simple-page">

    @include("layouts.includes.breadcrumb", [
        'page' => 'كشف حساب - ' . $company->name
    ])

    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide shadow-sm border-0">

        <!-- Header -->
        <div class="card-header text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
            <h4 class="mb-0">
                <i class="fas fa-file-invoice mr-2"></i>
                كشف حساب - {{ $company->name }}
            </h4>

            <div>
                <a href="{{ route('accounts.statement.export.excel', ['companyId'=>$company->id,'from'=>$fromDate,'to'=>$toDate,'mode'=>$mode ?? 'combined']) }}"
                   class="btn btn-light btn-sm mr-2">
                    <i class="fas fa-file-excel text-success"></i> Excel
                </a>

                <a href="{{ route('accounts.statement.export.pdf', ['companyId'=>$company->id,'from'=>$fromDate,'to'=>$toDate,'mode'=>$mode ?? 'combined']) }}"
                   class="btn btn-light btn-sm mr-2">
                    <i class="fas fa-file-pdf text-danger"></i> PDF
                </a>

                <a href="{{ route('accounts.payment',$company->id) }}"
                   class="btn btn-light btn-sm">
                    <i class="fas fa-money-bill-wave text-success"></i> سداد
                </a>
            </div>
        </div>

        <div class="card-body">

            <!-- معلومات الشركة + الملخص -->
            <div class="row mb-4">

                <div class="col-md-6">
                    <div class="card border shadow-sm h-100">
                        <div class="card-body">
                            <h5 class="text-primary mb-3">
                                <i class="fas fa-building"></i> معلومات الشركة
                            </h5>
                            <p><strong>الاسم:</strong> {{ $company->name }}</p>
                            <p><strong>البريد:</strong> {{ $company->email ?? '-' }}</p>
                            <p><strong>الهاتف:</strong> {{ $company->phone ?? '-' }}</p>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    @php
                        $cf = $carriedForwardBalances ?? ['EGP' => $carriedForwardBalance ?? 0, 'USD' => 0];
                        $ti = $totalInvoicesBalances ?? ['EGP' => $totalInvoices ?? 0, 'USD' => 0];
                        $tp = $totalPaymentsBalances ?? ['EGP' => $totalPayments ?? 0, 'USD' => 0];
                        $fb = $finalBalances ?? ['EGP' => $finalBalance ?? 0, 'USD' => 0];
                    @endphp
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="card bg-light border shadow-sm h-100">
                                <div class="card-body">
                                    <h5 class="text-primary mb-3"><i class="fas fa-coins"></i> رصيد الجنيه</h5>
                                    <p>افتتاحي: <span class="float-left font-weight-bold">{{ number_format($company->opening_balance ?? 0, 2) }} ج.م</span></p>
                                    <p>مرحّل: <span class="float-left font-weight-bold">{{ number_format($cf['EGP'] ?? 0, 2) }} ج.م</span></p>
                                    <p>فواتير: <span class="float-left text-danger font-weight-bold">{{ number_format($ti['EGP'] ?? 0, 2) }} ج.م</span></p>
                                    <p>سداد: <span class="float-left text-success font-weight-bold">{{ number_format($tp['EGP'] ?? 0, 2) }} ج.م</span></p>
                                    <hr>
                                    <h5>النهائي:
                                        <span class="{{ ($fb['EGP'] ?? 0) >= 0 ? 'text-danger' : 'text-success' }}">
                                            {{ number_format(abs($fb['EGP'] ?? 0), 2) }} ج.م
                                        </span>
                                    </h5>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card bg-light border shadow-sm h-100">
                                <div class="card-body">
                                    <h5 class="text-primary mb-3"><i class="fas fa-dollar-sign"></i> رصيد الدولار</h5>
                                    <p>افتتاحي: <span class="float-left font-weight-bold">{{ number_format($company->opening_balance_usd ?? 0, 2) }} $</span></p>
                                    <p>مرحّل: <span class="float-left font-weight-bold">{{ number_format($cf['USD'] ?? 0, 2) }} $</span></p>
                                    <p>فواتير: <span class="float-left text-danger font-weight-bold">{{ number_format($ti['USD'] ?? 0, 2) }} $</span></p>
                                    <p>سداد: <span class="float-left text-success font-weight-bold">{{ number_format($tp['USD'] ?? 0, 2) }} $</span></p>
                                    <hr>
                                    <h5>النهائي:
                                        <span class="{{ ($fb['USD'] ?? 0) >= 0 ? 'text-danger' : 'text-success' }}">
                                            {{ number_format(abs($fb['USD'] ?? 0), 2) }} $
                                        </span>
                                    </h5>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- فلتر + نوع الكشف -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
                <div class="mb-2 mb-md-0">
                    <button class="btn btn-primary btn-sm mr-2" data-toggle="modal" data-target="#filterModal">
                        <i class="fas fa-filter"></i> فلتر
                    </button>
                    <button class="btn btn-warning btn-sm mr-2" data-toggle="modal" data-target="#companyAdjustmentModal">
                        <i class="fas fa-file-invoice-dollar"></i> إشعار خصم / إضافة
                    </button>

                    <div class="btn-group" role="group">
                        <a href="{{ route('accounts.statement', ['companyId' => $company->id, 'from' => $fromDate, 'to' => $toDate, 'mode' => 'combined']) }}"
                           class="btn btn-sm {{ ($mode ?? 'combined') === 'combined' ? 'btn-dark' : 'btn-outline-dark' }}">
                            كشف حساب مجمّع
                        </a>
                        <a href="{{ route('accounts.statement', ['companyId' => $company->id, 'from' => $fromDate, 'to' => $toDate, 'mode' => 'detailed']) }}"
                           class="btn btn-sm {{ ($mode ?? 'combined') === 'detailed' ? 'btn-dark' : 'btn-outline-dark' }}">
                            كشف حساب تفصيلي
                        </a>
                    </div>
                </div>

                <strong>
                    من {{ $fromDate }} إلى {{ $toDate }}
                    —
                    {{ ($mode ?? 'combined') === 'detailed' ? 'تفصيلي (I / R / S)' : 'مجمّع' }}
                </strong>
            </div>

            <!-- جدول -->
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-striped text-center">
                    <thead style="background:#1f2a44; color:#fff;">
                        <tr>
                            <th>التاريخ</th>
                            <th>رقم الطلب</th>
                            <th>رقم الفاتورة</th>
                            <th>نوع العملية</th>
                            <th>العملة</th>
                            <th>ج.م</th>
                            <th>$</th>
                            <th>متبقي ج.م</th>
                            <th>متبقي $</th>
                            <th>عناية</th>
                            <th>رقم الشهادة</th>
                            <th>تاريخ السداد</th>
                            <th>ملاحظات</th>
                            <th>تفاصيل</th>
                            <th>الإجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $index => $transaction)
                            @php
                                $date = $transaction['date'] instanceof \Carbon\Carbon ? $transaction['date'] : \Carbon\Carbon::parse($transaction['date']);
                                $paymentDetails = $transaction['payment_details'] ?? [];
                                $hasPaymentDetails = isset($transaction['payment_details']) && is_array($paymentDetails) && count($paymentDetails) > 0;
                                $settledAt = $transaction['payment_settled_at'] ?? null;
                                if ($settledAt && !($settledAt instanceof \Carbon\Carbon)) {
                                    $settledAt = \Carbon\Carbon::parse($settledAt);
                                }
                                $egpAmount = (float) ($transaction['total_egp'] ?? (($transaction['currency'] ?? '') === '$' ? 0 : ($transaction['total'] ?? 0)));
                                $usdAmount = (float) ($transaction['total_usd'] ?? 0);
                                $isInvoiceRow = in_array($transaction['type'] ?? '', ['invoice', 'invoice_tax', 'invoice_receipt', 'invoice_additional'], true);
                                $remainEgp = (float) ($transaction['remaining_egp'] ?? 0);
                                $remainUsd = (float) ($transaction['remaining_usd'] ?? 0);
                            @endphp

                            <tr>
                                <td>
                                    {{ $date->format('Y-m-d') }}
                                    <br>
                                    <small class="text-muted">
                                        {{ $date->format('H:i') }}
                                    </small>
                                </td>

                                <td>{{ $transaction['booking_number'] ?? '-' }}</td>

                                <td>{{ $transaction['invoice_number'] ?? '-' }}</td>

                                <td>
                                    @if(in_array($transaction['type'] ?? '', ['invoice', 'invoice_tax', 'invoice_receipt', 'invoice_additional'], true))
                                        @if(($transaction['type'] ?? '') === 'invoice_tax')
                                            <span class="badge badge-danger">ضريبية (I)</span>
                                        @elseif(($transaction['type'] ?? '') === 'invoice_receipt')
                                            <span class="badge badge-primary">إيصالات (R)</span>
                                        @elseif(($transaction['type'] ?? '') === 'invoice_additional')
                                            <span class="badge badge-success">إضافية (S)</span>
                                        @else
                                            <span class="badge badge-danger">فاتورة</span>
                                        @endif
                                    @elseif($transaction['type'] == 'payment')
                                        <span class="badge badge-success">{{ $transaction['type_label'] ?? 'سداد' }}</span>
                                    @elseif(($transaction['type'] ?? '') === 'company_adjustment')
                                        <span class="badge {{ ($transaction['total'] ?? 0) < 0 ? 'badge-warning' : 'badge-info' }}">
                                            {{ $transaction['type_label'] ?? 'إشعار' }}
                                        </span>
                                    @else
                                        <span class="badge badge-secondary">
                                            {{ $transaction['type_label'] ?? '-' }}
                                        </span>
                                    @endif
                                </td>

                                <td>{{ $transaction['currency'] ?? 'ج.م' }}</td>

                                <td class="{{ $egpAmount < 0 ? 'text-success' : 'text-danger' }} font-weight-bold">
                                    {{ number_format($egpAmount, 2) }}
                                </td>

                                <td class="{{ $usdAmount < 0 ? 'text-success' : 'text-danger' }} font-weight-bold">
                                    {{ number_format($usdAmount, 2) }}
                                </td>

                                <td class="font-weight-bold {{ $remainEgp > 0 ? 'text-danger' : 'text-muted' }}">
                                    {{ $isInvoiceRow ? number_format($remainEgp, 2) : '-' }}
                                </td>
                                <td class="font-weight-bold {{ $remainUsd > 0 ? 'text-danger' : 'text-muted' }}">
                                    {{ $isInvoiceRow ? number_format($remainUsd, 2) : '-' }}
                                </td>

                                <td>{{ $transaction['attention'] ?? '-' }}</td>
                                <td>{{ $transaction['certificate_number'] ?? '-' }}</td>
                                <td>{{ $settledAt ? $settledAt->format('Y-m-d') : '-' }}</td>

                                <td>
                                    {{ $transaction['notes'] ?? '-' }}
                                </td>

                                <td>
                                    @if($hasPaymentDetails)
                                        <button type="button"
                                                class="btn btn-sm btn-info"
                                                data-toggle="modal"
                                                data-target="#transactionDetailsModal{{ $index }}"
                                                title="عرض تفاصيل السداد">
                                            <i class="fas fa-eye"></i> تفاصيل
                                        </button>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>

                                <td>
                                    @if(($transaction['type'] ?? '') === 'payment' && $hasPaymentDetails)
                                        @php
                                            $paymentIds = collect($paymentDetails)
                                                ->pluck('id')
                                                ->filter()
                                                ->implode(',');
                                        @endphp
                                        @if(!empty($paymentIds))
                                            <form method="POST"
                                                  action="{{ route('accounts.payment.group.destroy', ['companyId' => $company->id, 'from' => $fromDate, 'to' => $toDate]) }}"
                                                  onsubmit="return lftConfirmForm(this, { title: '{{ __('alerts.are_you_sure') }}', text: 'هل أنت متأكد من حذف عملية السداد بالكامل؟ سيتم إعادة المبالغ كمستحق على الشركة.', confirmText: '{{ __('alerts.confirm') }}', cancelText: '{{ __('alerts.cancel') }}' });"
                                                  class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="payment_ids" value="{{ $paymentIds }}">
                                                <button type="submit" class="btn btn-sm btn-danger" title="حذف عملية السداد بالكامل">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @elseif(($transaction['type'] ?? '') === 'company_adjustment' && !empty($transaction['adjustment_id']))
                                        <a href="{{ route('accounts.adjustments.print', [$company->id, $transaction['adjustment_id']]) }}"
                                           class="btn btn-sm btn-light-primary" target="_blank" title="طباعة الإشعار">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <form method="POST"
                                              action="{{ route('accounts.adjustments.destroy', [$company->id, $transaction['adjustment_id']]) }}"
                                              onsubmit="return lftConfirmForm(this, { title: '{{ __('alerts.are_you_sure') }}', text: 'حذف إشعار الخصم/الإضافة؟', confirmText: '{{ __('alerts.confirm') }}', cancelText: '{{ __('alerts.cancel') }}' });"
                                              class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger" title="حذف الإشعار">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="13" class="py-4 text-muted">
                                    لا توجد حركات
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- Modals تفاصيل العمليات -->
@foreach($transactions as $index => $transaction)
    @php
        $paymentDetails = $transaction['payment_details'] ?? [];
        $hasPaymentDetails = isset($transaction['payment_details']) && is_array($paymentDetails) && count($paymentDetails) > 0;
    @endphp
    @if($hasPaymentDetails)
        @php
            $paymentIdsForReceipt = collect($paymentDetails)->pluck('id')->filter()->implode(',');
            $companyReceiptPrintUrl = $paymentIdsForReceipt !== ''
                ? route('accounts.statement.payment-receipt', ['companyId' => $company->id, 'payment_ids' => $paymentIdsForReceipt])
                : null;
            $companyReceiptPdfUrl = $paymentIdsForReceipt !== ''
                ? route('accounts.statement.payment-receipt-pdf', ['companyId' => $company->id, 'payment_ids' => $paymentIdsForReceipt])
                : null;
        @endphp
        <!-- Modal تفاصيل العملية -->
        <div class="modal fade" id="transactionDetailsModal{{ $index }}" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-xl" role="document" style="max-width: 1100px;">
                <div class="modal-content">
                    <div class="modal-header bg-info text-white">
                        <h5 class="modal-title font-weight-bold mb-0">
                            <i class="fas fa-info-circle ml-2"></i>
                            تفاصيل السداد — {{ number_format($transaction['paid'] ?? 0, 2) }} ج.م
                        </h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="إغلاق">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead class="thead-light">
                                    <tr>
                                        <th class="text-center">#</th>
                                        <th class="text-center">رقم الفاتورة</th>
                                        <th class="text-center">رقم الطلب</th>
                                        <th class="text-center">المبلغ</th>
                                        <th class="text-center">نوع السداد</th>
                                        <th class="text-center">البنك</th>
                                        <th class="text-center">ملاحظات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if($hasPaymentDetails && is_array($paymentDetails) && count($paymentDetails) > 0)
                                        @foreach($paymentDetails as $detailIndex => $detail)
                                            <tr>
                                                <td class="text-center">{{ $detailIndex + 1 }}</td>
                                                <td class="text-center">
                                                    <span class="badge badge-info">{{ $detail['invoice_number'] ?? '-' }}</span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge badge-secondary">{{ $detail['booking_number'] ?? '-' }}</span>
                                                </td>
                                                <td class="text-center font-weight-bold text-success" style="font-size: 1.1em;">
                                                    {{ number_format($detail['value'] ?? 0, 2) }} ج.م
                                                </td>
                                                <td class="text-center">
                                                    @if(($detail['payment_type'] ?? '') == 'check')
                                                        <span class="badge badge-warning badge-pill">
                                                            <i class="fas fa-money-check mr-1"></i>شيك
                                                        </span>
                                                    @else
                                                        <span class="badge badge-primary badge-pill">
                                                            <i class="fas fa-university mr-1"></i>تحويل بنكي
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="text-center">{{ $detail['bank_name'] ?? '-' }}</td>
                                                <td class="text-center">{{ $detail['notes'] ?? '-' }}</td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">
                                                <i class="fas fa-exclamation-triangle fa-2x mb-2"></i><br>
                                                لا توجد تفاصيل متاحة
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                                <tfoot>
                                    <tr class="table-info font-weight-bold">
                                        <td colspan="3" class="text-right">الإجمالي:</td>
                                        <td class="text-center text-success">{{ number_format($transaction['paid'] ?? 0, 2) }} ج.م</td>
                                        <td colspan="3"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        @if($companyReceiptPrintUrl)
                            <h6 class="font-weight-bold mt-4 mb-2">
                                <i class="fas fa-file-invoice ml-1"></i> بيان السداد للطباعة
                            </h6>
                            <p class="text-muted small mb-2">يُحمَّل عند فتح النافذة؛ نفس تنسيق بيان السداد القابل للطباعة أو التحميل PDF.</p>
                            <iframe id="companyPaymentReceiptIframe{{ $index }}"
                                    class="company-payment-receipt-iframe w-100 border rounded"
                                    title="بيان سداد"
                                    data-src="{{ $companyReceiptPrintUrl }}"
                                    style="height: 420px; min-height: 280px; background: #fff;"></iframe>
                        @endif
                    </div>
                    <div class="modal-footer flex-column align-items-stretch pt-3">
                        @if($companyReceiptPdfUrl)
                            <a href="{{ $companyReceiptPdfUrl }}"
                               class="btn font-weight-bold shadow-sm text-white border-0 company-statement-payment-pdf-btn w-100 text-center mb-2"
                               title="تحميل بيان السداد PDF"
                               dir="rtl">
                                <i class="fas fa-file-pdf ml-2"></i>
                                طباعة بيان السداد PDF
                            </a>
                            <button type="button"
                                    class="btn btn-primary font-weight-bold js-print-company-statement-receipt mb-2"
                                    data-iframe-index="{{ $index }}">
                                <i class="fas fa-print ml-1"></i> طباعة البيان
                            </button>
                            <a href="{{ $companyReceiptPrintUrl }}"
                               class="btn btn-outline-primary font-weight-bold mb-2"
                               target="_blank"
                               rel="noopener">
                                <i class="fas fa-external-link-alt ml-1"></i> فتح في نافذة جديدة
                            </a>
                        @endif
                        <button type="button" class="btn btn-secondary font-weight-bold align-self-center" data-dismiss="modal">إغلاق</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endforeach

<!-- Modal الفلتر -->
<div class="modal fade" id="filterModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="GET" action="{{ route('accounts.statement',$company->id) }}">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">فلترة حسب التاريخ</h5>
                    <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <label>من</label>
                    <input type="date" name="from" value="{{ $fromDate }}" class="form-control mb-3">

                    <label>إلى</label>
                    <input type="date" name="to" value="{{ $toDate }}" class="form-control mb-3">

                    <label>نوع الكشف</label>
                    <select name="mode" class="form-control">
                        <option value="combined" {{ ($mode ?? 'combined') === 'combined' ? 'selected' : '' }}>كشف حساب مجمّع</option>
                        <option value="detailed" {{ ($mode ?? 'combined') === 'detailed' ? 'selected' : '' }}>كشف حساب تفصيلي</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary">تطبيق</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- إشعار خصم/إضافة على الشركة --}}
<div class="modal fade" id="companyAdjustmentModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST" action="{{ route('accounts.adjustments.store', $company->id) }}">
                @csrf
                <input type="hidden" name="from" value="{{ $fromDate }}">
                <input type="hidden" name="to" value="{{ $toDate }}">
                <input type="hidden" name="mode" value="{{ $mode ?? 'combined' }}">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title font-weight-bold">إشعار خصم / إضافة للشركة</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">يُسجَّل على كشف الحساب فورًا بدون ربطه بفاتورة معينة، ويدخل تقرير الأرباح والخسائر.</p>
                    <div class="form-group">
                        <label>النوع</label>
                        <select name="type" class="form-control" required>
                            <option value="discount">خصم (يقلل المستحق)</option>
                            <option value="addition">إضافة (يزيد المستحق)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>المبلغ</label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required>
                    </div>
                    <div class="form-group">
                        <label>العملة</label>
                        <select name="currency" class="form-control" required>
                            <option value="EGP">جنيه</option>
                            <option value="USD">دولار</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>التاريخ</label>
                        <input type="date" name="note_date" class="form-control" value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div class="form-group">
                        <label>السبب</label>
                        <textarea name="reason" class="form-control" rows="3" maxlength="500" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-warning font-weight-bold">حفظ الإشعار</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .card-header {
        padding: 1rem 1.5rem;
    }
    .card-header h4 {
        font-weight: bold;
    }
    .card-header .btn-light {
        background-color: rgba(255, 255, 255, 0.95) !important;
        border: 1px solid rgba(255, 255, 255, 0.3) !important;
        color: #333 !important;
    }
    .card-header .btn-light:hover {
        background-color: #fff !important;
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    }
    /* تعطيل DataTable */
    .dataTables_wrapper {
        display: none !important;
    }
    .dataTables_filter,
    .dataTables_length,
    .dataTables_info,
    .dataTables_paginate {
        display: none !important;
    }
    .btn-info {
        background-color: #17a2b8;
        border-color: #17a2b8;
    }
    .btn-info:hover {
        background-color: #138496;
        border-color: #117a8b;
    }
    .company-statement-payment-pdf-btn {
        background-color: #f84d5f !important;
        color: #fff !important;
        border-radius: 10px !important;
        padding: 10px 22px !important;
        font-size: 0.95rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
    }
    .company-statement-payment-pdf-btn:hover {
        background-color: #e63d52 !important;
        color: #fff !important;
        text-decoration: none;
    }
</style>

@push('js')
<script>
    function printCompanyStatementReceipt(index) {
        var iframe = document.getElementById('companyPaymentReceiptIframe' + index);
        if (!iframe || !iframe.contentWindow) {
            return;
        }
        try {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
        } catch (e) {
            var src = iframe.getAttribute('src');
            if (src) {
                window.open(src, '_blank');
            }
        }
    }

    $(document).ready(function() {
        if ($.fn.DataTable) {
            $('.table').each(function() {
                if ($.fn.DataTable.isDataTable(this)) {
                    $(this).DataTable().destroy();
                }
            });
        }
    });

    $(document).on('shown.bs.modal', '[id^="transactionDetailsModal"]', function (e) {
        var $modal = $(e.target);
        var $iframe = $modal.find('iframe.company-payment-receipt-iframe');
        if (!$iframe.length || $iframe.data('loaded')) {
            return;
        }
        var src = $iframe.data('src');
        if (src) {
            $iframe.attr('src', src).data('loaded', true);
        }
    });

    $(document).on('click', '.js-print-company-statement-receipt', function () {
        var idx = $(this).data('iframe-index');
        printCompanyStatementReceipt(idx);
    });
</script>
@endpush

@endsection
