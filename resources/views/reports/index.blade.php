<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KIM Rx</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; display: flex; background: #f5f7fb; color: #172033; }
        .content { flex: 1; width: 100%; max-width: 100%; padding: 20px; }
        .topbar, .panel {
            background: #fff;
            border-radius: 18px;
            padding: 22px;
            box-shadow: 0 16px 34px rgba(15, 23, 42, 0.08);
            margin-bottom: 20px;
        }
        .topbar { display: flex; justify-content: space-between; align-items: flex-start; gap: 18px; }
        .topbar h1 { margin: 0 0 6px; font-size: 30px; }
        .topbar p, .panel-subtitle { margin: 0; color: #667085; }
        .range-chip { padding: 10px 14px; border-radius: 999px; background: #eef4ff; color: #1e40af; font-weight: 700; white-space: nowrap; }
        .topbar-actions, .action-group { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
        .filters, .custom-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .filters { justify-content: space-between; }
        .period-links, .report-nav { display: flex; flex-wrap: wrap; gap: 10px; }
        .period-links a {
            text-decoration: none;
            color: #155eef;
            background: #eef4ff;
            border: 1px solid #dbe5ff;
            padding: 10px 14px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 13px;
        }
        .period-links a.active { background: #155eef; color: #fff; border-color: #155eef; }
        .custom-form input, .custom-form select {
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid #d0d5dd;
            background: #fff;
            min-width: 180px;
        }
        .custom-form label { display: grid; gap: 6px; color: #344054; font-size: 13px; font-weight: 700; }
        .customer-search { position: relative; min-width: 360px; }
        .customer-search input[type="search"] { width: 100%; min-width: 0; }
        .customer-search-results {
            position: absolute;
            z-index: 30;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            display: none;
            max-height: 240px;
            overflow-y: auto;
            padding: 5px;
            border: 1px solid #d0d5dd;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
        }
        .customer-search-results.is-open { display: block; }
        .customer-search-option {
            display: block;
            width: 100%;
            padding: 9px 10px;
            border: 0;
            border-radius: 7px;
            background: transparent;
            color: #172033;
            text-align: left;
            cursor: pointer;
        }
        .customer-search-option:hover,
        .customer-search-option.is-active { background: #eef4ff; color: #1d4ed8; }
        .customer-search-empty { padding: 9px 10px; color: #667085; font-weight: 400; }
        html[data-theme="dark"] .customer-search-results {
            border-color: #334155;
            background: #111827;
        }
        html[data-theme="dark"] .customer-search-option { color: #e5e7eb; }
        html[data-theme="dark"] .customer-search-option:hover,
        html[data-theme="dark"] .customer-search-option.is-active { background: #1e3a5f; color: #bfdbfe; }
        html[data-theme="dark"] .customer-search-empty { color: #94a3b8; }
        .btn {
            border: none;
            border-radius: 10px;
            padding: 10px 16px;
            cursor: pointer;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-primary { background: #1d4ed8; color: #fff; }
        .btn-light { background: #eef2ff; color: #1e3a8a; }
        .btn-soft { background: #f8fafc; color: #344054; border: 1px solid #d0d5dd; }
        .report-nav { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
        .report-card {
            border: 1px solid #dbe3ef;
            border-radius: 14px;
            background: linear-gradient(180deg, #ffffff, #f8fafc);
            color: #172033;
            padding: 14px;
            text-decoration: none;
            min-height: 108px;
        }
        .report-card strong { display: block; margin-bottom: 8px; font-size: 16px; }
        .report-card span { color: #667085; font-size: 13px; line-height: 1.35; }
        .report-card.active { border-color: #1d4ed8; box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12); }
        .directory-panel { padding: 26px 30px; }
        .directory-title { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; margin-bottom: 20px; }
        .directory-title h2 { margin: 0; font-size: 24px; }
        .directory-title p { margin: 6px 0 0; color: #667085; }
        .reports-directory-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 34px; }
        .report-column-title {
            color: #0f766e;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .08em;
            font-size: 12px;
            margin: 0 0 8px;
        }
        .report-list { border-top: 1px solid #e5e7eb; }
        .report-row {
            min-height: 48px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid #e5e7eb;
            text-decoration: none;
            color: #006fbf;
            padding: 0 8px;
            font-size: 15px;
            font-weight: 700;
            transition: background .15s ease, color .15s ease, padding-left .15s ease;
        }
        .report-row:hover { background: #eef7ff; color: #0b4f9f; padding-left: 14px; }
        .report-icon {
            width: 10px;
            height: 10px;
            border-radius: 3px;
            background: linear-gradient(135deg, #ef2b2d, #12a8e0);
            box-shadow: 0 0 0 3px #eef7ff;
            flex: 0 0 auto;
        }
        .selected-report-panel { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .selected-report-panel strong { color:#101828; }
        .selected-report-panel span { color:#667085; font-size:13px; }
        .cards-grid, .insight-grid, .mini-stat-list {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .two-up { display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:20px; }
        .summary-card, .mini-stat {
            border-radius: 16px;
            padding: 18px;
            background: linear-gradient(180deg, #ffffff, #f8fafc);
            border: 1px solid #e5e7eb;
        }
        .summary-card .label, .mini-stat .name, .eyebrow {
            color: #1d4ed8;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 800;
        }
        .summary-card .value, .mini-stat .amount {
            margin-top: 10px;
            font-size: 26px;
            font-weight: 900;
            line-height: 1.1;
            word-break: break-word;
        }
        .summary-card .meta { margin-top: 10px; font-size: 13px; color: #475467; }
        .tone-emerald { border-top: 4px solid #12b76a; }
        .tone-teal { border-top: 4px solid #0f766e; }
        .tone-rose { border-top: 4px solid #e11d48; }
        .tone-blue { border-top: 4px solid #2563eb; }
        .tone-amber { border-top: 4px solid #f59e0b; }
        .tone-violet { border-top: 4px solid #7c3aed; }
        .tone-slate { border-top: 4px solid #475467; }
        .channel-grid { display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap:20px; }
        .channel-card { padding: 22px; border-radius: 20px; border: 1px solid #dbe3ef; background: linear-gradient(180deg, #ffffff, #f8fafc); }
        .channel-card .label { color:#16a34a; font-size:13px; font-weight:800; text-transform:uppercase; letter-spacing:0.06em; }
        .channel-card .value { margin-top:12px; font-size:34px; font-weight:900; line-height:1.05; }
        .channel-card .subline, .channel-card .footer { margin-top:10px; color:#344054; font-size:14px; }
        .table-wrap { width: 100%; overflow-x: auto; border-radius: 16px; border: 1px solid #eaecf0; }
        .data-table, .profit-table { width: 100%; border-collapse: collapse; min-width: 860px; background: #fff; }
        .data-table th, .data-table td, .profit-table th, .profit-table td { padding: 11px 12px; border-bottom: 1px solid #eaecf0; text-align: left; vertical-align: top; }
        .data-table th, .profit-table th { background: #f8fafc; color: #344054; font-size: 12px; text-transform: uppercase; letter-spacing: 0.04em; }
        .profit-table .amount, .text-right { text-align: right; }
        .empty-state { padding: 18px; border-radius: 14px; background: #f8fafc; color: #667085; border: 1px dashed #d0d5dd; }
        .text-muted { color: #667085; }
        .audit-note { margin-top: 16px; padding: 14px 16px; border-radius: 14px; background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; }
        .movement-badge { display: inline-flex; align-items: center; min-height: 28px; padding: 5px 9px; border-radius: 999px; font-size: 12px; font-weight: 800; white-space: nowrap; }
        .movement-fast { background: #dcfce7; color: #166534; }
        .movement-normal { background: #dbeafe; color: #1e40af; }
        .movement-slow { background: #ffedd5; color: #9a3412; }
        .movement-no_movement { background: #fee2e2; color: #991b1b; }
        .movement-new { background: #fef3c7; color: #92400e; }
        .movement-out_of_stock { background: #e5e7eb; color: #374151; }
        .staff-chart { display: grid; gap: 12px; margin: 18px 0 24px; }
        .staff-chart-row { display: grid; grid-template-columns: minmax(150px, 220px) minmax(220px, 1fr) minmax(120px, auto); gap: 14px; align-items: center; }
        .staff-chart-name { min-width: 0; }
        .staff-chart-name strong { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .staff-chart-name span { color: #667085; font-size: 12px; }
        .staff-chart-track { height: 20px; overflow: hidden; border-radius: 4px; background: #eef2f6; }
        .staff-chart-bar { height: 100%; min-width: 0; border-radius: 4px; }
        .staff-chart-value { font-weight: 800; text-align: right; white-space: nowrap; }
        .staff-detail-toggle { border: 0; padding: 0; background: transparent; color: #155eef; font: inherit; font-weight: 800; text-align: left; cursor: pointer; }
        .staff-detail-toggle small { display: block; margin-top: 3px; color: #667085; font-size: 11px; font-weight: 600; }
        .staff-detail-row td { padding: 0 !important; background: #f8fafc; }
        .staff-detail-grid { display: grid; grid-template-columns: repeat(6, minmax(120px, 1fr)); gap: 1px; background: #e5e7eb; }
        .staff-detail-metric { padding: 14px; background: #f8fafc; }
        .staff-detail-metric span { display: block; color: #667085; font-size: 11px; font-weight: 800; text-transform: uppercase; }
        .staff-detail-metric strong { display: block; margin-top: 6px; font-size: 15px; }
        .method-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:14px; }
        .method-card { border-radius: 16px; padding: 18px; color: #fff; background: linear-gradient(135deg, #334155, #64748b); }
        .method-label { font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; }
        .method-value { margin-top: 10px; font-size: 26px; font-weight: 900; }
        .tone-cash { background: linear-gradient(135deg, #047857, #34d399); }
        .tone-mtn { background: linear-gradient(135deg, #a16207, #eab308); }
        .tone-airtel { background: linear-gradient(135deg, #b42318, #ef4444); }
        .tone-bank { background: linear-gradient(135deg, #1d4ed8, #60a5fa); }
        .tone-cheque { background: linear-gradient(135deg, #4f46e5, #8b5cf6); }
        @media (max-width: 1280px) {
            .report-nav, .cards-grid, .insight-grid, .reports-directory-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .channel-grid, .two-up { grid-template-columns: 1fr; }
        }
        @media (max-width: 760px) {
            body { flex-direction: column; }
            .topbar { flex-direction: column; }
            .report-nav, .cards-grid, .insight-grid, .mini-stat-list, .reports-directory-grid { grid-template-columns: 1fr; }
            .custom-form input, .custom-form select, .custom-form .btn { width: 100%; }
            .customer-search { width: 100%; min-width: 0; }
            .staff-chart-row { grid-template-columns: 1fr; gap: 5px; }
            .staff-chart-value { text-align: left; }
            .staff-detail-grid { grid-template-columns: repeat(2, minmax(120px, 1fr)); }
        }
    </style>
</head>
<body>
    @include('layouts.sidebar')

    @php
        $formatMoney = fn ($value) => number_format((float) $value, 2);
        $formatCount = fn ($value) => number_format((float) $value, 0);
        $activeReport = $activeReport ?? 'overview';
        $activeReportMeta = $activeReportMeta ?? ['label' => 'Overview', 'description' => 'Reports'];
        $periodLinkFilters = request()->except(['period', 'date_from', 'date_to']);
        $profitResetFilters = request()->except(['profit_dispenser_id', 'profit_customer_id', 'profit_document_search', 'profit_sale_type']);
        $isReportDirectory = ! request()->filled('report');
        $directoryGroups = [
            [
                'label' => 'Sales & Profit',
                'reports' => [
                    ['label' => 'Business Summary', 'report' => 'overview'],
                    ['label' => 'Sales Transactions', 'report' => 'sales'],
                    ['label' => 'Medicine Sales Ranking', 'report' => 'top_products'],
                    ['label' => 'Sales Performance Report', 'report' => 'profit_detail'],
                    ['label' => 'Profit Summary', 'report' => 'profit_loss'],
                    ['label' => 'Collections By Payment Method', 'report' => 'money_methods'],
                ],
            ],
            [
                'label' => 'Stock & Purchases',
                'reports' => [
                    ['label' => 'Stock Watchlist', 'report' => 'stock_risk'],
                    ['label' => 'Expired Stock Report', 'report' => 'expired_stock', 'params' => ['period' => 'custom', 'date_from' => now()->startOfYear()->toDateString(), 'date_to' => now()->toDateString()]],
                    ['label' => 'Stock Movement Report', 'report' => 'stock_movement', 'params' => ['period' => 'custom', 'date_from' => now()->subDays(89)->toDateString(), 'date_to' => now()->toDateString()]],
                    ['label' => 'Stock Aging', 'report' => 'stock_aging'],
                    ['label' => 'Opening & Closing Stock', 'report' => 'stock_reconciliation', 'params' => ['period' => 'custom', 'date_from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'date_to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString()]],
                    ['label' => 'Purchase Transactions', 'report' => 'purchases'],
                    ['label' => 'Migrated Purchase History', 'report' => 'migrated_purchases'],
                    ['label' => 'Stock Movement Adjustments', 'report' => 'adjustments'],
                    ['label' => 'Damaged Stock Review', 'report' => 'damaged'],
                ],
            ],
            [
                'label' => 'Customers & Suppliers',
                'reports' => [
                    ['label' => 'Customer Sales Performance', 'report' => 'customers'],
                    ['label' => 'Staff Sales Performance', 'report' => 'staff'],
                    ['label' => 'Customer Balances', 'report' => 'receivables'],
                    ['label' => 'Receivables Aging', 'report' => 'receivables_aging'],
                    ['label' => 'Supplier Balances', 'report' => 'payables'],
                    ['label' => 'Payables Aging', 'report' => 'payables_aging'],
                ],
            ],
        ];
        $reportResetFilters = match ($activeReport) {
            'expired_stock' => ['report' => $activeReport, 'period' => 'custom', 'date_from' => now()->startOfYear()->toDateString(), 'date_to' => now()->toDateString()],
            'stock_movement' => ['report' => $activeReport, 'period' => 'custom', 'date_from' => now()->subDays(89)->toDateString(), 'date_to' => now()->toDateString()],
            default => ['report' => $activeReport, 'period' => 'today'],
        };
    @endphp

    <div class="content" id="mainContent">
        <div class="topbar">
            <div>
                <h1>{{ $isReportDirectory ? 'Reports' : $activeReportMeta['label'] }}</h1>
                <p>{{ $clientName }} | {{ $branchName }}@if(! $isReportDirectory) | {{ $rangeLabel }}@endif</p>
            </div>
            @if(! $isReportDirectory)
                <div class="topbar-actions">
                    <div class="range-chip">{{ $rangeLabel }}</div>
                    <div class="action-group">
                        <a href="{{ route('reports.print', request()->query() + ['report' => $activeReport, 'autoprint' => 1]) }}" class="btn btn-primary" target="_blank" rel="noopener">Print</a>
                        <a href="{{ route('reports.download', request()->query() + ['report' => $activeReport, 'format' => 'pdf']) }}" class="btn btn-light">PDF</a>
                        <a href="{{ route('reports.download', request()->query() + ['report' => $activeReport, 'format' => 'csv']) }}" class="btn btn-light">CSV</a>
                    </div>
                </div>
            @endif
        </div>

        @if($isReportDirectory)
            <div class="panel directory-panel">
                <div class="directory-title">
                    <div>
                        <h2>All Reports</h2>
                    </div>
                    <div class="range-chip">{{ $rangeLabel }}</div>
                </div>
                <div class="reports-directory-grid">
                    @foreach($directoryGroups as $group)
                        <div>
                            <div class="report-column-title">{{ $group['label'] }}</div>
                            <div class="report-list">
                                @foreach($group['reports'] as $report)
                                    @php
                                        $href = isset($report['route'])
                                            ? route($report['route'])
                                            : route('reports.index', array_merge(request()->query(), $report['params'] ?? [], ['report' => $report['report']]));
                                    @endphp
                                    <a href="{{ $href }}" class="report-row">
                                        <span class="report-icon" aria-hidden="true"></span>
                                        <span>{{ $report['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="panel selected-report-panel">
                <div>
                    <strong>{{ $activeReportMeta['label'] }}</strong>
                </div>
                <a href="{{ route('reports.index') }}" class="btn btn-soft">Back To All Reports</a>
            </div>

        <div class="panel">
            <div class="filters">
                <div class="period-links">
                    <a href="{{ route('reports.index', $periodLinkFilters + ['period' => 'today']) }}" class="{{ $filters['period'] === 'today' ? 'active' : '' }}">Today</a>
                    <a href="{{ route('reports.index', $periodLinkFilters + ['period' => 'this_week']) }}" class="{{ $filters['period'] === 'this_week' ? 'active' : '' }}">This Week</a>
                    <a href="{{ route('reports.index', $periodLinkFilters + ['period' => 'this_month']) }}" class="{{ $filters['period'] === 'this_month' ? 'active' : '' }}">This Month</a>
                </div>
                <form method="GET" action="{{ route('reports.index') }}" class="custom-form">
                    <input type="hidden" name="report" value="{{ $activeReport }}">
                    <input type="hidden" name="period" value="custom">
                    <input type="date" name="date_from" value="{{ $filters['date_from'] }}" required>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] }}" required>
                    @if($activeReport === 'stock_reconciliation')
                        <label class="filter-field">Opening imports through
                            <input type="date" name="opening_imports_through" value="{{ $stockReconciliation['import_cutoff'] }}" max="{{ $filters['date_to'] }}">
                        </label>
                    @endif
                    @if($activeReport === 'adjustments')
                        <select name="adjustment_direction">
                            <option value="">All adjustment directions</option>
                            @foreach($adjustmentDirectionOptions as $key => $label)
                                <option value="{{ $key }}" @selected($filters['adjustment_direction'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="adjustment_reason">
                            <option value="">All adjustment reasons</option>
                            @foreach($adjustmentReasonOptions as $key => $label)
                                <option value="{{ $key }}" @selected($filters['adjustment_reason'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @endif
                    @if($activeReport === 'staff')
                        <select name="staff_dispenser_id">
                            <option value="0">All Dispensers</option>
                            @foreach($profitDispenserOptions as $dispenser)
                                <option value="{{ $dispenser->id }}" @selected((int) $filters['staff_dispenser_id'] === (int) $dispenser->id)>{{ $dispenser->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    @if($activeReport === 'customers')
                        <select name="customer_dispenser_id">
                            <option value="0">All Dispensers</option>
                            @foreach($profitDispenserOptions as $dispenser)
                                <option value="{{ $dispenser->id }}" @selected((int) $filters['customer_dispenser_id'] === (int) $dispenser->id)>{{ $dispenser->name }}</option>
                            @endforeach
                        </select>
                        <select name="customer_filter_id">
                            <option value="0">All Customers</option>
                            @foreach($profitCustomerOptions as $customer)
                                <option value="{{ $customer->id }}" @selected((int) $filters['customer_filter_id'] === (int) $customer->id)>{{ $customer->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    @if($activeReport === 'stock_movement')
                        <label class="filter-field">Medicine
                            <input type="search" name="stock_movement_search" value="{{ $filters['stock_movement_search'] ?? '' }}" placeholder="Search medicine">
                        </label>
                        <label class="filter-field">Movement
                            <select name="stock_movement_class">
                                @foreach($stockMovementClassOptions as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['stock_movement_class'] ?? 'all') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
    
                @if(in_array($activeReport, ['stock_aging', 'receivables_aging', 'payables_aging'], true))
                    <label class="filter-field">As Of
                        <input type="date" name="aging_as_of" value="{{ $filters['aging_as_of'] ?? $filters['date_to'] }}">
                    </label>
                    <label class="filter-field">Age
                        <select name="aging_bucket">
                            @foreach(($agingBucketOptions ?? []) as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['aging_bucket'] ?? 'all') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if($activeReport === 'stock_aging')
                        <label class="filter-field">Medicine / Batch
                            <input type="text" name="stock_aging_search" value="{{ $filters['stock_aging_search'] ?? '' }}" placeholder="Search medicine or batch">
                        </label>
                    @endif
                    @if($activeReport === 'receivables_aging')
                        <label class="filter-field">Customer
                            <select name="receivables_aging_customer_id">
                                <option value="0">All Customers</option>
                                @foreach(($profitCustomerOptions ?? collect()) as $customer)
                                    <option value="{{ $customer->id }}" @selected((int)($filters['receivables_aging_customer_id'] ?? 0) === (int)$customer->id)>{{ $customer->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    @if($activeReport === 'payables_aging')
                        <label class="filter-field">Supplier
                            <select name="payables_aging_supplier_id">
                                <option value="0">All Suppliers</option>
                                @foreach(($supplierOptions ?? collect()) as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((int)($filters['payables_aging_supplier_id'] ?? 0) === (int)$supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                @endif                <button type="submit" class="btn btn-primary">Apply Range</button>
                    <a href="{{ route('reports.index', $reportResetFilters) }}" class="btn btn-soft">Reset</a>
                </form>
            </div>
        </div>

        @switch($activeReport)
            @case('profit_detail')
                <div class="panel">
                    <h2>Sales Performance Report</h2>
                    <form method="GET" action="{{ route('reports.index') }}" class="custom-form" style="margin:16px 0;">
                        @foreach(request()->except(['profit_dispenser_id', 'profit_customer_id', 'profit_document_search', 'profit_sale_type']) as $key => $value)
                            @if(is_array($value))
                                @foreach($value as $item)
                                    <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                                @endforeach
                            @else
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <input type="hidden" name="report" value="profit_detail">
                        <label>Sale Type
                            <select name="profit_sale_type">
                                @foreach($profitSaleTypeOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['profit_sale_type'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Dispenser
                            <select name="profit_dispenser_id">
                                <option value="0">All Dispensers</option>
                                @foreach($profitDispenserOptions as $dispenser)
                                    <option value="{{ $dispenser->id }}" @selected((int) $filters['profit_dispenser_id'] === (int) $dispenser->id)>{{ $dispenser->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        @php
                            $selectedProfitCustomer = $profitCustomerOptions->firstWhere('id', (int) $filters['profit_customer_id']);
                        @endphp
                        <label class="customer-search" data-customer-search>Customer
                            <input type="hidden" name="profit_customer_id" value="{{ $selectedProfitCustomer?->id ?? 0 }}" data-customer-id>
                            <input
                                type="search"
                                value="{{ $selectedProfitCustomer?->name ?? '' }}"
                                placeholder="Search customer name"
                                autocomplete="off"
                                aria-label="Search customer"
                                aria-autocomplete="list"
                                aria-expanded="false"
                                data-customer-input
                            >
                            <div class="customer-search-results" role="listbox" data-customer-results></div>
                        </label>
                        <label>Receipt / Invoice
                            <input
                                type="search"
                                name="profit_document_search"
                                value="{{ $filters['profit_document_search'] ?? '' }}"
                                placeholder="Search receipt or invoice"
                                autocomplete="off"
                            >
                        </label>
                        <button type="submit" class="btn btn-primary">Apply Profit Filter</button>
                        <a href="{{ route('reports.index', $profitResetFilters + ['report' => 'profit_detail']) }}" class="btn btn-soft">Clear Profit Filter</a>
                    </form>
                    <div class="mini-stat-list" style="margin-bottom:16px;">
                        <div class="mini-stat"><div class="name">Net Sales</div><div class="amount">UGX {{ $formatMoney($profitDetailTotals['revenue']) }}</div></div>
                        <div class="mini-stat"><div class="name">Cost Amount</div><div class="amount">UGX {{ $formatMoney($profitDetailTotals['cost']) }}</div></div>
                        <div class="mini-stat"><div class="name">Gross Profit</div><div class="amount">UGX {{ $formatMoney($profitDetailTotals['gross_profit']) }}</div></div>
                        <div class="mini-stat"><div class="name">Margin</div><div class="amount">{{ number_format((float) $profitDetailTotals['margin'], 1) }}%</div></div>
                    </div>
                    @if($profitDetailRows->isEmpty())
                        <div class="empty-state">No profit details were found for these filters.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Date</th><th>Invoice</th><th>Receipt</th><th>Type</th><th>Dispenser</th><th>Customer</th><th>Product</th><th>Batch</th><th class="text-right">Qty</th><th class="text-right">Cost</th><th class="text-right">Selling</th><th class="text-right">Sales</th><th class="text-right">Profit</th><th class="text-right">Margin</th></tr></thead>
                                <tbody>
                                    @foreach($profitDetailRows as $row)
                                        <tr>
                                            <td>{{ $row['sale_date'] ? \Carbon\Carbon::parse($row['sale_date'])->format('d M Y') : 'N/A' }}</td>
                                            <td>{{ $row['invoice_number'] }}</td>
                                            <td>{{ $row['receipt_number'] }}</td>
                                            <td>{{ $row['sale_type_label'] }}</td>
                                            <td>{{ $row['dispenser_name'] }}</td>
                                            <td>{{ $row['customer_name'] }}</td>
                                            <td>{{ $row['product_name'] }}</td>
                                            <td>{{ $row['batch_number'] }}</td>
                                            <td class="text-right">{{ number_format((float) $row['quantity'], 2) }}</td>
                                            <td class="text-right">UGX {{ $formatMoney($row['purchase_price']) }}</td>
                                            <td class="text-right">UGX {{ $formatMoney($row['unit_price']) }}</td>
                                            <td class="text-right">UGX {{ $formatMoney($row['total_amount']) }}</td>
                                            <td class="text-right">UGX {{ $formatMoney($row['gross_profit']) }}</td>
                                            <td class="text-right">{{ number_format((float) $row['margin'], 1) }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('profit_loss')
                <div class="panel">
                    <h2>Profit &amp; Loss Snapshot</h2>
                    <div class="table-wrap">
                        <table class="profit-table">
                            <thead><tr><th>Line</th><th class="amount">Amount</th></tr></thead>
                            <tbody>
                                @foreach($profitLossRows as $row)
                                    <tr class="{{ !empty($row['strong']) ? 'strong' : '' }}">
                                        <td>{{ $row['label'] }}</td>
                                        <td class="amount">{{ $row['amount'] < 0 ? '-' : '' }}{{ $formatMoney(abs((float) $row['amount'])) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @break

            @case('money_methods')
                <div class="panel">
                    <h2>Money Received By Method</h2>
                    <div class="method-grid">
                        @foreach($moneyByMethod as $method)
                            <div class="method-card tone-{{ $method['tone'] }}">
                                <div class="method-label">{{ $method['label'] }}</div>
                                <div class="method-value">UGX {{ $formatMoney($method['amount']) }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
                @break

            @case('staff')
                <div class="panel">
                    <h2>Staff Sales Performance</h2>
                    @if($staffPerformance->isEmpty())
                        <div class="empty-state">No approved sales were recorded in the selected range.</div>
                    @else
                        @php
                            $staffMaxGrossProfit = max(0, (float) $staffPerformance->max('gross_profit'));
                            $staffChartColors = ['#155eef', '#0f9f76', '#7c3aed', '#e67e22', '#d92d20', '#0891b2', '#4f46e5', '#ca8a04'];
                        @endphp
                        <h3>Gross Profit by Dispenser</h3>
                        <div class="staff-chart" role="img" aria-label="Gross profit comparison by dispenser">
                            @foreach($staffPerformance as $row)
                                @php
                                    $barWidth = $staffMaxGrossProfit > 0
                                        ? max(0, min(100, ((float) $row['gross_profit'] / $staffMaxGrossProfit) * 100))
                                        : 0;
                                    $barColor = $staffChartColors[$loop->index % count($staffChartColors)];
                                @endphp
                                <div class="staff-chart-row">
                                    <div class="staff-chart-name">
                                        <strong>{{ $row['staff_name'] }}</strong>
                                        <span>{{ $formatCount($row['invoice_count']) }} invoices</span>
                                    </div>
                                    <div class="staff-chart-track" aria-hidden="true">
                                        <div class="staff-chart-bar" style="width: {{ number_format($barWidth, 2, '.', '') }}%; background: {{ $barColor }};"></div>
                                    </div>
                                    <div class="staff-chart-value">UGX {{ $formatMoney($row['gross_profit']) }}</div>
                                </div>
                            @endforeach
                        </div>
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Staff</th><th class="text-right">Invoices</th><th class="text-right">Units Sold</th><th class="text-right">Revenue</th><th class="text-right">Gross Profit</th><th class="text-right">Profit / Invoice</th></tr></thead>
                                <tbody>
                                    @foreach($staffPerformance as $row)
                                        @php
                                            $staffDetailId = 'staff-performance-detail-' . $loop->index;
                                        @endphp
                                        <tr>
                                            <td>
                                                <button type="button" class="staff-detail-toggle" data-staff-detail-toggle="{{ $staffDetailId }}" aria-expanded="false" aria-controls="{{ $staffDetailId }}">
                                                    {{ $row['staff_name'] }}
                                                    <small>View details</small>
                                                </button>
                                            </td>
                                            <td class="text-right">{{ $formatCount($row['invoice_count']) }}</td>
                                            <td class="text-right">{{ number_format((float) $row['units_sold'], 2) }}</td>
                                            <td class="text-right">{{ $formatMoney($row['revenue']) }}</td>
                                            <td class="text-right">{{ $formatMoney($row['gross_profit']) }}</td>
                                            <td class="text-right">{{ $formatMoney($row['profit_per_invoice']) }}</td>
                                        </tr>
                                        <tr id="{{ $staffDetailId }}" class="staff-detail-row" hidden>
                                            <td colspan="6">
                                                <div class="staff-detail-grid">
                                                    <div class="staff-detail-metric"><span>Named Customers</span><strong>{{ $formatCount($row['named_customer_count']) }}</strong></div>
                                                    <div class="staff-detail-metric"><span>Average Sale</span><strong>UGX {{ $formatMoney($row['average_sale_value']) }}</strong></div>
                                                    <div class="staff-detail-metric"><span>Gross Margin</span><strong>{{ number_format((float) $row['gross_margin'], 1) }}%</strong></div>
                                                    <div class="staff-detail-metric"><span>Discounts Given</span><strong>UGX {{ $formatMoney($row['discounts_given']) }}</strong></div>
                                                    <div class="staff-detail-metric"><span>Retail Invoices</span><strong>{{ $formatCount($row['retail_invoice_count']) }}</strong></div>
                                                    <div class="staff-detail-metric"><span>Wholesale Invoices</span><strong>{{ $formatCount($row['wholesale_invoice_count']) }}</strong></div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('customers')
                <div class="panel">
                    <h2>Customer Sales Performance</h2>
                    @foreach($customerPerformanceGroups as $group)
                        <h3>{{ $group['label'] }}</h3>
                        @if($group['rows']->isEmpty())
                            <div class="empty-state">No {{ strtolower($group['label']) }} were recorded in this range.</div>
                        @else
                            <div class="table-wrap" style="margin-bottom:18px;">
                                <table class="data-table">
                                    <thead><tr><th>Customer</th><th class="text-right">Invoices</th><th class="text-right">Revenue</th><th class="text-right">Gross Profit</th><th class="text-right">Paid</th><th class="text-right">Balance</th><th class="text-right">Collection Rate</th></tr></thead>
                                    <tbody>
                                        @foreach($group['rows'] as $row)
                                            <tr><td>{{ $row['customer_name'] }}</td><td class="text-right">{{ $formatCount($row['invoice_count']) }}</td><td class="text-right">{{ $formatMoney($row['revenue']) }}</td><td class="text-right">{{ $formatMoney($row['gross_profit']) }}</td><td class="text-right">{{ $formatMoney($row['amount_paid']) }}</td><td class="text-right">{{ $formatMoney($row['balance_due']) }}</td><td class="text-right">{{ number_format((float) $row['collection_rate'], 1) }}%</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @endforeach
                </div>
                @break

            @case('sales')
                @if($legacySales->isNotEmpty())
                    <details class="panel">
                        <summary>Legacy Unspecified Payment Review ({{ $legacySales->count() }})</summary>
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Invoice</th><th>Receipt</th><th>Method</th><th class="text-right">Total</th></tr></thead>
                                <tbody>
                                    @foreach($legacySales as $sale)
                                        <tr><td>{{ $sale->invoice_number }}</td><td>{{ $sale->receipt_number }}</td><td>{{ $sale->payment_method }}</td><td class="text-right">{{ $formatMoney($sale->total_amount) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
                <div class="panel">
                    <h2>Range Sales Detail</h2>
                    @if($selectedSalesReport->isEmpty())
                        <div class="empty-state">No approved sales were recorded in this period.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Invoice</th><th>Channel</th><th>Customer</th><th>Date</th><th>Served By</th><th>Method</th><th class="text-right">Total</th><th class="text-right">Gross Profit</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead>
                                <tbody>
                                    @foreach($selectedSalesReport as $sale)
                                        <tr><td>{{ $sale->invoice_number }}</td><td>{{ $sale->sale_type_label ?? 'Retail' }}</td><td>{{ $sale->customer?->name ?? 'Walk-in Customer' }}</td><td>{{ optional($sale->sale_date)->format('d M Y') }}</td><td>{{ $sale->servedByUser?->name ?? 'System' }}</td><td>{{ $sale->payment_method }}</td><td class="text-right">{{ $formatMoney($sale->total_amount) }}</td><td class="text-right">{{ $formatMoney($sale->gross_profit ?? 0) }}</td><td class="text-right">{{ $formatMoney($sale->amount_paid) }}</td><td class="text-right">{{ $formatMoney($sale->balance_due) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('purchases')
                <div class="panel">
                    <h2>Range Purchase Detail</h2>
                    <p class="panel-subtitle">{{ number_format($selectedPurchaseReport->count()) }} invoices in this period.</p>
                    <div class="mini-stat-list" style="margin: 18px 0;">
                        <div class="mini-stat"><span class="name">Total Purchased</span><div class="amount">UGX {{ $formatMoney($purchaseReportTotals['purchased']) }}</div></div>
                        <div class="mini-stat"><span class="name">Paid So Far</span><div class="amount">UGX {{ $formatMoney($purchaseReportTotals['paid']) }}</div></div>
                        <div class="mini-stat"><span class="name">Outstanding Payables</span><div class="amount">UGX {{ $formatMoney($purchaseReportTotals['balance']) }}</div></div>
                    </div>
                    <p class="panel-subtitle">Current paid and outstanding balances for invoices in the selected purchase-date range, including later payments.</p>
                    @if($selectedPurchaseReport->isEmpty())
                        <div class="empty-state">No purchases were recorded in this period.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Invoice</th><th>Supplier</th><th>Date</th><th>Entered By</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead>
                                <tbody>
                                    @foreach($selectedPurchaseReport as $purchase)
                                        <tr><td><a href="{{ route('purchases.show', $purchase->id) }}">{{ $purchase->invoice_number }}</a></td><td>{{ $purchase->supplier?->name ?? 'Unknown Supplier' }}</td><td>{{ optional($purchase->purchase_date)->format('d M Y') }}</td><td>{{ $purchase->createdByUser?->name ?? 'System' }}</td><td>{{ ucfirst((string) $purchase->payment_status) }}</td><td class="text-right">{{ $formatMoney($purchase->total_amount) }}</td><td class="text-right">{{ $formatMoney($purchase->amount_paid) }}</td><td class="text-right">{{ $formatMoney($purchase->balance_due) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('migrated_purchases')
                <div class="panel">
                    <h2>Migrated Purchase History</h2>
                    <form method="GET" action="{{ route('reports.index') }}" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin:0 0 14px;">
                        @foreach(request()->except(['migrated_purchase_search', 'report']) as $key => $value)
                            @if(is_array($value))
                                @foreach($value as $nestedValue)
                                    <input type="hidden" name="{{ $key }}[]" value="{{ $nestedValue }}">
                                @endforeach
                            @else
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <input type="hidden" name="report" value="migrated_purchases">
                        <div style="min-width:280px;flex:1;">
                            <label for="migrated_purchase_search" style="display:block;font-weight:700;margin-bottom:6px;">Search Medicine</label>
                            <input id="migrated_purchase_search" type="search" name="migrated_purchase_search" value="{{ $migratedPurchaseSearch ?? '' }}" placeholder="Type medicine name, strength, or batch number" style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;">
                        </div>
                        <button type="submit" class="btn btn-primary">Search</button>
                        @if(($migratedPurchaseSearch ?? '') !== '')
                            <a class="btn btn-secondary" href="{{ route('reports.index', request()->except('migrated_purchase_search')) }}">Clear</a>
                        @endif
                    </form>
                    @if($migratedPurchaseReport->isEmpty())
                        <div class="empty-state">
                            @if(($migratedPurchaseSearch ?? '') !== '')
                                No migrated purchase history matched "{{ $migratedPurchaseSearch }}".
                            @else
                                No migrated purchase history was found in this period.
                            @endif
                        </div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Old Invoice</th><th>Supplier</th><th>Date</th><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="text-right">Qty</th><th class="text-right">Unit Cost</th><th class="text-right">Line Total</th></tr></thead>
                                <tbody>
                                    @foreach($migratedPurchaseReport as $purchase)
                                        @foreach($purchase->items as $item)
                                            <tr>
                                                <td>{{ $purchase->invoice_number }}</td>
                                                <td>{{ $purchase->supplier?->name ?? 'Unknown Supplier' }}</td>
                                                <td>{{ optional($purchase->purchase_date)->format('d M Y') }}</td>
                                                <td>{{ trim(($item->product?->name ?? 'Unknown Medicine') . ' ' . ($item->product?->strength ?? '')) }}</td>
                                                <td>{{ $item->batch_number ?? 'N/A' }}</td>
                                                <td>{{ $item->expiry_date ? \Carbon\Carbon::parse($item->expiry_date)->format('d M Y') : 'N/A' }}</td>
                                                <td class="text-right">{{ number_format((float) ($item->quantity ?? $item->received_quantity ?? 0), 2) }}</td>
                                                <td class="text-right">{{ $formatMoney($item->unit_cost) }}</td>
                                                <td class="text-right">{{ $formatMoney($item->total_cost) }}</td>
                                            </tr>
                                        @endforeach
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('adjustments')
                <div class="panel">
                    <h2>Stock Adjustments</h2>
                    @if($adjustmentBreakdown->isNotEmpty())
                        <details>
                            <summary>Money Impact By Reason</summary>
                            @include('reports.adjustment-impact')
                        </details>
                    @endif
                    <div class="mini-stat-list" style="margin-bottom:16px;">
                        @foreach($adjustmentSummaryCards as $card)
                            <div class="mini-stat"><div class="name">{{ $card['label'] }}</div><div class="amount">{{ $card['kind'] === 'money' ? $formatMoney($card['value']) : $formatCount($card['value']) }}</div></div>
                        @endforeach
                    </div>
                    <p><strong>Stock Donations (at cost): {{ $formatMoney($donationLoss) }}</strong> (included in Loss Affecting Profit)</p>
                    @if($selectedAdjustmentReport->isEmpty())
                        <div class="empty-state">No stock adjustments matched the current filter in this selected period.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Date</th><th>Direction</th><th>Reason</th><th>Medicine</th><th>Batch</th><th class="text-right">Qty</th><th class="text-right">Unit Cost</th><th class="text-right">Inventory Impact</th><th class="text-right">Loss Posted</th><th>Books Effect</th></tr></thead>
                                <tbody>
                                    @foreach($selectedAdjustmentReport as $adjustment)
                                        <tr><td>{{ optional($adjustment->adjustment_date)->format('d M Y H:i') }}</td><td>{{ $adjustment->direction_label }}</td><td>{{ $adjustment->reason_label }}</td><td>{{ $adjustment->product?->name ?? 'Unknown Product' }}</td><td>{{ $adjustment->batch?->batch_number ?? 'N/A' }}</td><td class="text-right">{{ number_format((float) $adjustment->quantity, 2) }}</td><td class="text-right">{{ $formatMoney($adjustment->unit_cost ?? 0) }}</td><td class="text-right">{{ ($adjustment->inventory_impact ?? 0) < 0 ? '-' : '' }}{{ $formatMoney(abs((float) ($adjustment->inventory_impact ?? 0))) }}</td><td class="text-right">{{ $formatMoney($adjustment->loss_amount ?? 0) }}</td><td>{{ $adjustment->books_effect ?? 'Inventory books updated.' }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('stock_risk')
                <div class="two-up">
                    <div class="panel">
                        <h2>Out Of Stock Medicines</h2>
                        @if($outOfStockProducts->isEmpty())
                            <div class="empty-state">No active products are completely out of free stock right now.</div>
                        @else
                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead><tr><th>Medicine</th><th class="text-right">Batches</th><th class="text-right">Available</th><th class="text-right">Reserved</th><th class="text-right">Free Stock</th></tr></thead>
                                    <tbody>@foreach($outOfStockProducts as $row)<tr><td>{{ $row['product_name'] }}</td><td class="text-right">{{ $formatCount($row['batch_count']) }}</td><td class="text-right">{{ number_format((float) $row['available_stock'], 2) }}</td><td class="text-right">{{ number_format((float) $row['reserved_stock'], 2) }}</td><td class="text-right">{{ number_format((float) $row['free_stock'], 2) }}</td></tr>@endforeach</tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                    <div class="panel">
                        <h2>Likely Money To Lose</h2>
                        @if($criticalMedicines->isEmpty())
                            <div class="empty-state">No active expiry-risk batches are currently holding free stock.</div>
                        @else
                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead><tr><th>Medicine</th><th>Batch</th><th>Risk Window</th><th class="text-right">Free Stock</th><th class="text-right">Unit Cost</th><th class="text-right">Likely Loss</th></tr></thead>
                                    <tbody>@foreach($criticalMedicines as $row)<tr><td>{{ $row['product_name'] }}</td><td>{{ $row['batch_number'] }}</td><td>{{ $row['risk_label'] }}</td><td class="text-right">{{ number_format((float) $row['free_stock'], 2) }}</td><td class="text-right">{{ $formatMoney($row['purchase_price']) }}</td><td class="text-right">{{ $formatMoney($row['loss_value']) }}</td></tr>@endforeach</tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
                @break

            @case('expired_stock')
                <div class="panel">
                    <div class="mini-stat-list" style="margin-bottom:16px;">
                        <div class="mini-stat"><div class="name">Expired Batches</div><div class="amount">{{ $formatCount($expiredStockTotals['batch_count']) }}</div></div>
                        <div class="mini-stat"><div class="name">Stock Expired</div><div class="amount">{{ number_format((float) $expiredStockTotals['stock_expired'], 2) }}</div></div>
                        <div class="mini-stat"><div class="name">Total Loss</div><div class="amount">UGX {{ $formatMoney($expiredStockTotals['loss_value']) }}</div></div>
                    </div>
                    @if($expiredStockRows->isEmpty())
                        <div class="empty-state">No batches with stock expired in the selected expiry-date range.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Medicine</th><th>Strength</th><th>Batch</th><th>Expiry Date</th><th class="text-right">Qty Received</th><th class="text-right">Remaining Expired</th><th class="text-right">Written Off</th><th class="text-right">Stock Expired</th><th class="text-right">Purchase Price</th><th class="text-right">Value Lost</th></tr></thead>
                                <tbody>
                                    @foreach($expiredStockRows as $row)
                                        <tr><td>{{ $row['product_name'] }}</td><td>{{ $row['strength'] ?: 'N/A' }}</td><td>{{ $row['batch_number'] }}</td><td>{{ optional($row['expiry_date'])->format('d M Y') }}</td><td class="text-right">{{ number_format((float) $row['quantity_received'], 2) }}</td><td class="text-right">{{ number_format((float) $row['remaining_expired'], 2) }}</td><td class="text-right">{{ number_format((float) $row['quantity_written_off'], 2) }}</td><td class="text-right">{{ number_format((float) $row['stock_expired'], 2) }}</td><td class="text-right">{{ $formatMoney($row['purchase_price']) }}</td><td class="text-right">{{ $formatMoney($row['loss_value']) }}</td></tr>
                                    @endforeach
                                </tbody>
                                <tfoot><tr><th colspan="5">Total</th><th class="text-right">{{ number_format((float) $expiredStockTotals['remaining_expired'], 2) }}</th><th class="text-right">{{ number_format((float) $expiredStockTotals['quantity_written_off'], 2) }}</th><th class="text-right">{{ number_format((float) $expiredStockTotals['stock_expired'], 2) }}</th><th></th><th class="text-right">{{ $formatMoney($expiredStockTotals['loss_value']) }}</th></tr></tfoot>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('damaged')
                <div class="panel">
                    <h2>Damaged Goods Report</h2>
                    @if($damagedGoods->isEmpty())
                        <div class="empty-state">No damaged-goods adjustments were recorded in this period.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Date</th><th>Product</th><th>Batch</th><th class="text-right">Qty</th><th class="text-right">Unit Cost</th><th class="text-right">Loss Value</th><th>Adjusted By</th></tr></thead>
                                <tbody>
                                    @foreach($damagedGoods as $adjustment)
                                        @php
                                            $unitCost = (float) ($adjustment->batch?->purchase_price ?? 0);
                                            $lossValue = (float) $adjustment->quantity * $unitCost;
                                        @endphp
                                        <tr><td>{{ optional($adjustment->adjustment_date)->format('d M Y H:i') }}</td><td>{{ $adjustment->product?->name ?? 'Unknown Product' }}</td><td>{{ $adjustment->batch?->batch_number ?? 'N/A' }}</td><td class="text-right">{{ number_format((float) $adjustment->quantity, 2) }}</td><td class="text-right">{{ $formatMoney($unitCost) }}</td><td class="text-right">{{ $formatMoney($lossValue) }}</td><td>{{ $adjustment->adjustedByUser?->name ?? 'System' }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('top_products')
                <div class="panel">
                    <h2>Top Selling Products</h2>
                    @if($topSellingProducts->isEmpty())
                        <div class="empty-state">No approved sale lines were recorded in this period.</div>
                    @else
                        <div class="table-wrap"><table class="data-table"><thead><tr><th>Product</th><th class="text-right">Qty Sold</th><th class="text-right">Revenue</th><th class="text-right">Gross Margin</th></tr></thead><tbody>@foreach($topSellingProducts as $row)<tr><td>{{ $row->name }}</td><td class="text-right">{{ number_format((float) $row->total_quantity, 2) }}</td><td class="text-right">{{ $formatMoney($row->total_revenue) }}</td><td class="text-right">{{ $formatMoney((float) $row->total_revenue - (float) $row->total_cost) }}</td></tr>@endforeach</tbody></table></div>
                    @endif
                </div>
                @break

            @case('stock_movement')
                <div class="panel">
                    <h2>Stock Movement Report</h2>
                    <p class="panel-subtitle">{{ $stockMovementAnalysisDays }}-day approved-sales analysis. Stock cover estimates how long current free stock may last at the observed selling rate.</p>

                    <div class="mini-stat-list" style="margin: 18px 0;">
                        @foreach($stockMovementSummary as $key => $summary)
                            <div class="mini-stat">
                                <span class="name">{{ $summary['label'] }}</span>
                                <div class="amount">{{ number_format((int) $summary['count']) }}</div>
                                <div class="text-muted">Stock value {{ $formatMoney($summary['stock_value']) }}</div>
                            </div>
                        @endforeach
                    </div>

                    @if($stockMovementRows->isEmpty())
                        <div class="empty-state">No medicines matched the selected movement filters.</div>
                    @else
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Medicine</th>
                                        <th>Movement</th>
                                        <th class="text-right">Free Stock</th>
                                        <th class="text-right">Qty Sold</th>
                                        <th class="text-right">Invoices</th>
                                        <th class="text-right">Average / Day</th>
                                        <th class="text-right">Stock Cover</th>
                                        <th>Last Sale</th>
                                        <th>Nearest Expiry</th>
                                        <th class="text-right">Stock Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($stockMovementRows as $row)
                                        <tr>
                                            <td><strong>{{ $row['product_name'] }}</strong></td>
                                            <td><span class="movement-badge movement-{{ $row['movement_class'] }}">{{ $row['movement_label'] }}</span></td>
                                            <td class="text-right">{{ number_format((float) $row['free_stock'], 2) }}</td>
                                            <td class="text-right">{{ number_format((float) $row['quantity_sold'], 2) }}</td>
                                            <td class="text-right">{{ number_format((int) $row['invoice_count']) }}</td>
                                            <td class="text-right">{{ number_format((float) $row['average_daily_sales'], 2) }}</td>
                                            <td class="text-right">{{ $row['days_of_stock'] === null ? 'N/A' : number_format((float) $row['days_of_stock'], 1) . ' days' }}</td>
                                            <td>{{ $row['last_sale_date']?->format('d M Y') ?? 'Never' }}</td>
                                            <td>{{ $row['nearest_expiry']?->format('d M Y') ?? 'N/A' }}</td>
                                            <td class="text-right">{{ $formatMoney($row['stock_value']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @break

            @case('stock_reconciliation')
                @include('reports.partials.stock-reconciliation')
                @break

            @case('stock_aging')
                    <div class="panel">
                        <h2>Stock Aging</h2>
                        <div class="mini-stat-list" style="margin-bottom: 16px;">
                            <div class="mini-stat">
                                <span class="label">Stock Value</span>
                                <strong>{{ $formatMoney($stockAgingSummary['total_amount'] ?? 0) }}</strong>
                            </div>
                            <div class="mini-stat">
                                <span class="label">Quantity</span>
                                <strong>{{ number_format((float)($stockAgingSummary['total_quantity'] ?? 0), 2) }}</strong>
                            </div>
                            @foreach(($stockAgingSummary['buckets'] ?? []) as $bucket)
                                <div class="mini-stat">
                                    <span class="label">{{ $bucket['label'] }}</span>
                                    <strong>{{ $formatMoney($bucket['amount'] ?? 0) }}</strong>
                                </div>
                            @endforeach
                        </div>
                        @if(($stockAgingRows ?? collect())->isEmpty())
                            <p class="empty-state">No stock aging records found.</p>
                        @else
                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Medicine</th>
                                            <th>Batch</th>
                                            <th>Expiry</th>
                                            <th>Received</th>
                                            <th>Age</th>
                                            <th>Bucket</th>
                                            <th class="text-right">Qty</th>
                                            <th class="text-right">Unit Cost</th>
                                            <th class="text-right">Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($stockAgingRows as $row)
                                            <tr>
                                                <td>{{ $row['product'] }}</td>
                                                <td>{{ $row['batch_number'] }}</td>
                                                <td>{{ $row['expiry_date'] }}</td>
                                                <td>{{ $row['received_date'] }}</td>
                                                <td>{{ $row['days'] }} days</td>
                                                <td>{{ $row['bucket_label'] }}</td>
                                                <td class="text-right">{{ number_format((float)$row['quantity'], 2) }}</td>
                                                <td class="text-right">{{ $formatMoney($row['unit_cost']) }}</td>
                                                <td class="text-right">{{ $formatMoney($row['stock_value']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                    @break

                @case('receivables_aging')
                    <div class="panel">
                        <h2>Receivables Aging</h2>
                        <div class="mini-stat-list" style="margin-bottom: 16px;">
                            <div class="mini-stat">
                                <span class="label">Total Receivable</span>
                                <strong>{{ $formatMoney($receivablesAgingSummary['total_amount'] ?? 0) }}</strong>
                            </div>
                            @foreach(($receivablesAgingSummary['buckets'] ?? []) as $bucket)
                                <div class="mini-stat">
                                    <span class="label">{{ $bucket['label'] }}</span>
                                    <strong>{{ $formatMoney($bucket['amount'] ?? 0) }}</strong>
                                </div>
                            @endforeach
                        </div>
                        @if(($receivablesAgingRows ?? collect())->isEmpty())
                            <p class="empty-state">No receivables found.</p>
                        @else
                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Invoice</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Age</th>
                                            <th>Bucket</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-right">Paid</th>
                                            <th class="text-right">Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($receivablesAgingRows as $row)
                                            <tr>
                                                <td>{{ $row['invoice_number'] }}</td>
                                                <td>{{ $row['customer'] }}</td>
                                                <td>{{ $row['date'] }}</td>
                                                <td>{{ $row['days'] }} days</td>
                                                <td>{{ $row['bucket_label'] }}</td>
                                                <td class="text-right">{{ $formatMoney($row['total_amount']) }}</td>
                                                <td class="text-right">{{ $formatMoney($row['amount_paid']) }}</td>
                                                <td class="text-right">{{ $formatMoney($row['balance_due']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                    @break

                @case('payables_aging')
                    <div class="panel">
                        <h2>Payables Aging</h2>
                        <div class="mini-stat-list" style="margin-bottom: 16px;">
                            <div class="mini-stat">
                                <span class="label">Total Payable</span>
                                <strong>{{ $formatMoney($payablesAgingSummary['total_amount'] ?? 0) }}</strong>
                            </div>
                            @foreach(($payablesAgingSummary['buckets'] ?? []) as $bucket)
                                <div class="mini-stat">
                                    <span class="label">{{ $bucket['label'] }}</span>
                                    <strong>{{ $formatMoney($bucket['amount'] ?? 0) }}</strong>
                                </div>
                            @endforeach
                        </div>
                        @if(($payablesAgingRows ?? collect())->isEmpty())
                            <p class="empty-state">No payables found.</p>
                        @else
                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Invoice</th>
                                            <th>Supplier</th>
                                            <th>Date</th>
                                            <th>Age</th>
                                            <th>Bucket</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-right">Paid</th>
                                            <th class="text-right">Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($payablesAgingRows as $row)
                                            <tr>
                                                <td>{{ $row['invoice_number'] }}</td>
                                                <td>{{ $row['supplier'] }}</td>
                                                <td>{{ $row['date'] }}</td>
                                                <td>{{ $row['days'] }} days</td>
                                                <td>{{ $row['bucket_label'] }}</td>
                                                <td class="text-right">{{ $formatMoney($row['total_amount']) }}</td>
                                                <td class="text-right">{{ $formatMoney($row['amount_paid']) }}</td>
                                                <td class="text-right">{{ $formatMoney($row['balance_due']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                    @break
@case('receivables')
                <div class="panel">
                    <h2>Current Outstanding Receivables</h2>
                    @if($receivables->isEmpty())
                        <div class="empty-state">No unpaid customer balances are outstanding right now.</div>
                    @else
                        <div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th class="text-right">Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead><tbody>@foreach($receivables as $sale)<tr><td>{{ $sale->invoice_number }}</td><td>{{ $sale->customer?->name ?? 'Walk-in Customer' }}</td><td>{{ optional($sale->sale_date)->format('d M Y') }}</td><td class="text-right">{{ $formatMoney($sale->total_amount) }}</td><td class="text-right">{{ $formatMoney($sale->amount_paid) }}</td><td class="text-right">{{ $formatMoney($sale->balance_due) }}</td></tr>@endforeach</tbody></table></div>
                    @endif
                </div>
                @break

            @case('payables')
                <div class="panel">
                    <h2>Current Outstanding Payables</h2>
                    @if($payables->isEmpty())
                        <div class="empty-state">No unpaid supplier balances are outstanding right now.</div>
                    @else
                        <div class="table-wrap"><table class="data-table"><thead><tr><th>Invoice</th><th>Supplier</th><th>Date</th><th>Entered By</th><th class="text-right">Total</th><th class="text-right">Paid</th><th class="text-right">Balance</th></tr></thead><tbody>@foreach($payables as $purchase)<tr><td>{{ $purchase->invoice_number }}</td><td>{{ $purchase->supplier?->name ?? 'Unknown Supplier' }}</td><td>{{ optional($purchase->purchase_date)->format('d M Y') }}</td><td>{{ $purchase->createdByUser?->name ?? 'System' }}</td><td class="text-right">{{ $formatMoney($purchase->total_amount) }}</td><td class="text-right">{{ $formatMoney($purchase->amount_paid) }}</td><td class="text-right">{{ $formatMoney($purchase->balance_due) }}</td></tr>@endforeach</tbody></table></div>
                    @endif
                </div>
                @break

            @default
                <div class="channel-grid">
                    @foreach($salesChannelCards as $card)
                        <div class="channel-card tone-{{ $card['tone'] }}">
                            <div class="label">{{ $card['label'] }}</div>
                            <div class="value">UGX {{ $formatMoney($card['revenue']) }}</div>
                            <div class="subline">COGS: UGX {{ $formatMoney($card['cogs']) }} | Profit: UGX {{ $formatMoney($card['gross_profit']) }}</div>
                            <div class="footer">Discount: UGX {{ $formatMoney($card['discounts']) }} | Invoices: {{ $formatCount($card['invoice_count']) }}</div>
                        </div>
                    @endforeach
                    <div class="channel-card tone-{{ $overallNetProfitCard['tone'] }}">
                        <div class="label">{{ $overallNetProfitCard['label'] }}</div>
                        <div class="value">UGX {{ $formatMoney($overallNetProfitCard['value']) }}</div>
                        <div class="subline">Margin: {{ number_format((float) $overallNetProfitCard['margin'], 1) }}% | Expenses: UGX {{ $formatMoney($overallNetProfitCard['expenses']) }}</div>
                        <div class="footer">Stock loss in range: UGX {{ $formatMoney($overallNetProfitCard['stock_loss']) }}</div>
                    </div>
                </div>
                <div class="cards-grid" style="margin-top:20px;">
                    @foreach($headlineCards as $card)
                        <div class="summary-card tone-{{ $card['tone'] }}">
                            <div class="label">{{ $card['label'] }}</div>
                            <div class="value">{{ $card['kind'] === 'money' ? $formatMoney($card['value']) : $formatCount($card['value']) }}</div>
                            @if(!empty($card['meta']))<div class="meta">{{ $card['meta']['label'] }}: {{ $card['meta']['kind'] === 'money' ? $formatMoney($card['meta']['value']) : $formatCount($card['meta']['value']) }}</div>@endif
                        </div>
                    @endforeach
                </div>
                <div class="insight-grid" style="margin-top:20px;">
                    @foreach($inventoryRiskCards as $card)
                        <div class="summary-card tone-{{ $card['tone'] }}">
                            <div class="label">{{ $card['label'] }}</div>
                            <div class="value">{{ $card['kind'] === 'money' ? $formatMoney($card['value']) : $formatCount($card['value']) }}</div>
                            <div class="meta">{{ $card['subtitle'] }}</div>
                        </div>
                    @endforeach
                </div>
        @endswitch
        @endif
    </div>
    @if($activeReport === 'profit_detail')
        <script>
            (() => {
                const root = document.querySelector('[data-customer-search]');
                if (!root) return;

                const customers = @json($profitCustomerOptions->map(fn ($customer) => [
                    'id' => (int) $customer->id,
                    'name' => $customer->name,
                ])->values());
                const input = root.querySelector('[data-customer-input]');
                const customerId = root.querySelector('[data-customer-id]');
                const results = root.querySelector('[data-customer-results]');
                const form = root.closest('form');
                let activeIndex = -1;
                let matches = [];

                const closeResults = () => {
                    results.classList.remove('is-open');
                    input.setAttribute('aria-expanded', 'false');
                    activeIndex = -1;
                };

                const selectCustomer = (customer) => {
                    input.value = customer.name;
                    customerId.value = customer.id;
                    closeResults();
                };

                const renderResults = () => {
                    const term = input.value.trim().toLocaleLowerCase();
                    customerId.value = '0';
                    results.replaceChildren();

                    if (!term) {
                        closeResults();
                        return;
                    }

                    matches = customers
                        .filter((customer) => customer.name.toLocaleLowerCase().includes(term))
                        .slice(0, 8);

                    if (!matches.length) {
                        const empty = document.createElement('div');
                        empty.className = 'customer-search-empty';
                        empty.textContent = 'No matching customer';
                        results.appendChild(empty);
                    } else {
                        matches.forEach((customer, index) => {
                            const option = document.createElement('button');
                            option.type = 'button';
                            option.className = 'customer-search-option';
                            option.setAttribute('role', 'option');
                            option.dataset.index = index;
                            option.textContent = customer.name;
                            option.addEventListener('mousedown', (event) => {
                                event.preventDefault();
                                selectCustomer(customer);
                            });
                            results.appendChild(option);
                        });
                    }

                    results.classList.add('is-open');
                    input.setAttribute('aria-expanded', 'true');
                    activeIndex = -1;
                };

                const setActiveOption = (index) => {
                    const options = [...results.querySelectorAll('.customer-search-option')];
                    if (!options.length) return;
                    activeIndex = (index + options.length) % options.length;
                    options.forEach((option, optionIndex) => {
                        option.classList.toggle('is-active', optionIndex === activeIndex);
                    });
                    options[activeIndex].scrollIntoView({ block: 'nearest' });
                };

                input.addEventListener('input', renderResults);
                input.addEventListener('keydown', (event) => {
                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        setActiveOption(activeIndex + 1);
                    } else if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        setActiveOption(activeIndex - 1);
                    } else if (event.key === 'Enter' && activeIndex >= 0) {
                        event.preventDefault();
                        selectCustomer(matches[activeIndex]);
                    } else if (event.key === 'Escape') {
                        closeResults();
                    }
                });
                input.addEventListener('search', renderResults);
                form.addEventListener('submit', () => {
                    if (customerId.value !== '0' || !input.value.trim()) return;
                    const exactMatch = customers.find(
                        (customer) => customer.name.toLocaleLowerCase() === input.value.trim().toLocaleLowerCase()
                    );
                    if (exactMatch) customerId.value = exactMatch.id;
                });
                document.addEventListener('click', (event) => {
                    if (!root.contains(event.target)) closeResults();
                });
            })();
        </script>
    @endif
    @if($activeReport === 'staff')
        <script>
            document.querySelectorAll('[data-staff-detail-toggle]').forEach((button) => {
                button.addEventListener('click', () => {
                    const detailRow = document.getElementById(button.dataset.staffDetailToggle);
                    if (!detailRow) return;

                    const willOpen = detailRow.hidden;
                    detailRow.hidden = !willOpen;
                    button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    const label = button.querySelector('small');
                    if (label) label.textContent = willOpen ? 'Hide details' : 'View details';
                });
            });
        </script>
    @endif
</body>
</html>
