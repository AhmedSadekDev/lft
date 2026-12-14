@extends('layouts.admin')
@section('content')
    
    <div class="container-fluid lft-simple-page">
<style>
        .bookings-table {
            font-size: 14px;
        }
        .bookings-table thead th {
            background-color: var(--surface-secondary) !important;
            color: var(--text-secondary) !important;
            font-weight: 700;
            border-bottom: 1px solid var(--border) !important;
            padding: 12px 14px;
            white-space: nowrap;
        }
        .bookings-table tbody td {
            padding: 12px 14px;
            vertical-align: middle;
            color: var(--text-primary);
            border-top: 1px solid var(--border-light) !important;
        }
        .bookings-table tbody tr:hover td {
            background-color: var(--surface-secondary) !important;
        }
        .filter-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow-sm);
            margin-bottom: 20px;
        }
        .badge-custom {
            padding: 6px 12px;
            border-radius: var(--radius-sm);
            font-size: 12px;
        }
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        .action-buttons .btn {
            padding: 5px 10px;
            font-size: 12px;
        }
        .search-input-group {
            position: relative;
        }
        .search-input-group .form-control {
            padding-right: 40px;
            background-color: var(--surface-secondary);
            border-color: var(--border);
            color: var(--text-primary);
        }
        .search-input-group .form-control:focus {
            background-color: var(--surface);
            border-color: var(--primary);
        }
        .search-input-group .search-icon {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
        }
        .filter-badge {
            display: inline-block;
            margin: 2px;
            padding: 4px 8px;
            background: var(--surface-secondary);
            border: 1px solid var(--border);
            color: var(--text-secondary);
            border-radius: 4px;
            font-size: 12px;
        }
        .pagination-wrapper {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 0;
            border-top: 1px solid var(--border);
            margin-top: 20px;
        }
        .pagination-info {
            color: var(--text-secondary);
            font-size: 14px;
        }
        .pagination {
            margin: 0;
        }
        .pagination .page-link {
            color: var(--text-primary);
            background-color: var(--surface);
            border: 1px solid var(--border);
            padding: 8px 12px;
            margin: 0 2px;
            border-radius: 6px;
            transition: all 0.2s ease;
        }
        .pagination .page-link:hover {
            background-color: var(--surface-secondary);
            border-color: var(--primary);
            color: var(--primary);
        }
        .pagination .page-item.active .page-link {
            background-color: var(--primary) !important;
            border-color: var(--primary) !important;
            color: #fff !important;
            font-weight: 600;
        }
        .pagination .page-item.disabled .page-link {
            color: var(--text-muted);
            pointer-events: none;
            background-color: var(--surface-secondary);
            border-color: var(--border);
            opacity: 0.5;
        }
        .custom-pagination {
            display: flex;
            align-items: center;
        }
        .pagination-list {
            display: flex;
            list-style: none;
            padding: 0;
            margin: 0;
            gap: 5px;
            align-items: center;
        }
        .pagination-item {
            margin: 0;
        }
        .pagination-link {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            min-width: 40px;
            height: 40px;
            color: var(--text-primary);
            background-color: var(--surface);
            border: 1px solid var(--border);
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
        }
        .pagination-link:hover:not(.disabled) {
            background-color: var(--surface-secondary);
            border-color: var(--primary);
            color: var(--primary);
            transform: translateY(-1px);
            box-shadow: var(--shadow-sm);
        }
        .pagination-item.active .pagination-link {
            background-color: #2563eb;
            border-color: #2563eb;
            color: #fff;
            font-weight: 600;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.3);
        }
        .pagination-item.active .pagination-link:hover {
            background-color: #1d4ed8;
            border-color: #1d4ed8;
            color: #fff;
            transform: translateY(-1px);
        }
        .pagination-link.disabled,
        .pagination-item.disabled .pagination-link {
            color: var(--text-muted);
            background-color: var(--surface-secondary);
            border-color: var(--border);
            cursor: not-allowed;
            opacity: 0.6;
        }
        .pagination-prev,
        .pagination-next {
            gap: 6px;
            font-weight: 500;
        }
        .pagination-prev i,
        .pagination-next i {
            font-size: 12px;
        }
        .pagination-item.disabled span {
            cursor: not-allowed;
        }
        .table-container {
            min-height: 400px;
        }
        .stage-tabs-wrapper {
            display: flex;
            gap: 10px;
            flex-wrap: nowrap;
            overflow-x: auto;
            padding-bottom: 6px;
            margin-bottom: 20px;
            scrollbar-width: thin;
        }
        .stage-tabs-wrapper .stage-tab-btn {
            flex-shrink: 0;
        }
        .stage-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 16px;
            border-radius: var(--radius-sm);
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 600;
            font-size: 13.5px;
            transition: all 0.2s ease;
            box-shadow: var(--shadow-sm);
        }
        .stage-tab-btn:hover {
            background: var(--surface-secondary);
            color: var(--primary);
            border-color: var(--primary);
            transform: translateY(-1px);
            text-decoration: none;
            box-shadow: var(--shadow);
        }
        .stage-tab-btn.active {
            background: #2563eb;
            color: #fff;
            border-color: #2563eb;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
        }
        .stage-tab-btn .badge {
            font-size: 11px;
            padding: 3px 7px;
            border-radius: 20px;
        }
        .stage-tab-btn.active .badge {
            background: rgba(15, 23, 42, 0.3) !important;
            color: #fff !important;
            border: 0 !important;
        }
        .stage-tab-btn:not(.active) .badge {
            background: var(--surface-secondary);
            color: var(--text-secondary);
            border: 1px solid var(--border);
        }
        @media (max-width: 768px) {
            .pagination-wrapper {
                flex-direction: column;
                gap: 15px;
            }
            .pagination-info {
                text-align: center;
            }
            .pagination-list {
                flex-wrap: wrap;
                justify-content: center;
            }
            .pagination-link {
                padding: 6px 10px;
                min-width: 36px;
                height: 36px;
                font-size: 13px;
            }
            .pagination-prev span,
            .pagination-next span {
                display: none;
            }
            .stage-tabs-wrapper {
                gap: 6px;
            }
            .stage-tab-btn {
                padding: 7px 12px;
                font-size: 12px;
            }
        }
    </style>

    <div class="container-fluid">
        @include('layouts.includes.breadcrumb', ['page' => __('main.bookings')])

        <!-- Status / Stage Tabs -->
        @php
            $currentStage = $currentStage ?? request('stage', request('status', 'all'));
            $tabItems = [
                'all'       => ['label' => 'الكل', 'icon' => 'fas fa-layer-group', 'count' => $stageCounts['all'] ?? 0],
                'assigned'  => ['label' => 'التخصيص', 'icon' => 'fas fa-tasks', 'count' => $stageCounts['assigned'] ?? 0],
                'waiting'   => ['label' => 'الانتظار', 'icon' => 'fas fa-hourglass-half', 'count' => $stageCounts['waiting'] ?? 0],
                'loading'   => ['label' => 'التحميل', 'icon' => 'fas fa-truck-loading', 'count' => $stageCounts['loading'] ?? 0],
                'unloading' => ['label' => 'التعتيق', 'icon' => 'fas fa-dolly', 'count' => $stageCounts['unloading'] ?? 0],
                'invoiced'  => ['label' => 'فواتير منتهية', 'icon' => 'fas fa-file-invoice-dollar', 'count' => $stageCounts['invoiced'] ?? 0],
            ];
            // مراحل المسارات الأخرى بعد الأساسية؛ الشريط يتمرر أفقيًا.
            // Path stage tabs from workflow (clearance is dashboard-only — no app stage tab).
            $pathTabIcons = [
                'stuffing' => 'fas fa-boxes',
                'inbound_release' => 'fas fa-sign-out-alt', 'inbound_empty_return' => 'fas fa-undo',
                'reefer_loading' => 'fas fa-snowflake', 'reefer_unloading' => 'fas fa-temperature-low',
            ];
            foreach (\App\Services\ShipmentWorkflow::tabs() as $pathTab => $meta) {
                if ($pathTab === 'specification' || $pathTab === 'waiting' || ! isset($pathTabIcons[$pathTab])) {
                    continue;
                }
                $tabItems[$pathTab] = [
                    'label' => \App\Services\ShipmentWorkflow::LABELS[$pathTab],
                    'icon' => $pathTabIcons[$pathTab],
                    'count' => $stageCounts[$pathTab] ?? 0,
                ];
            }
        @endphp
        <div class="stage-tabs-wrapper">
            @foreach($tabItems as $stageKey => $tab)
                @php
                    $isActive = ($currentStage == $stageKey) || ($stageKey == 'all' && (empty($currentStage) || $currentStage == 'all'));
                    $queryParams = request()->except(['stage', 'status', 'page']);
                    if ($stageKey !== 'all') {
                        $queryParams['stage'] = $stageKey;
                    }
                @endphp
                <a href="{{ route('bookings.index', $queryParams) }}"
                   class="stage-tab-btn {{ $isActive ? 'active' : '' }}">
                    <i class="{{ $tab['icon'] }}"></i>
                    <span>{{ $tab['label'] }}</span>
                    <span class="badge">{{ $tab['count'] }}</span>
                </a>
            @endforeach
        </div>

        <!-- Filters Card -->
        <div class="card filter-card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="fas fa-filter"></i> {{ __('admin.search') }} و {{ __('admin.filter') }}
                </h5>
            </div>
            <div class="card-body">
                <form method="GET" action="{{ route('bookings.index') }}" id="filterForm">
                    @if(request('per_page'))
                        <input type="hidden" name="per_page" value="{{ request('per_page') }}">
                    @endif
                    <div class="row">
                        <!-- Search Input -->
                        <div class="col-md-3 mb-3">
                            <label class="form-label">{{ __('admin.search') }}</label>
                            <div class="search-input-group">
                                <input type="text" name="search" class="form-control"
                                        value="{{ request('search') }}"
                                        placeholder="رقم حجز / حاوية / فاتورة / اسم شركة...">
                                <i class="fas fa-search search-icon"></i>
                            </div>
                        </div>

                        <!-- Stage Filter -->
                        <div class="col-md-2 mb-3">
                            <label class="form-label">المرحلة</label>
                            <select name="stage" class="form-control">
                                <option value="" {{ ($currentStage == 'all' || empty($currentStage)) ? 'selected' : '' }}>{{ __('admin.all') }}</option>
                                <option value="assigned" {{ $currentStage == 'assigned' ? 'selected' : '' }}>التخصيص (Assigned)</option>
                                <option value="waiting" {{ $currentStage == 'waiting' ? 'selected' : '' }}>الانتظار (Waiting)</option>
                                <option value="loading" {{ $currentStage == 'loading' ? 'selected' : '' }}>التحميل (Loading)</option>
                                <option value="unloading" {{ $currentStage == 'unloading' ? 'selected' : '' }}>التعتيق (Unloading)</option>
                                <option value="invoiced" {{ $currentStage == 'invoiced' ? 'selected' : '' }}>فواتير منتهية (Invoiced)</option>
                                @foreach ($pathTabIcons as $pathTab => $icon)
                                    <option value="{{ $pathTab }}" {{ $currentStage == $pathTab ? 'selected' : '' }}>{{ \App\Services\ShipmentWorkflow::LABELS[$pathTab] }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Date From Filter -->
                        <div class="col-md-2 mb-3">
                            <label class="form-label">{{ __('admin.date_from') ?? 'تاريخ من' }}</label>
                            <input type="date" name="date_from" class="form-control"
                                    value="{{ request('date_from') }}">
                        </div>

                        <!-- Date To Filter -->
                        <div class="col-md-2 mb-3">
                            <label class="form-label">{{ __('admin.date_to') ?? 'تاريخ إلى' }}</label>
                            <input type="date" name="date_to" class="form-control"
                                    value="{{ request('date_to') }}">
                        </div>

                        <!-- Company Filter -->
                        <div class="col-md-2 mb-3">
                            <label class="form-label">{{ __('main.company') }}</label>
                            <select name="company" class="form-control">
                                <option value="">{{ __('admin.all') }}</option>
                                @foreach ($companies as $company)
                                    <option value="{{ $company->id }}"
                                            {{ request('company') == $company->id ? 'selected' : '' }}>
                                        {{ $company->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Tax Status Filter -->
                        <div class="col-md-2 mb-3">
                            <label class="form-label">{{ __('admin.taxed_status') }}</label>
                            <select name="tax_status" class="form-control">
                                <option value="">{{ __('admin.all') }}</option>
                                <option value="1" {{ request('tax_status') == '1' ? 'selected' : '' }}>
                                    {{ __('admin.taxed') }}
                                </option>
                                <option value="0" {{ request('tax_status') == '0' ? 'selected' : '' }}>
                                    {{ __('admin.not_taxed') }}
                                </option>
                            </select>
                        </div>

                        <!-- Invoice Status Filter -->
                        <div class="col-md-2 mb-3">
                            <label class="form-label">حالة الفاتورة</label>
                            <select name="invoice_status" class="form-control">
                                <option value="">{{ __('admin.all') }}</option>
                                <option value="1" {{ request('invoice_status') == '1' ? 'selected' : '' }}>
                                    تم إنشاء فاتورة
                                </option>
                                <option value="0" {{ request('invoice_status') == '0' ? 'selected' : '' }}>
                                    لم يتم إنشاء فاتورة
                                </option>
                            </select>
                        </div>

                        <!-- Action Buttons -->
                        <div class="col-md-2 mb-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> {{ __('admin.search') }}
                            </button>
                        </div>
                    </div>

                    <!-- Active Filters -->
                    @if(request()->hasAny(['search', 'arrival_date', 'company', 'tax_status', 'invoice_status', 'stage', 'status']))
                        <div class="row mt-2">
                            <div class="col-12">
                                <small class="text-muted">الفلاتر النشطة:</small>
                                @if(request('stage') && request('stage') !== 'all')
                                    @php
                                        $stageLabels = [
                                            'assigned' => 'التخصيص',
                                            'waiting' => 'الانتظار',
                                            'loading' => 'التحميل',
                                            'unloading' => 'التعتيق',
                                            'invoiced' => 'فواتير منتهية',
                                        ] + \App\Services\ShipmentWorkflow::LABELS;
                                    @endphp
                                    <span class="filter-badge">
                                        المرحلة: {{ $stageLabels[request('stage')] ?? request('stage') }}
                                        <a href="{{ route('bookings.index', request()->except(['stage', 'status'])) }}" class="ml-2 text-danger">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </span>
                                @endif
                                @if(request('search'))
                                    <span class="filter-badge">
                                        بحث: {{ request('search') }}
                                        <a href="{{ route('bookings.index', request()->except('search')) }}" class="ml-2 text-danger">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </span>
                                @endif
                                @if(request('arrival_date'))
                                    <span class="filter-badge">
                                        تاريخ: {{ request('arrival_date') }}
                                        <a href="{{ route('bookings.index', request()->except('arrival_date')) }}" class="ml-2 text-danger">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </span>
                                @endif
                                @if(request('company'))
                                    <span class="filter-badge">
                                        شركة: {{ $companies->find(request('company'))->name ?? '' }}
                                        <a href="{{ route('bookings.index', request()->except('company')) }}" class="ml-2 text-danger">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </span>
                                @endif
                                @if(request('tax_status') !== null && request('tax_status') !== '')
                                    <span class="filter-badge">
                                        ضريبة: {{ request('tax_status') == '1' ? 'معفى' : 'غير معفى' }}
                                        <a href="{{ route('bookings.index', request()->except('tax_status')) }}" class="ml-2 text-danger">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </span>
                                @endif
                                @if(request('invoice_status') !== null && request('invoice_status') !== '')
                                    <span class="filter-badge">
                                        فاتورة: {{ request('invoice_status') == '1' ? 'تم الإنشاء' : 'لم يتم الإنشاء' }}
                                        <a href="{{ route('bookings.index', request()->except('invoice_status')) }}" class="ml-2 text-danger">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </span>
                                @endif
                                <a href="{{ route('bookings.index') }}" class="btn btn-sm btn-outline-danger ml-2">
                                    <i class="fas fa-times"></i> إزالة جميع الفلاتر
                                </a>
                            </div>
                        </div>
                    @endif
                </form>
            </div>
        </div>

        <!-- Bookings Table Card -->
        <div class="card card-custom gutter-b lft-simple-card lft-simple-card--wide">
            <div class="card-header flex-wrap py-4">
                <div class="card-title">
                    <h3 class="card-label">
                        {{ __('main.bookings') }}
                        <span class="text-muted font-size-sm ml-2">
                            ({{ $bookings->total() }} {{ __('admin.result') }})
                        </span>
                    </h3>
                </div>
                <div class="card-toolbar">
                    @if (auth()->user()->hasPermissionTo('bookings.create'))
                        <a href="{{ route('bookings.create') }}" class="btn btn-primary font-weight-bolder">
                            <i class="fas fa-plus"></i> {{ __('admin.add_new_booking') }}
                        </a>
                    @endif
                    @if($bookings->count() > 0)
                        <a class="btn btn-success ml-2"
                            href="{{ route('booking_container.export', request()->only(['search', 'date_from', 'date_to', 'company', 'tax_status', 'invoice_status', 'stage', 'status'])) }}"
                            title="{{ __('admin.export') }}">
                            <i class="fas fa-download"></i> {{ __('admin.export') }}
                        </a>
                    @endif
                </div>
            </div>

            <div class="card-body">
                @if($bookings->count() > 0)
                    <div class="table-container">
                        <div class="table-responsive">
                            <table class="table table-hover bookings-table no-datatable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المرحلة</th>
                                    <th>{{ __('admin.company_name') }}</th>
                                    <th>{{ __('admin.responsible_employee') }}</th>
                                    <th>{{ __('main.factory') }}</th>
                                    <th>{{ __('admin.booking_number') }}</th>
                                    <th>{{ __('admin.taxed_status') }}</th>
                                    <th>حالة الفاتورة</th>
                                    <th>{{ __('admin.created_at') }}</th>
                                    <th>الفاتورة</th>
                                    <th>الملاحظات</th>
                                    <th>{{ __('admin.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($bookings as $booking)
                                    <tr>
                                        <td><strong>{{ $booking->id }}</strong></td>
                                        <td>
                                            @php $stageInfo = $booking->stage_info; @endphp
                                            <span class="badge {{ $stageInfo['badge'] }} badge-custom" style="white-space: nowrap;">
                                                <i class="{{ $stageInfo['icon'] }} mr-1"></i> {{ $stageInfo['label'] }}
                                            </span>
                                        </td>
                                        <td>{{ $booking->company->name ?? '__' }}</td>
                                        <td>{{ $booking->employee_name ?? '__' }}</td>
                                        <td>{{ $booking?->factory?->name ?? '__' }}</td>
                                        <td>
                                            <span class="badge badge-info badge-custom">
                                                {{ $booking->booking_number }}
                                            </span>
                                            @if (\App\Services\ShipmentWorkflow::of($booking) === \App\Services\ShipmentWorkflow::REEFER)
                                                <span class="badge badge-primary badge-custom d-block mt-1" style="white-space: nowrap;">
                                                    <i class="fas fa-snowflake"></i> براد
                                                </span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge badge-{{ $booking->company && $booking->company->taxed == 0 ? 'danger' : 'success' }} badge-custom">
                                                <i class="fa fa-{{ $booking->company && $booking->company->taxed == 0 ? 'xmark' : 'check' }}"></i>
                                                {{ $booking->taxed_invoice }}
                                            </span>
                                        </td>
                                        <td>
                                            @if(!is_null($booking->invoice?->invoice_number))
                                                <div class="d-flex flex-column">
                                                    <span class="badge badge-success badge-custom mb-1">
                                                        <i class="fas fa-check"></i> تم إنشاء فاتورة
                                                    </span>
                                                    <span class="badge badge-info badge-custom" style="font-size: 0.75rem;">
                                                        <i class="fas fa-file-invoice"></i> {{ $booking->invoice->invoice_number }}
                                                    </span>
                                                </div>
                                            @else
                                                <span class="badge badge-warning badge-custom">
                                                    <i class="fas fa-clock"></i> لم يتم إنشاء فاتورة
                                                </span>
                                            @endif
                                        </td>
                                        <td>{{ $booking->created_at ? \Carbon\Carbon::parse($booking->created_at)->format('Y-m-d') : '__' }}</td>
                                        <td>
                                            @if (is_null($booking->invoice?->invoice_number))
                                                <a class="btn btn-sm btn-primary" href="{{ route('booking-invoices.create', $booking->id) }}">
                                                    <i class="fas fa-plus"></i> إنشاء فاتورة
                                                </a>
                                            @else
                                                <div class="d-flex flex-column gap-1">
                                                    <a href="{{ route('booking-invoices.edit', $booking->invoice->id) }}" class="btn btn-sm btn-warning">
                                                        <i class="fas fa-edit"></i> تعديل
                                                    </a>
                                                    <a href="{{ route('booking-invoices.show', ['booking_invoice' => $booking->invoice->id]) }}" class="btn btn-sm btn-info">
                                                        <i class="fas fa-eye"></i> عرض
                                                    </a>
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            @php $notesCount = $bookingNoteCounts[$booking->id] ?? 0; @endphp
                                            <a href="{{ route('bookings.booking_notes', ['booking' => $booking->id]) }}"
                                                class="btn btn-sm {{ $notesCount > 0 ? 'btn-warning font-weight-bold' : 'btn-secondary' }}"
                                                title="{{ $notesCount > 0 ? 'يوجد ' . $notesCount . ' ملاحظة على هذا الحجز' : 'لا توجد ملاحظات' }}">
                                                <i class="fas fa-sticky-note"></i> الملاحظات
                                                @if ($notesCount > 0)
                                                    <span class="badge badge-danger ml-1">{{ $notesCount }}</span>
                                                @endif
                                            </a>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                @if (auth()->user()->hasPermissionTo('bookings.index'))
                                                    <a href="{{ route('bookings.show', $booking->id) }}"
                                                        class="btn btn-sm btn-light btn-hover-success"
                                                        title="{{ __('admin.show') }}">
                                                        <i class="fas fa-eye text-success"></i>
                                                    </a>
                                                @endif
                                                @if (auth()->user()->hasPermissionTo('bookings.update'))
                                                    <a href="{{ route('bookings.edit', $booking->id) }}"
                                                        class="btn btn-sm btn-light btn-hover-primary"
                                                        title="{{ __('admin.edit') }}">
                                                        <i class="fas fa-edit text-primary"></i>
                                                    </a>
                                                @endif
                                                @if (auth()->user()->hasPermissionTo('bookings.delete'))
                                                    <button class="btn btn-sm btn-light btn-hover-danger delete"
                                                            onclick="Delete('{{ $booking->id }}')"
                                                            title="{{ __('admin.delete') }}">
                                                        <i class="fas fa-trash text-danger"></i>
                                                    </button>
                                                @endif
                                                <a href="{{ route('bookings.booking_papers', ['booking' => $booking->id]) }}"
                                                    class="btn btn-sm btn-light btn-hover-info"
                                                    title="{{ __('admin.papers') }}">
                                                    <i class="fas fa-file text-info"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        </div>

                        <!-- Custom Pagination -->
                        <div class="pagination-wrapper">
                            <div class="d-flex align-items-center gap-3">
                                <div class="pagination-info">
                                    <i class="fas fa-info-circle"></i>
                                    عرض {{ $bookings->firstItem() ?? 0 }} إلى {{ $bookings->lastItem() ?? 0 }} من {{ $bookings->total() }} نتيجة
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <label for="perPageSelect" class="mb-0 text-muted font-weight-bold" style="font-size: 0.9rem;">عرض:</label>
                                    <select id="perPageSelect" class="form-control form-control-sm" style="width: auto; min-width: 80px;" onchange="changePerPage(this.value)">
                                        @for($i = 15; $i <= 100; $i+=15)
                                            <option value="{{ $i }}" {{ (request('per_page', 15) == $i) ? 'selected' : '' }}>{{ $i }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>
                            <div class="custom-pagination">
                                @php
                                    $currentPage = $bookings->currentPage();
                                    $lastPage = $bookings->lastPage();
                                    $queryParams = request()->query();
                                @endphp

                                <ul class="pagination-list">
                                    {{-- Previous Button --}}
                                    <li class="pagination-item {{ $currentPage == 1 ? 'disabled' : '' }}">
                                        @if($currentPage > 1)
                                            <a href="{{ $bookings->appends($queryParams)->url($currentPage - 1) }}" class="pagination-link pagination-prev">
                                                <i class="fas fa-chevron-right"></i>
                                                <span>السابق</span>
                                            </a>
                                        @else
                                            <span class="pagination-link pagination-prev disabled">
                                                <i class="fas fa-chevron-right"></i>
                                                <span>السابق</span>
                                            </span>
                                        @endif
                                    </li>

                                    {{-- Page Numbers --}}
                                    @if($lastPage <= 7)
                                        {{-- Show all pages if total pages <= 7 --}}
                                        @for($i = 1; $i <= $lastPage; $i++)
                                            <li class="pagination-item {{ $i == $currentPage ? 'active' : '' }}">
                                                <a href="{{ $bookings->appends($queryParams)->url($i) }}" class="pagination-link">
                                                    {{ $i }}
                                                </a>
                                            </li>
                                        @endfor
                                    @else
                                        {{-- Show first page --}}
                                        @if($currentPage > 3)
                                            <li class="pagination-item">
                                                <a href="{{ $bookings->appends($queryParams)->url(1) }}" class="pagination-link">1</a>
                                            </li>
                                            @if($currentPage > 4)
                                                <li class="pagination-item disabled">
                                                    <span class="pagination-link">...</span>
                                                </li>
                                            @endif
                                        @endif

                                        {{-- Show pages around current page --}}
                                        @for($i = max(1, $currentPage - 2); $i <= min($lastPage, $currentPage + 2); $i++)
                                            <li class="pagination-item {{ $i == $currentPage ? 'active' : '' }}">
                                                <a href="{{ $bookings->appends($queryParams)->url($i) }}" class="pagination-link">
                                                    {{ $i }}
                                                </a>
                                            </li>
                                        @endfor

                                        {{-- Show last page --}}
                                        @if($currentPage < $lastPage - 2)
                                            @if($currentPage < $lastPage - 3)
                                                <li class="pagination-item disabled">
                                                    <span class="pagination-link">...</span>
                                                </li>
                                            @endif
                                            <li class="pagination-item">
                                                <a href="{{ $bookings->appends($queryParams)->url($lastPage) }}" class="pagination-link">{{ $lastPage }}</a>
                                            </li>
                                        @endif
                                    @endif

                                    {{-- Next Button --}}
                                    <li class="pagination-item {{ $currentPage == $lastPage ? 'disabled' : '' }}">
                                        @if($currentPage < $lastPage)
                                            <a href="{{ $bookings->appends($queryParams)->url($currentPage + 1) }}" class="pagination-link pagination-next">
                                                <span>التالي</span>
                                                <i class="fas fa-chevron-left"></i>
                                            </a>
                                        @else
                                            <span class="pagination-link pagination-next disabled">
                                                <span>التالي</span>
                                                <i class="fas fa-chevron-left"></i>
                                            </span>
                                        @endif
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                        <p class="text-muted">{{ __('admin.no_data') }}</p>
                        @if (auth()->user()->hasPermissionTo('bookings.create'))
                            <a href="{{ route('bookings.create') }}" class="btn btn-primary">
                                <i class="fas fa-plus"></i> {{ __('admin.add_new_booking') }}
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
    </div>
@endsection

@push('js')
    <script>
        (function($) {
            "use strict";

            // Auto submit form on filter change (optional)
            // $('select[name="company"], select[name="tax_status"], select[name="invoice_status"]').on('change', function() {
            //     $('#filterForm').submit();
            // });

            // Clear search on X click
            $('.search-input-group .form-control').on('input', function() {
                if ($(this).val() === '') {
                    // Optionally auto-submit when cleared
                }
            });
        })(jQuery);

        function Delete(id) {
            Swal.fire({
                title: "{{ __('alerts.are_you_sure') }}",
                text: "{{ __('alerts.not_revert_information') }}",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: "{{ __('alerts.confirm') }}",
                cancelButtonText: "{{ __('alerts.cancel') }}",
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-primary mx-1',
                    cancelButton: 'btn btn-secondary mx-1',
                },
            }).then((result) => {
                if (result.isConfirmed) {
                    var url = '{{ route('bookings.destroy', ':id') }}';
                    url = url.replace(':id', id);
                    var token = '{{ csrf_token() }}';

                    $.ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    $.ajax({
                        url: url,
                        type: 'DELETE',
                        success: function(response) {
                            Swal.fire({
                                title: "{{ __('alerts.done') }}",
                                icon: 'success',
                                showConfirmButton: false,
                                timer: 2000,
                                timerProgressBar: true,
                            }).then(() => {
                                location.reload();
                            });
                        },
                        error: function() {
                            Swal.fire({
                                title: "{{ __('alerts.error') }}",
                                text: "حدث خطأ أثناء الحذف",
                                icon: 'error',
                            });
                        }
                    });
                }
            });
        }

        function changePerPage(value) {
            const url = new URL(window.location.href);
            url.searchParams.set('per_page', value);
            url.searchParams.set('page', '1'); // العودة للصفحة الأولى عند تغيير عدد العناصر
            window.location.href = url.toString();
        }
    </script>
@endpush
