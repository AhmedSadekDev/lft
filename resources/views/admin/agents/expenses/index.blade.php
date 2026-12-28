@extends("layouts.admin")
@section("content")
@php
    $statementRows = $statementRows ?? $allExpenses;
    $agentExpenseRows = $statementRows->filter(fn ($item) => $item instanceof \App\Models\AgentExpense);
    $pendingVaultReturnIds = $pendingVaultReturnIds ?? collect();
    $pendingCount = $awaitingReviewIds->count() + $pendingVaultReturnIds->count();
    $reviewedCount = $agentExpenseRows->reject(fn ($item) => $awaitingReviewIds->has($item->id))->count()
        + $statementRows->filter(fn ($item) => $item instanceof \App\Models\MoneyTransfer
            && (int) $item->type === \App\Models\MoneyTransfer::vaultReturnApproved)->count();
    $sort = $sort ?? 'review';
    $dir = $dir ?? 'asc';
    $sortUrl = function (string $column) use ($agent, $sort, $dir) {
        $nextDir = ($sort === $column && $dir === 'asc') ? 'desc' : 'asc';

        return route('expenses.agent_expenses', array_filter(array_merge(
            ['agent' => $agent],
            request()->except('page'),
            ['sort' => $column, 'dir' => $nextDir]
        ), fn ($value) => $value !== null && $value !== ''));
    };
@endphp
<style>
    .lft-exp-page .lft-exp-summary {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
    }
    .lft-exp-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 14px;
        border-radius: 999px;
        font-size: 13px;
        font-weight: 700;
        border: 1px solid var(--border-color);
        background: var(--fill-subtle);
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .lft-exp-chip strong {
        color: var(--text-primary);
        font-size: 15px;
    }
    .lft-exp-chip.is-pending {
        background: rgba(245, 158, 11, 0.12);
        border-color: rgba(245, 158, 11, 0.28);
        color: #b45309;
    }
    .lft-exp-chip.is-pending strong { color: #b45309; }
    .lft-exp-chip.is-done {
        background: rgba(16, 185, 129, 0.12);
        border-color: rgba(16, 185, 129, 0.28);
        color: #047857;
    }
    .lft-exp-chip.is-done strong { color: #047857; }
    [data-theme="dark"] .lft-exp-chip.is-pending,
    [data-theme="dark"] .lft-exp-chip.is-pending strong { color: #fbbf24; }
    [data-theme="dark"] .lft-exp-chip.is-done,
    [data-theme="dark"] .lft-exp-chip.is-done strong { color: #34d399; }

    .lft-exp-table td,
    .lft-exp-table th {
        vertical-align: middle !important;
    }
    .lft-exp-table tbody tr.lft-exp-row--pending {
        background: rgba(245, 158, 11, 0.04);
    }
    [data-theme="dark"] .lft-exp-table tbody tr.lft-exp-row--pending {
        background: rgba(251, 191, 36, 0.06);
    }

    .lft-exp-thumb {
        width: 56px;
        height: 56px;
        border-radius: 12px;
        object-fit: cover;
        border: 1px solid var(--border-color);
        background: var(--fill-subtle);
        display: block;
    }
    .lft-exp-thumb-empty {
        width: 56px;
        height: 56px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px dashed var(--border-color);
        color: var(--text-muted);
        background: var(--fill-subtle);
        font-size: 11px;
        text-align: center;
        line-height: 1.3;
        padding: 4px;
    }

    .lft-exp-title {
        font-weight: 700;
        color: var(--text-primary);
        margin: 0 0 2px;
        line-height: 1.4;
    }
    .lft-exp-meta {
        margin: 0;
        color: var(--text-muted);
        font-size: 12px;
    }
    .lft-exp-value {
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        color: var(--text-primary);
        white-space: nowrap;
    }
    .lft-exp-date {
        color: var(--text-secondary);
        font-size: 13px;
        white-space: nowrap;
    }

    .lft-exp-status {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
    }
    .lft-exp-status.is-pending {
        background: rgba(245, 158, 11, 0.14);
        color: #b45309;
    }
    .lft-exp-status.is-done {
        background: rgba(16, 185, 129, 0.14);
        color: #047857;
    }
    [data-theme="dark"] .lft-exp-status.is-pending { color: #fbbf24; }
    [data-theme="dark"] .lft-exp-status.is-done { color: #34d399; }

    .lft-exp-actions {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: nowrap;
    }
    .lft-exp-actions .btn {
        border-radius: 10px;
        font-weight: 700;
        padding: 7px 12px;
        box-shadow: none !important;
    }
    .lft-exp-actions .btn i {
        margin-left: 4px;
    }
    .lft-exp-actions .btn-approve {
        background: rgba(16, 185, 129, 0.14) !important;
        color: #047857 !important;
        border: 1px solid rgba(16, 185, 129, 0.28) !important;
    }
    .lft-exp-actions .btn-approve:hover {
        background: rgba(16, 185, 129, 0.22) !important;
    }
    .lft-exp-actions .btn-reject {
        background: rgba(239, 68, 68, 0.12) !important;
        color: #b91c1c !important;
        border: 1px solid rgba(239, 68, 68, 0.28) !important;
    }
    .lft-exp-actions .btn-reject:hover {
        background: rgba(239, 68, 68, 0.2) !important;
    }
    [data-theme="dark"] .lft-exp-actions .btn-approve {
        color: #34d399 !important;
    }
    [data-theme="dark"] .lft-exp-actions .btn-reject {
        color: #fb7185 !important;
    }
    .lft-exp-approved-label {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: var(--text-muted);
        font-size: 12px;
        font-weight: 600;
    }
    .lft-exp-actions .btn-icon-delete {
        width: 34px;
        height: 34px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        background: rgba(239, 68, 68, 0.08) !important;
        border: 1px solid rgba(239, 68, 68, 0.18) !important;
        color: #ef4444 !important;
    }
    .lft-exp-check {
        width: 18px;
        height: 18px;
        cursor: pointer;
    }
    #bulkApproveBar {
        display: none;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    #bulkApproveBar.is-visible {
        display: inline-flex;
    }
    .lft-exp-table-wrap {
        overflow-x: auto;
        overflow-y: visible;
    }
    .lft-exp-table thead a {
        color: inherit;
        text-decoration: none;
    }
    .lft-exp-table-wrap .dataTables_wrapper .dataTables_paginate,
    .lft-exp-table-wrap .dataTables_wrapper .dataTables_info,
    .lft-exp-table-wrap .dataTables_wrapper .dataTables_length,
    .lft-exp-table-wrap .dataTables_wrapper .dataTables_filter {
        padding-top: 10px;
    }
</style>

<div class="container-fluid lft-simple-page lft-exp-page">
    @include("layouts.includes.breadcrumb", [ 'page' => __('main.expenses') ])

    <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
        <div class="card-header border-0 flex-wrap py-5">
            <div class="card-title mb-2 mb-md-0">
                <h3 class="card-label mb-1">{{ __('main.expenses') }}</h3>
                @isset($agent)
                    <div class="text-muted font-size-sm">{{ $agent->name }}</div>
                @endisset
            </div>
            <div class="card-toolbar d-flex flex-wrap align-items-center" style="gap: 12px;">
                <div class="lft-exp-summary">
                    <span class="lft-exp-chip is-pending">
                        بانتظار المراجعة
                        <strong>{{ $pendingCount }}</strong>
                    </span>
                    <span class="lft-exp-chip is-done">
                        تمت المراجعة
                        <strong>{{ $reviewedCount }}</strong>
                    </span>
                    @isset($openingBalance)
                        <span class="lft-exp-chip">
                            رصيد افتتاحي
                            <strong>{{ number_format((float) $openingBalance, 2) }}</strong>
                        </span>
                    @endisset
                    @isset($closingBalance)
                        <span class="lft-exp-chip is-done">
                            رصيد ختامي
                            <strong>{{ number_format((float) $closingBalance, 2) }}</strong>
                        </span>
                    @endisset
                    @isset($walletBalance)
                        <span class="lft-exp-chip">
                            رصيد المحفظة الآن
                            <strong>{{ number_format((float) $walletBalance, 2) }}</strong>
                        </span>
                    @endisset
                    @isset($walletGap)
                        <span class="lft-exp-chip {{ abs((float) $walletGap) > 0.009 ? 'is-pending' : 'is-done' }}">
                            فرق المحفظة عن الكشف
                            <strong>{{ number_format((float) $walletGap, 2) }}</strong>
                        </span>
                    @endisset
                </div>
                <a href="{{ route('expenses.agent_expenses.export', array_filter(['agent' => $agent, 'day' => $day ?? request('day'), 'from' => $day ?? request('from'), 'to' => $day ?? request('to')])) }}" class="btn btn-success font-weight-bolder">
                    <i class="fas fa-file-excel"></i> تصدير Excel
                </a>
                @if ($awaitingReviewIds->isNotEmpty())
                    <div id="bulkApproveBar">
                        <button type="button" class="btn btn-success font-weight-bolder" id="bulkApproveBtn" onclick="ApproveSelectedExpenses()">
                            <i class="fas fa-check"></i>
                            اعتماد المحدد (<span id="bulkSelectedCount">0</span>)
                        </button>
                    </div>
                    <form id="reviewExpensesForm" method="POST" action="{{ route('expenses.agent_expenses.review', $agent) }}"
                        onsubmit="return lftConfirmForm(this, { title: '{{ __('alerts.are_you_sure') }}', text: 'سيتم اعتماد {{ $awaitingReviewIds->count() }} إيصال وإخفاؤها من تطبيق المندوب. متابعة؟', confirmText: '{{ __('alerts.confirm') }}', cancelText: '{{ __('alerts.cancel') }}' });">
                        @csrf
                        @foreach ($awaitingReviewIds->keys() as $pendingExpenseId)
                            <input type="hidden" name="ids[]" value="{{ $pendingExpenseId }}">
                        @endforeach
                        <button type="submit" class="btn btn-primary font-weight-bolder">
                            <i class="fas fa-check-double"></i>
                            مراجعة الكل ({{ $awaitingReviewIds->count() }})
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <form method="GET" action="{{ route('expenses.agent_expenses', $agent) }}" class="mb-4">
                <div class="row align-items-end" style="gap: 0;">
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label for="dayDate" class="font-weight-bold mb-1">يوم محدد</label>
                        <input type="date" id="dayDate" name="day" value="{{ $day ?? request('day') }}" class="form-control">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label for="fromDate" class="font-weight-bold mb-1">من تاريخ</label>
                        <input type="date" id="fromDate" name="from" value="{{ ($day ?? null) ? '' : request('from') }}" class="form-control">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label for="toDate" class="font-weight-bold mb-1">إلى تاريخ</label>
                        <input type="date" id="toDate" name="to" value="{{ ($day ?? null) ? '' : request('to') }}" class="form-control">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label for="statementSearch" class="font-weight-bold mb-1">بحث</label>
                        <input type="search" id="statementSearch" name="q" value="{{ $search ?? request('q') }}" class="form-control" placeholder="رقم، عنوان، مندوب، مبلغ">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label for="perPage" class="font-weight-bold mb-1">في الصفحة</label>
                        <select id="perPage" name="per_page" class="form-control">
                            @foreach([10, 25, 50, 100] as $size)
                                <option value="{{ $size }}" @selected((int) ($perPage ?? 25) === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <input type="hidden" name="dir" value="{{ $dir }}">
                    <div class="col-md-3 col-sm-12 mb-2 d-flex flex-wrap" style="gap: 8px;">
                        <button type="submit" class="btn btn-primary font-weight-bolder">
                            <i class="fas fa-filter"></i> تطبيق الفلتر
                        </button>
                        @if(request('day') || request('from') || request('to') || request('q'))
                            <a href="{{ route('expenses.agent_expenses', $agent) }}" class="btn btn-light font-weight-bolder">
                                إلغاء الفلتر
                            </a>
                        @endif
                    </div>
                </div>
                @if(!empty($day))
                    <div class="text-muted font-size-sm mt-1">
                        يوم {{ $day }}:
                        الرصيد قبل اليوم {{ number_format((float) $openingBalance, 2) }}
                        — حركات اليوم {{ $statementCount ?? $statementRows->count() }}
                        — الرصيد آخر اليوم {{ number_format((float) $closingBalance, 2) }}
                    </div>
                @elseif(request('from') || request('to'))
                    <div class="text-muted font-size-sm mt-1">
                        الفلتر النشط:
                        @if(request('from')) من {{ request('from') }} @endif
                        @if(request('to')) إلى {{ request('to') }} @endif
                        — الرصيد قبل الفترة {{ number_format((float) $openingBalance, 2) }}
                    </div>
                @endif
            </form>

            <div class="table-responsive lft-exp-table-wrap">
                <table class="table table-hover lft-exp-table no-datatable" id="table">
                    <thead class="thead-light">
                        <tr>
                            <th scope="col" style="width: 42px;" class="text-center">
                                @if ($awaitingReviewIds->isNotEmpty())
                                    <input type="checkbox" class="lft-exp-check" id="selectAllPending"
                                           title="تحديد كل الإيصالات بانتظار المراجعة"
                                           onclick="toggleSelectAllPending(this)">
                                @endif
                            </th>
                            <th scope="col" style="width: 56px;"><a href="{{ $sortUrl('id') }}">#</a></th>
                            <th scope="col" style="width: 72px;">صورة</th>
                            <th scope="col"><a href="{{ $sortUrl('title') }}">{{ __('admin.title') }}</a></th>
                            <th scope="col">المندوب / المشرف</th>
                            <th scope="col"><a href="{{ $sortUrl('value') }}">{{ __('admin.value') }}</a></th>
                            <th scope="col"><a href="{{ $sortUrl('balance_before') }}">رصيد قبل</a></th>
                            <th scope="col"><a href="{{ $sortUrl('balance_after') }}">رصيد بعد</a></th>
                            <th scope="col"><a href="{{ $sortUrl('date') }}">{{ __('main.date') }}</a></th>
                            <th scope="col"><a href="{{ $sortUrl('review') }}">المراجعة</a></th>
                            <th scope="col" style="min-width: 180px;">{{ __('admin.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($allExpenses as $allExpense)
                            @php
                                $isExpense = $allExpense instanceof \App\Models\AgentExpense;
                                $isTransfer = $allExpense instanceof \App\Models\MoneyTransfer;
                                $rowKey = $isExpense
                                    ? ('expense:' . $allExpense->id)
                                    : ($isTransfer ? ('transfer:' . $allExpense->id) : '');
                                $balanceRow = ($balancesByKey ?? [])[$rowKey] ?? null;
                                $isPendingVault = $isTransfer && $pendingVaultReturnIds->has($allExpense->id);
                                $isPendingExpense = $isExpense && $awaitingReviewIds->has($allExpense->id);
                                $isPending = $isPendingExpense || $isPendingVault;
                                $isReviewed = ($isExpense && ! $isPendingExpense)
                                    || ($isTransfer && (int) $allExpense->type === \App\Models\MoneyTransfer::vaultReturnApproved);
                                $reviewOrder = $isPending ? 2 : ($isReviewed ? 1 : 0);
                                $createdAt = method_exists($allExpense, 'getRawOriginal')
                                    ? $allExpense->getRawOriginal('created_at')
                                    : ($allExpense->created_at ?? null);
                                $effectiveAt = ($effectiveByKey ?? [])[$rowKey] ?? null;
                                $imageName = $isExpense ? $allExpense->image_agent_expenses : null;
                                // primary receipt + every extra image sent through the multi-image `images` key
                                $receiptUrls = $isExpense ? $allExpense->allImageUrls() : [];
                            @endphp
                            <tr class="{{ $isPending ? 'lft-exp-row--pending' : '' }}"
                                data-expense-id="{{ $isExpense ? $allExpense->id : '' }}"
                                data-expense-version="{{ $isExpense ? $allExpense->version : '' }}"
                                data-pending-expense="{{ $isPendingExpense ? '1' : '0' }}">
                                <td class="text-center" data-order="{{ $reviewOrder }}">
                                    @if ($isPendingExpense)
                                        <input type="checkbox"
                                               class="lft-exp-check js-expense-select"
                                               value="{{ $allExpense->id }}"
                                               onchange="syncBulkApproveBar()">
                                    @endif
                                </td>
                                <td class="text-muted font-weight-bold" data-order="{{ $allExpense->id }}">{{ $allExpense->id }}</td>
                                <td>
                                    @if(count($receiptUrls) > 0)
                                        <div class="d-flex flex-wrap" style="gap: 4px; max-width: 150px;">
                                            @foreach($receiptUrls as $receiptUrl)
                                                <a href="{{ $receiptUrl }}" target="_blank" rel="noopener">
                                                    <img class="lft-exp-thumb"
                                                         src="{{ $receiptUrl }}"
                                                         alt="صورة الإيصال">
                                                </a>
                                            @endforeach
                                        </div>
                                        @if(count($receiptUrls) > 1)
                                            <span class="text-muted" style="font-size: 11px;">{{ count($receiptUrls) }} صور</span>
                                        @endif
                                    @else
                                        <span class="lft-exp-thumb-empty">لا توجد<br>صورة</span>
                                    @endif
                                </td>
                                <td>
                                    <p class="lft-exp-title">{{ $allExpense->title ?? '—' }}</p>
                                    @if($isExpense && $allExpense->booking?->booking_number)
                                        <p class="lft-exp-meta">طلب {{ $allExpense->booking->booking_number }}</p>
                                    @endif
                                </td>
                                <td>
                                    @if ($isExpense)
                                        {{ $allExpense->responsible_name ?: '—' }}
                                    @elseif ($isTransfer && (int) $allExpense->type === \App\Models\MoneyTransfer::fromDashboard)
                                        {{ $allExpense->transfered?->name ?? $agent->name }}
                                    @else
                                        {{ $allExpense->transferer?->name ?? '—' }}
                                    @endif
                                </td>
                                <td data-order="{{ is_numeric($allExpense->value ?? null) ? (float) $allExpense->value : 0 }}">
                                    <span class="lft-exp-value">
                                        {{ is_numeric($allExpense->value ?? null) ? number_format((float) $allExpense->value, 2) : ($allExpense->value ?? '—') }}
                                    </span>
                                </td>
                                <td data-order="{{ $balanceRow ? (float) $balanceRow['balance_before'] : '' }}">
                                    <span class="font-weight-bold text-muted">
                                        {{ $balanceRow ? number_format((float) $balanceRow['balance_before'], 2) : '—' }}
                                    </span>
                                </td>
                                <td data-order="{{ $balanceRow ? (float) $balanceRow['balance_after'] : '' }}">
                                    <span class="font-weight-bold text-success">
                                        {{ $balanceRow ? number_format((float) $balanceRow['balance_after'], 2) : '—' }}
                                    </span>
                                </td>
                                <td data-order="{{ $effectiveAt ? \Carbon\Carbon::parse($effectiveAt)->timestamp : ($createdAt ? \Carbon\Carbon::parse($createdAt)->timestamp : 0) }}">
                                    <span class="lft-exp-date">
                                        {{ $effectiveAt ? \Carbon\Carbon::parse($effectiveAt)->format('Y-m-d H:i') : ($createdAt ? \Carbon\Carbon::parse($createdAt)->format('Y-m-d H:i') : '—') }}
                                    </span>
                                    @if($createdAt && $effectiveAt && \Carbon\Carbon::parse($createdAt)->format('Y-m-d H:i') !== \Carbon\Carbon::parse($effectiveAt)->format('Y-m-d H:i'))
                                        <div class="text-muted" style="font-size: 11px;">إنشاء {{ \Carbon\Carbon::parse($createdAt)->format('Y-m-d H:i') }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($isExpense)
                                        @if ($awaitingReviewIds->has($allExpense->id))
                                            <span class="lft-exp-status is-pending">
                                                <i class="fas fa-clock"></i> بانتظار المراجعة
                                            </span>
                                        @else
                                            <span class="lft-exp-status is-done">
                                                <i class="fas fa-check-circle"></i> تمت المراجعة
                                            </span>
                                        @endif
                                    @elseif ($isPendingVault)
                                        <span class="lft-exp-status is-pending">
                                            <i class="fas fa-clock"></i> بانتظار المراجعة
                                        </span>
                                    @elseif ($isTransfer && (int) $allExpense->type === \App\Models\MoneyTransfer::vaultReturnApproved)
                                        <span class="lft-exp-status is-done">
                                            <i class="fas fa-check-circle"></i> تمت المراجعة
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($isExpense && isset($allExpense->agent_id))
                                        <div class="lft-exp-actions">
                                            @if ($awaitingReviewIds->has($allExpense->id))
                                                <button type="button"
                                                        class="btn btn-sm btn-approve"
                                                        onclick="ApproveExpense('{{ $allExpense->id }}', '{{ $allExpense->version }}')">
                                                    <i class="fas fa-check"></i> موافقة
                                                </button>
                                                <button type="button"
                                                        class="btn btn-sm btn-reject"
                                                        onclick="RejectExpense('{{ $allExpense->id }}', '{{ $allExpense->version }}')">
                                                    <i class="fas fa-times"></i> رفض
                                                </button>
                                            @else
                                                <span class="lft-exp-approved-label">
                                                    <i class="fas fa-shield-alt"></i> معتمد
                                                </span>
                                                @if (! $allExpense->booking_service_id)
                                                    <button type="button"
                                                            class="btn btn-sm btn-light-warning"
                                                            title="إرجاع للمراجعة"
                                                            onclick="UnreviewExpense('{{ $allExpense->id }}', '{{ $allExpense->version }}')">
                                                        <i class="fas fa-undo"></i> إرجاع للمراجعة
                                                    </button>
                                                @endif
                                            @endif
                                        </div>
                                    @elseif ($isPendingVault)
                                        <div class="lft-exp-actions">
                                            <button type="button"
                                                    class="btn btn-sm btn-approve"
                                                    onclick="ApproveVaultReturn('{{ $allExpense->id }}')">
                                                <i class="fas fa-check"></i> موافقة
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-reject"
                                                    onclick="RejectVaultReturn('{{ $allExpense->id }}')">
                                                <i class="fas fa-times"></i> رفض
                                            </button>
                                        </div>
                                    @elseif ($isTransfer && (int) $allExpense->type === \App\Models\MoneyTransfer::vaultReturnApproved)
                                        <span class="lft-exp-approved-label">
                                            <i class="fas fa-shield-alt"></i> معتمد
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($allExpenses instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap" style="gap: 8px;">
                    <div class="text-muted">
                        @if($allExpenses->total() > 0)
                            إظهار {{ $allExpenses->firstItem() }} إلى {{ $allExpenses->lastItem() }} من أصل {{ $allExpenses->total() }}
                        @else
                            لا توجد حركات
                        @endif
                    </div>
                    @if($allExpenses->hasPages())
                        <div>
                            {{ $allExpenses->appends(request()->query())->links('pagination::bootstrap-4') }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
@push('js')
    <script>
        function ajaxHeaders() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest',
                }
            });
        }

        function statementRows() {
            if ($.fn.DataTable && $.fn.DataTable.isDataTable('#table')) {
                return $($('#table').DataTable().rows().nodes());
            }

            return $('#table tbody tr');
        }

        function selectedExpenseIds() {
            return statementRows().find('.js-expense-select:checked').map(function () {
                return parseInt(this.value, 10);
            }).get().filter(Boolean);
        }

        function syncBulkApproveBar() {
            var ids = selectedExpenseIds();
            var $bar = $('#bulkApproveBar');
            $('#bulkSelectedCount').text(ids.length);
            $bar.toggleClass('is-visible', ids.length > 0);

            var $all = $('#selectAllPending');
            var total = statementRows().find('.js-expense-select').length;
            if ($all.length && total) {
                $all.prop('checked', ids.length === total);
                $all.prop('indeterminate', ids.length > 0 && ids.length < total);
            }
        }

        function toggleSelectAllPending(master) {
            statementRows().find('.js-expense-select').prop('checked', !!master.checked);
            syncBulkApproveBar();
        }

        function markExpenseRowsApproved(ids, versionById) {
            versionById = versionById || {};
            ids.forEach(function (id) {
                var $row = statementRows().filter('[data-expense-id="' + id + '"]');
                if (!$row.length) return;

                var nextVersion = parseInt(versionById[id], 10);
                if (!nextVersion) {
                    nextVersion = (parseInt($row.attr('data-expense-version'), 10) || 0) + 1;
                }
                $row.attr('data-expense-version', nextVersion);
                $row.removeClass('lft-exp-row--pending').attr('data-pending-expense', '0');
                $row.find('.js-expense-select').closest('td').empty();
                $row.find('.lft-exp-status').replaceWith(
                    '<span class="lft-exp-status is-done"><i class="fas fa-check-circle"></i> تمت المراجعة</span>'
                );
                $row.find('.lft-exp-actions').html(
                    '<span class="lft-exp-approved-label"><i class="fas fa-shield-alt"></i> معتمد</span>' +
                    '<button type="button" class="btn btn-sm btn-light-warning" title="إرجاع للمراجعة"' +
                    ' onclick="UnreviewExpense(\'' + id + '\', \'' + nextVersion + '\')">' +
                    '<i class="fas fa-undo"></i> إرجاع للمراجعة</button>'
                );
                refreshStatementTableRow($row);
            });

            var pendingLeft = parseInt($('.lft-exp-chip.is-pending strong').first().text(), 10) || 0;
            var reviewed = parseInt($('.lft-exp-chip.is-done strong').first().text(), 10) || 0;
            var n = ids.length;
            $('.lft-exp-chip.is-pending strong').first().text(Math.max(0, pendingLeft - n));
            $('.lft-exp-chip.is-done strong').first().text(reviewed + n);

            var remainingChecks = statementRows().find('.js-expense-select').length;
            if (!remainingChecks) {
                $('#selectAllPending').closest('th').empty();
                $('#bulkApproveBar').removeClass('is-visible').hide();
                $('#reviewExpensesForm').remove();
            }
            syncBulkApproveBar();
        }

        function ApproveSelectedExpenses() {
            var ids = selectedExpenseIds();
            if (!ids.length) {
                Swal.fire({ title: 'اختر إيصالات أولاً', icon: 'info' });
                return;
            }

            Swal.fire({
                title: 'اعتماد المحدد؟',
                text: 'سيتم اعتماد ' + ids.length + ' إيصال وخصم العهدة دون مغادرة الصفحة.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'اعتماد',
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-success mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then(function (result) {
                if (!result.isConfirmed) return;
                ajaxHeaders();
                $.ajax({
                    url: '{{ route("expenses.agent_expenses.review", $agent) }}',
                    type: 'POST',
                    data: { ids: ids },
                    success: function (res) {
                        markExpenseRowsApproved(ids);
                        Swal.fire({
                            title: "{{ __('alerts.done') }}",
                            text: res.message || '',
                            icon: 'success',
                            showConfirmButton: false,
                            timer: 1800,
                        });
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: "{{ __('alerts.error') }}",
                            text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                            icon: 'error',
                        });
                    }
                });
            });
        }

        function ApproveExpense(id, version) {
            Swal.fire({
                title: 'تأكيد الموافقة؟',
                text: 'سيتم اعتماد الإيصال وخصم العهدة وإخفاؤه من شاشة المندوب.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'موافقة',
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-success mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then((result) => {
                if (!result.isConfirmed) return;
                ajaxHeaders();
                $.ajax({
                    url: '{{ route("expenses.approve", ":id") }}'.replace(':id', id),
                    type: 'POST',
                    success: function () {
                        var next = {};
                        next[parseInt(id, 10)] = (parseInt(version, 10) || 0) + 1;
                        markExpenseRowsApproved([parseInt(id, 10)], next);
                        Swal.fire({ title: "{{ __('alerts.done') }}", icon: 'success', showConfirmButton: false, timer: 1500 });
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: "{{ __('alerts.error') }}",
                            text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                            icon: 'error',
                        });
                    }
                });
            });
        }

        function RejectExpense(id, version) {
            Swal.fire({
                title: 'رفض الإيصال؟',
                text: "سيتم إلغاء الإيصال وإرجاع قيمته إلى عهدة المندوب. {{ __('alerts.not_revert_information') }}",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'رفض',
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-danger mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then((result) => {
                if (!result.isConfirmed) return;
                ajaxHeaders();
                $.ajax({
                    url: '{{ route("expenses.destroy", ":id") }}'.replace(':id', id),
                    data: { version: version },
                    type: 'delete',
                    success: function () {
                        var $row = statementRows().filter('[data-expense-id="' + id + '"]');
                        var wasPending = $row.attr('data-pending-expense') === '1';
                        if ($row.length && $.fn.DataTable && $.fn.DataTable.isDataTable('#table')) {
                            $('#table').DataTable().row($row).remove().draw(false);
                        } else {
                            $row.remove();
                        }
                        if (wasPending) {
                            var pendingLeft = parseInt($('.lft-exp-chip.is-pending strong').first().text(), 10) || 0;
                            $('.lft-exp-chip.is-pending strong').first().text(Math.max(0, pendingLeft - 1));
                        }
                        syncBulkApproveBar();
                        Swal.fire({ title: "{{ __('alerts.done') }}", icon: 'success', showConfirmButton: false, timer: 1500 });
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: "{{ __('alerts.error') }}",
                            text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                            icon: 'error',
                        });
                    }
                });
            });
        }

        function UnreviewExpense(id, version) {
            Swal.fire({
                title: 'إرجاع للمراجعة؟',
                text: 'الإيصال سيفضل موجوداً ويرجع لحالة بانتظار المراجعة، وتُعاد قيمته للعهدة إن كانت خُصمت.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'إرجاع للمراجعة',
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-warning mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then(function (result) {
                if (!result.isConfirmed) return;
                ajaxHeaders();
                $.ajax({
                    url: '{{ route("expenses.unreview", ":id") }}'.replace(':id', id),
                    type: 'POST',
                    data: { version: version },
                    success: function (res) {
                        Swal.fire({
                            title: "{{ __('alerts.done') }}",
                            text: res.message || '',
                            icon: 'success',
                            showConfirmButton: false,
                            timer: 1200,
                        }).then(function () {
                            window.location.reload();
                        });
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: "{{ __('alerts.error') }}",
                            text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                            icon: 'error',
                        });
                    }
                });
            });
        }

        function ApproveVaultReturn(id) {
            Swal.fire({
                title: 'اعتماد التحويل للخزنة؟',
                text: 'سيتم إضافة المبلغ للخزنة بعد خصمه مسبقاً من عهدة المندوب.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'موافقة',
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-success mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then((result) => {
                if (!result.isConfirmed) return;
                ajaxHeaders();
                $.ajax({
                    url: '{{ route("expenses.vault_return.approve", ":id") }}'.replace(':id', id),
                    type: 'POST',
                    success: function () {
                        Swal.fire({ title: "{{ __('alerts.done') }}", icon: 'success', showConfirmButton: false, timer: 2000 });
                        location.reload();
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: "{{ __('alerts.error') }}",
                            text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                            icon: 'error',
                        });
                    }
                });
            });
        }

        function RejectVaultReturn(id) {
            Swal.fire({
                title: 'رفض التحويل للخزنة؟',
                text: 'سيتم إعادة المبلغ إلى عهدة المندوب.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'رفض',
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-danger mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then((result) => {
                if (!result.isConfirmed) return;
                ajaxHeaders();
                $.ajax({
                    url: '{{ route("expenses.vault_return.reject", ":id") }}'.replace(':id', id),
                    type: 'POST',
                    success: function () {
                        Swal.fire({ title: "{{ __('alerts.done') }}", icon: 'success', showConfirmButton: false, timer: 2000 });
                        location.reload();
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: "{{ __('alerts.error') }}",
                            text: xhr.responseJSON?.message || "{{ __('alerts.error_occurred') }}",
                            icon: 'error',
                        });
                    }
                });
            });
        }

        $(document).ready(function () {
            syncBulkApproveBar();
        });

        function refreshStatementTableRow($row) {
            if ($row.length && $.fn.DataTable && $.fn.DataTable.isDataTable('#table')) {
                $('#table').DataTable().row($row).invalidate().draw(false);
            }
        }
    </script>
@endpush
