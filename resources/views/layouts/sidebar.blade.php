@php
    $authUser = auth()->user();
    $isSuperAdmin = $authUser?->isSuperAdmin() ?? false;
    $tenantWorkspaceActive = !$isSuperAdmin || ($authUser?->hasSelectedActingContext() ?? false);
    $displayClientName = $clientName ?? ($tenantWorkspaceActive
        ? (optional($authUser?->client)->name ?? 'N/A')
        : 'Owner Workspace');
    $displayBranchName = $branchName ?? ($tenantWorkspaceActive
        ? (optional($authUser?->branch)->name ?? 'N/A')
        : 'Choose client context');
    $isElohimWorkspace = $tenantWorkspaceActive && strcasecmp(trim((string) $displayClientName), 'ELOHIM DRUGSHOP') === 0;
    $showVipAnniversary = $tenantWorkspaceActive
        && strcasecmp(trim((string) $displayClientName), 'VIP PHARMACY') === 0
        && now(config('app.timezone', 'Africa/Nairobi'))->format('Y-m') === '2026-10';
    $currentYear = now(config('app.timezone', 'Africa/Nairobi'))->year;
    $appVersion = config('app.version', 'v1.0.0');
    $sessionRoleNames = $authUser
        ? $authUser->roles->pluck('name')->filter()->values()
        : collect();
    $sessionRoleLabel = $isSuperAdmin
        ? 'Platform Owner'
        : ($sessionRoleNames->first() ?? 'Team Member');
    $sessionShortName = $authUser
        ? (strtok(trim((string) $authUser->name), ' ') ?: (string) $authUser->name)
        : '';
    $sessionInitials = $authUser
        ? collect(preg_split('/\s+/', trim((string) $authUser->name)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr((string) $part, 0, 1)))
            ->implode('')
        : '';

    $canViewDashboard = $tenantWorkspaceActive && ($authUser?->hasPermission('dashboard.view') ?? false);

    $canViewSales = $tenantWorkspaceActive && ($authUser?->hasAnyPermission([
        'sales.view',
        'sales.view_pending',
        'sales.view_approved',
        'sales.view_cancelled',
        'sales.create',
        'sales.edit',
        'sales.edit_approved',
        'sales.approve',
        'sales.cancel',
        'sales.restore',
    ]) ?? false);
    $canCreateSales = $tenantWorkspaceActive && ($authUser?->hasPermission('sales.create') ?? false);
    $canUseProforma = $tenantWorkspaceActive && ($authUser?->hasPermission('sales.proforma') ?? false);
    $canViewPendingSales = $tenantWorkspaceActive && ($authUser?->hasPermission('sales.view_pending') ?? false);
    $canViewApprovedSales = $tenantWorkspaceActive && ($authUser?->hasPermission('sales.view_approved') ?? false);
    $canViewCancelledSales = $tenantWorkspaceActive && ($authUser?->hasPermission('sales.view_cancelled') ?? false);
    $canViewAllSales = $tenantWorkspaceActive && ($authUser?->hasPermission('sales.view') ?? false);
    $canViewCashDrawer = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['cash_drawer.view', 'cash_drawer.manage']) ?? false);

    $canViewProducts = $tenantWorkspaceActive && ($authUser?->hasAnyPermission([
        'products.view',
        'products.create',
        'products.edit',
        'products.delete',
        'categories.view',
        'categories.manage',
        'units.view',
        'units.manage',
    ]) ?? false);
    $canViewProductList = $tenantWorkspaceActive && ($authUser?->hasPermission('products.view') ?? false);
    $canCreateProducts = $tenantWorkspaceActive && ($authUser?->hasPermission('products.create') ?? false);
    $canViewCategories = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['categories.view', 'categories.manage']) ?? false);
    $canViewUnits = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['units.view', 'units.manage']) ?? false);

    $canViewPurchases = $tenantWorkspaceActive && ($authUser?->hasAnyPermission([
        'purchases.view',
        'purchases.create',
        'purchases.edit',
        'purchases.receive',
        'purchases.add_items',
        'purchases.correct_items',
    ]) ?? false);
    $canViewPurchaseList = $tenantWorkspaceActive && ($authUser?->hasPermission('purchases.view') ?? false);
    $canCreatePurchases = $tenantWorkspaceActive && ($authUser?->hasPermission('purchases.create') ?? false);
    $canViewLpos = $canViewPurchaseList || $canCreatePurchases;

    $canViewCustomers = $tenantWorkspaceActive && ($authUser?->hasAnyPermission([
        'customers.view',
        'customers.create',
        'customers.receivables',
        'customers.collections.view',
        'customers.collections.collect',
        'customers.collections.reverse',
    ]) ?? false);
    $canCustomerList = $tenantWorkspaceActive && ($authUser?->hasPermission('customers.view') ?? false);
    $canCustomerCreate = $tenantWorkspaceActive && ($authUser?->hasPermission('customers.create') ?? false);
    $canCustomerReceivables = $tenantWorkspaceActive && ($authUser?->hasPermission('customers.receivables') ?? false);
    $canCustomerCollections = $tenantWorkspaceActive && ($authUser?->hasPermission('customers.collections.view') ?? false);
    $canViewInsurance = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['insurance.view', 'insurance.manage']) ?? false);
    $canInsuranceClaims = $tenantWorkspaceActive && ($authUser?->hasPermission('insurance.view') ?? false);
    $canInsuranceManage = $tenantWorkspaceActive && ($authUser?->hasPermission('insurance.manage') ?? false);

    $canViewSuppliers = $tenantWorkspaceActive && ($authUser?->hasAnyPermission([
        'suppliers.view',
        'suppliers.create',
        'suppliers.edit',
        'suppliers.payables',
        'suppliers.payments.view',
        'suppliers.payments.pay',
    ]) ?? false);
    $canSupplierList = $tenantWorkspaceActive && ($authUser?->hasPermission('suppliers.view') ?? false);
    $canSupplierCreate = $tenantWorkspaceActive && ($authUser?->hasPermission('suppliers.create') ?? false);
    $canSupplierPayables = $tenantWorkspaceActive && ($authUser?->hasPermission('suppliers.payables') ?? false);
    $canSupplierPayments = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['suppliers.payments.view', 'suppliers.payments.pay']) ?? false);

    $canViewStock = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['stock.view', 'stock.adjust']) ?? false);
    $canViewAccounting = $tenantWorkspaceActive && ($authUser?->hasAnyPermission([
        'accounting.view',
        'accounting.chart',
        'accounting.general_ledger',
        'accounting.trial_balance',
        'accounting.journals',
        'accounting.vouchers',
        'accounting.profit_loss',
        'accounting.balance_sheet',
        'accounting.expenses.view',
        'accounting.expenses.manage',
        'accounting.fixed_assets.view',
        'accounting.fixed_assets.manage',
    ]) ?? false);
    $canAccountingHome = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.view') ?? false);
    $canAccountingChart = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.chart') ?? false);
    $canAccountingLedger = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.general_ledger') ?? false);
    $canAccountingTrialBalance = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.trial_balance') ?? false);
    $canAccountingJournals = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.journals') ?? false);
    $canAccountingVouchers = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.vouchers') ?? false);
    $canAccountingProfitLoss = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.profit_loss') ?? false);
    $canAccountingBalanceSheet = $tenantWorkspaceActive && ($authUser?->hasPermission('accounting.balance_sheet') ?? false);
    $canAccountingExpenses = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['accounting.expenses.view', 'accounting.expenses.manage']) ?? false);
    $canAccountingFixedAssets = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['accounting.fixed_assets.view', 'accounting.fixed_assets.manage']) ?? false);

    $canViewReports = $tenantWorkspaceActive && ($authUser?->hasPermission('reports.view') ?? false);
    $canViewSettings = $tenantWorkspaceActive && ($authUser?->hasAnyPermission(['settings.view', 'settings.manage']) ?? false);
    $canManageUsers = $tenantWorkspaceActive && ($authUser?->hasPermission('users.manage') ?? false);
    $canManageRoles = $tenantWorkspaceActive && ($authUser?->hasPermission('roles.manage') ?? false);
    $canManageDataImport = $tenantWorkspaceActive && ($authUser?->hasPermission('data_import.manage') ?? false);
    $canViewAudit = (
        $isSuperAdmin
        || ($tenantWorkspaceActive && ($authUser?->hasPermission('audit.view') ?? false))
    ) && \Illuminate\Support\Facades\Route::has('admin.audit.index');
    $canViewPlatform = $isSuperAdmin && \Illuminate\Support\Facades\Route::has('admin.platform.index');
    $canManagePlatformClients = $isSuperAdmin && \Illuminate\Support\Facades\Route::has('admin.platform.clients.index');
    $canViewAdmin = $canManageUsers || $canManageRoles || $canManageDataImport || $canViewSettings || $canViewAudit || $canViewPlatform || $canManagePlatformClients;
    $expiryWarning = session('expiry_warning');
    $cashDrawerWarning = session('cash_drawer_warning');
    $expiryAlertFeatureEnabled = $tenantWorkspaceActive
        && $authUser
        && \Illuminate\Support\Facades\Route::has('alerts.expiry-reminder')
        && \App\Support\InventoryExpiryAlerts::shouldWarnUser($authUser);
    $expiryAlertConfig = [
        'enabled' => $expiryAlertFeatureEnabled,
        'endpoint' => $expiryAlertFeatureEnabled ? route('alerts.expiry-reminder') : null,
        'hours' => \App\Support\InventoryExpiryAlerts::reminderHours(),
        'initialWarning' => $expiryAlertFeatureEnabled && is_array($expiryWarning) && (int) ($expiryWarning['count'] ?? 0) > 0
            ? $expiryWarning
            : null,
    ];
    $cashDrawerAlertFeatureEnabled = $tenantWorkspaceActive
        && $authUser
        && \Illuminate\Support\Facades\Route::has('alerts.cash-drawer')
        && \App\Support\CashDrawerAlerts::shouldWarnUser($authUser);
    $cashDrawerAlertConfig = [
        'enabled' => $cashDrawerAlertFeatureEnabled,
        'endpoint' => $cashDrawerAlertFeatureEnabled ? route('alerts.cash-drawer') : null,
        'pollSeconds' => \App\Support\CashDrawerAlerts::pollSeconds(),
        'initialWarning' => $cashDrawerAlertFeatureEnabled && is_array($cashDrawerWarning) && (int) ($cashDrawerWarning['count'] ?? 0) > 0
            ? $cashDrawerWarning
            : null,
    ];

    $proformaOpen = $canUseProforma && request()->routeIs('sales.proforma*', 'sales.editProforma', 'sales.updateProforma');
    $salesOpen = $canViewSales && request()->routeIs('sales.*') && !$proformaOpen;
    $cashDrawerOpen = $canViewCashDrawer && request()->routeIs('cash-drawer.*');
    $productsOpen = $canViewProducts && (request()->routeIs('products.*') || request()->routeIs('categories.*') || request()->routeIs('units.*'));
    $purchasesOpen = $canViewPurchases && request()->routeIs('purchases.*');
    $customersOpen = $canViewCustomers && request()->routeIs('customers.*');
    $insuranceOpen = $canViewInsurance && request()->routeIs('insurance.*');
    $suppliersOpen = $canViewSuppliers && request()->routeIs('suppliers.*');
    $stockOpen = $canViewStock && request()->routeIs('stock.*');
    $accountingOpen = $canViewAccounting && request()->routeIs('accounting.*');
    $adminOpen = $canViewAdmin && request()->routeIs('admin.*');

    $stockEnabled = $canViewStock && \Illuminate\Support\Facades\Route::has('stock.index');
    $cashDrawerEnabled = $canViewCashDrawer && \Illuminate\Support\Facades\Route::has('cash-drawer.index');
    $reportsEnabled = $canViewReports && \Illuminate\Support\Facades\Route::has('reports.index');
    $supportEnabled = $tenantWorkspaceActive && \Illuminate\Support\Facades\Route::has('support.index');
    $settingsEnabled = $canViewSettings && \Illuminate\Support\Facades\Route::has('settings.index');
@endphp

<script>
(() => {
    const themeStorageKey = 'kimrx.theme';
    let storedTheme = null;

    try {
        storedTheme = window.localStorage.getItem(themeStorageKey);
    } catch (error) {
    }

    const prefersDark = window.matchMedia
        && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const theme = ['dark', 'light'].includes(storedTheme)
        ? storedTheme
        : (prefersDark ? 'dark' : 'light');

    document.documentElement.dataset.theme = theme;
    document.documentElement.style.colorScheme = theme;
})();
</script>

<style>
#sidebar,
#mobileSidebarToggle,
#mobileSidebarBackdrop,
.app-shell-footer,
#sidebarExpandButton,
#sidebarFlyout,
#liveExpiryAlert,
#liveCashDrawerAlert,
#kimrxSystemDialog {
    visibility: hidden;
}
</style>

@include('layouts.login-welcome')

@php($vipSidebar = $tenantWorkspaceActive && (int) $authUser?->client_id === 4 && strcasecmp(trim((string) $displayClientName), 'VIP PHARMACY') === 0)
<aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="brand">
            <div class="brand-copy">
                @if ($vipSidebar)
                    @include('layouts.vip-2027')
                @else
                <h2>{{ $displayClientName }}</h2>
                <p>{{ $displayBranchName }}</p>
                @endif
            </div>
            </div>

            <button
            type="button"
            class="sidebar-toggle sidebar-toggle-inline"
            id="sidebarCollapseButton"
            onclick="toggleSidebar(true)"
            aria-label="Collapse sidebar"
            title="Collapse sidebar"
        >
            <span aria-hidden="true">&lsaquo;</span>
        </button>
    </div>

    @if ($isElohimWorkspace)
        <div class="sidebar-brand-footer sidebar-brand-elohim" aria-label="Elohim Drugshop">
            <img src="{{ asset('images/elohim-mark.png') }}" alt="" width="44" height="44">
            <span class="sidebar-brand-footer-copy">
                <strong>Elohim Drugshop</strong>
                <small>Faith in Every Prescription</small>
            </span>
        </div>
    @elseif ($authUser && !$vipSidebar)
        @include('layouts.sidebar-identity')
    @endif

    @if ($showVipAnniversary)
        <div class="vip-anniversary-banner" role="status">
            <span aria-hidden="true">🎉</span>
            <span>Happy 2nd Anniversary Month, VIP Pharmacy!</span>
        </div>
    @endif

    @if ($isSuperAdmin)
        <div class="owner-badge">{{ $tenantWorkspaceActive ? 'Platform Owner' : 'Owner Workspace' }}</div>
        <div class="menu-hint">
            {{ $tenantWorkspaceActive ? ('Context: ' . $displayBranchName) : 'Choose a client and branch from Owner Workspace to open tenant modules.' }}
        </div>
    @endif

    @if (is_array($expiryWarning) && (int) ($expiryWarning['count'] ?? 0) > 0)
        <div class="sidebar-alert sidebar-alert-warning">
            <div class="sidebar-alert-title">Expiry Warning</div>
            <div class="sidebar-alert-body">
                {{ number_format((int) $expiryWarning['count']) }} batch{{ (int) $expiryWarning['count'] === 1 ? '' : 'es' }} need attention. Dispense the nearest-expiry stock first.
            </div>

            @if (!empty($expiryWarning['items']))
                <div class="sidebar-alert-list">
                    @foreach ($expiryWarning['items'] as $item)
                        <div class="sidebar-alert-item">
                            <strong>{{ $item['product_name'] }}</strong>
                            <span>
                                {{ $item['batch_number'] }}
                                @if (!empty($item['strength']))
                                    | {{ $item['strength'] }}
                                @endif
                                | {{ $item['risk_label'] }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    @if (is_array($cashDrawerWarning) && (int) ($cashDrawerWarning['count'] ?? 0) > 0)
        <div class="sidebar-alert sidebar-alert-cash">
            <div class="sidebar-alert-title">Cash Drawer Alert</div>
            <div class="sidebar-alert-body">
                Drawer balance is {{ ($cashDrawerWarning['currency_symbol'] ?? 'UGX') . ' ' . number_format((float) ($cashDrawerWarning['current_balance'] ?? 0), 2) }}.
                Threshold: {{ ($cashDrawerWarning['currency_symbol'] ?? 'UGX') . ' ' . number_format((float) ($cashDrawerWarning['alert_threshold'] ?? 0), 2) }}.
                Record a draw with a reason.
            </div>
            <div class="sidebar-alert-list">
                <div class="sidebar-alert-item">
                    <strong>Cash Sales</strong>
                    <span>{{ ($cashDrawerWarning['currency_symbol'] ?? 'UGX') . ' ' . number_format((float) ($cashDrawerWarning['cash_sales_total'] ?? 0), 2) }}</span>
                </div>
                <div class="sidebar-alert-item">
                    <strong>Cash Collections</strong>
                    <span>{{ ($cashDrawerWarning['currency_symbol'] ?? 'UGX') . ' ' . number_format((float) ($cashDrawerWarning['cash_collections_total'] ?? 0), 2) }}</span>
                </div>
            </div>
        </div>
    @endif

    <nav class="menu" aria-label="Main navigation">
        @if ($canViewDashboard)
            <a href="{{ route('dashboard') }}" class="menu-link {{ request()->routeIs('dashboard') ? 'active-link' : '' }}" data-tooltip="Dashboard" aria-label="Dashboard">
                <span class="menu-short" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M3 10.5 12 3l9 7.5"></path>
                        <path d="M5 9.5V20h14V9.5"></path>
                        <path d="M10 20v-6h4v6"></path>
                    </svg>
                </span>
                <span class="menu-label">Dashboard</span>
            </a>
        @endif

        @if ($canViewSales)
            <details class="menu-group" {{ $salesOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $salesOpen ? 'active-link' : '' }}" data-tooltip="Sales" aria-label="Sales">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M7 4h10v16l-2-1.5L13 20l-2-1.5L9 20l-2-1.5L5 20V6a2 2 0 0 1 2-2Z"></path>
                            <path d="M9 8h6"></path>
                            <path d="M9 12h6"></path>
                            <path d="M9 16h4"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Sales</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canCreateSales)
                        <a href="{{ route('sales.create') }}" class="{{ request()->routeIs('sales.create') ? 'active-sublink' : '' }}">New Sale</a>
                    @endif
                    @if ($canViewPendingSales)
                        <a href="{{ route('sales.pending') }}" class="{{ request()->routeIs('sales.pending') ? 'active-sublink' : '' }}">Pending</a>
                    @endif
                    @if ($canViewApprovedSales)
                        <a href="{{ route('sales.approved') }}" class="{{ request()->routeIs('sales.approved') ? 'active-sublink' : '' }}">Approved</a>
                    @endif
                    @if ($canViewCancelledSales)
                        <a href="{{ route('sales.cancelled') }}" class="{{ request()->routeIs('sales.cancelled') ? 'active-sublink' : '' }}">Cancelled</a>
                    @endif
                    @if ($canViewAllSales)
                        <a href="{{ route('sales.index') }}" class="{{ request()->routeIs('sales.index') ? 'active-sublink' : '' }}">All Sales</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($canUseProforma)
            <details class="menu-group" {{ $proformaOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $proformaOpen ? 'active-link' : '' }}" data-tooltip="Proforma" aria-label="Proforma">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M5 3h10l4 4v14H5z"></path>
                            <path d="M15 3v4h4"></path>
                            <path d="M8 12h8M8 16h6"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Proforma</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    <a href="{{ route('sales.proforma.create') }}" class="{{ request()->routeIs('sales.proforma.create') ? 'active-sublink' : '' }}">Create Proforma</a>
                    <a href="{{ route('sales.proforma') }}" class="{{ request()->routeIs('sales.proforma') || request()->routeIs('sales.editProforma') ? 'active-sublink' : '' }}">Proforma Invoices</a>
                </div>
            </details>
        @endif

        @if ($cashDrawerEnabled)
            <a href="{{ route('cash-drawer.index') }}" class="menu-link {{ $cashDrawerOpen ? 'active-link' : '' }}" data-tooltip="Cash Drawer" aria-label="Cash Drawer">
                <span class="menu-short" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M4 7h16v10H4z"></path>
                        <path d="M4 10h16"></path>
                        <path d="M8 14h3"></path>
                    </svg>
                </span>
                <span class="menu-label">Cash Drawer</span>
            </a>
        @endif

        @if ($canViewProducts)
            <details class="menu-group" {{ $productsOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $productsOpen ? 'active-link' : '' }}" data-tooltip="Products" aria-label="Products">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M12 3 4 7l8 4 8-4-8-4Z"></path>
                            <path d="M4 7v10l8 4 8-4V7"></path>
                            <path d="M12 11v10"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Products</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canViewProductList)
                        <a href="{{ route('products.index') }}" class="{{ request()->routeIs('products.index') ? 'active-sublink' : '' }}">Products List</a>
                    @endif
                    @if ($canCreateProducts)
                        <a href="{{ route('products.create') }}" class="{{ request()->routeIs('products.create') ? 'active-sublink' : '' }}">Add Product</a>
                    @endif
                    @if ($canViewCategories)
                        <a href="{{ route('categories.index') }}" class="{{ request()->routeIs('categories.*') ? 'active-sublink' : '' }}">Categories</a>
                    @endif
                    @if ($canViewUnits)
                        <a href="{{ route('units.index') }}" class="{{ request()->routeIs('units.*') ? 'active-sublink' : '' }}">Units</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($canViewPurchases)
            <details class="menu-group" {{ $purchasesOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $purchasesOpen ? 'active-link' : '' }}" data-tooltip="Purchases" aria-label="Purchases">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <circle cx="9" cy="19" r="1.5"></circle>
                            <circle cx="17" cy="19" r="1.5"></circle>
                            <path d="M3 5h2l2 9h10l2-6H8"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Purchases</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canViewPurchaseList)
                        <a href="{{ route('purchases.index') }}" class="{{ request()->routeIs('purchases.index') ? 'active-sublink' : '' }}">All Purchases</a>
                    @endif
                    @if ($canCreatePurchases)
                        <a href="{{ route('purchases.create') }}" class="{{ request()->routeIs('purchases.create') ? 'active-sublink' : '' }}">New Purchase</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($canViewLpos)
            <a href="{{ route('lpos.index') }}" class="menu-link {{ request()->routeIs('lpos.*') ? 'active-link' : '' }}" data-tooltip="LPOs" aria-label="Local Purchase Orders">
                <span class="menu-short" aria-hidden="true"><img src="{{ asset('vendor/lucide-stock-requests/notebook-pen.svg') }}" width="20" height="20" alt="" style="filter:invert(1)"></span>
                <span class="menu-label">LPOs</span>
            </a>
        @endif

        @if ($stockEnabled)
            <a href="{{ route('stock.index') }}" class="menu-link {{ $stockOpen ? 'active-link' : '' }}" data-tooltip="Stock" aria-label="Stock">
                <span class="menu-short" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M12 4 4 8l8 4 8-4-8-4Z"></path>
                        <path d="M4 12l8 4 8-4"></path>
                        <path d="M4 16l8 4 8-4"></path>
                    </svg>
                </span>
                <span class="menu-label">Stock</span>
            </a>
        @endif

        @if (\App\Support\StockRequestBook::canView($authUser))
            <a href="{{ route('stock-requests.index') }}" class="menu-link {{ request()->routeIs('stock-requests.*') ? 'active-link' : '' }}" data-tooltip="Stock Requests" aria-label="Stock Requests">
                <span class="menu-short" aria-hidden="true"><img src="{{ asset('vendor/lucide-stock-requests/notebook-pen.svg') }}" width="20" height="20" alt="" style="filter:invert(1)"></span>
                <span class="menu-label">Stock Requests</span>
            </a>
        @endif

        @if ($canViewSuppliers)
            <details class="menu-group" {{ $suppliersOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $suppliersOpen ? 'active-link' : '' }}" data-tooltip="Suppliers" aria-label="Suppliers">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M3 8h10v7H3z"></path>
                            <path d="M13 10h4l3 3v2h-7z"></path>
                            <circle cx="7" cy="18" r="1.5"></circle>
                            <circle cx="18" cy="18" r="1.5"></circle>
                        </svg>
                    </span>
                    <span class="menu-label">Suppliers</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canSupplierList)
                        <a href="{{ route('suppliers.index') }}" class="{{ request()->routeIs('suppliers.index') || request()->routeIs('suppliers.show') || request()->routeIs('suppliers.edit') || request()->routeIs('suppliers.statement') ? 'active-sublink' : '' }}">Suppliers</a>
                    @endif
                    @if ($canSupplierCreate)
                        <a href="{{ route('suppliers.create') }}" class="{{ request()->routeIs('suppliers.create') ? 'active-sublink' : '' }}">Add Supplier</a>
                    @endif
                    @if ($canSupplierPayables)
                        <a href="{{ route('suppliers.payables') }}" class="{{ request()->routeIs('suppliers.payables') || request()->routeIs('suppliers.payments.create') ? 'active-sublink' : '' }}">Payables</a>
                    @endif
                    @if ($canSupplierPayments)
                        <a href="{{ route('suppliers.payments.index') }}" class="{{ request()->routeIs('suppliers.payments.index') ? 'active-sublink' : '' }}">Payments</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($canViewCustomers)
            <details class="menu-group" {{ $customersOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $customersOpen ? 'active-link' : '' }}" data-tooltip="Customers" aria-label="Customers">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <circle cx="9" cy="8" r="3"></circle>
                            <circle cx="17" cy="9" r="2.5"></circle>
                            <path d="M4 18c.7-2.6 2.8-4 5-4s4.3 1.4 5 4"></path>
                            <path d="M14.5 18c.3-1.6 1.4-2.7 3.5-3"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Customers</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canCustomerList)
                        <a href="{{ route('customers.index') }}" class="{{ request()->routeIs('customers.index') || request()->routeIs('customers.show') || request()->routeIs('customers.edit') ? 'active-sublink' : '' }}">Customers</a>
                    @endif
                    @if ($canCustomerCreate)
                        <a href="{{ route('customers.create') }}" class="{{ request()->routeIs('customers.create') ? 'active-sublink' : '' }}">Add Customer</a>
                    @endif
                    @if ($canCustomerReceivables)
                        <a href="{{ route('customers.receivables') }}" class="{{ request()->routeIs('customers.receivables') || request()->routeIs('customers.collections.create') ? 'active-sublink' : '' }}">Receivables</a>
                    @endif
                    @if ($canCustomerCollections)
                        <a href="{{ route('customers.collections.index') }}" class="{{ request()->routeIs('customers.collections.index') ? 'active-sublink' : '' }}">Collections</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($canViewInsurance)
            <details class="menu-group" {{ $insuranceOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $insuranceOpen ? 'active-link' : '' }}" data-tooltip="Insurance" aria-label="Insurance">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M12 3l7 3v5c0 5-3.2 8.7-7 10-3.8-1.3-7-5-7-10V6l7-3Z"></path>
                            <path d="M8.5 12.5 11 15l4.5-5"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Insurance</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canInsuranceClaims && \Illuminate\Support\Facades\Route::has('insurance.claims.index'))
                        <a href="{{ route('insurance.claims.index') }}" class="{{ request()->routeIs('insurance.claims.*') ? 'active-sublink' : '' }}">Claims Desk</a>
                    @endif
                    @if (($canInsuranceManage || $canInsuranceClaims) && \Illuminate\Support\Facades\Route::has('insurance.batches.index'))
                        <a href="{{ route('insurance.batches.index') }}" class="{{ request()->routeIs('insurance.batches.*') ? 'active-sublink' : '' }}">Claim Batches</a>
                    @endif
                    @if (($canInsuranceManage || $canInsuranceClaims) && \Illuminate\Support\Facades\Route::has('insurance.statements.index'))
                        <a href="{{ route('insurance.statements.index') }}" class="{{ request()->routeIs('insurance.statements.*') ? 'active-sublink' : '' }}">Statements</a>
                    @endif
                    @if (($canInsuranceManage || $canInsuranceClaims) && \Illuminate\Support\Facades\Route::has('insurance.insurers.index'))
                        <a href="{{ route('insurance.insurers.index') }}" class="{{ request()->routeIs('insurance.insurers.*') ? 'active-sublink' : '' }}">Insurers</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($canViewAccounting)
            <details class="menu-group" {{ $accountingOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $accountingOpen ? 'active-link' : '' }}" data-tooltip="Accounting" aria-label="Accounting">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M5 4h14"></path>
                            <path d="M7 8h10"></path>
                            <path d="M7 12h10"></path>
                            <path d="M5 20h14"></path>
                            <path d="M6 4v16"></path>
                            <path d="M18 4v16"></path>
                        </svg>
                    </span>
                    <span class="menu-label">Accounting</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canAccountingHome)
                        <a href="{{ route('accounting.index') }}" class="{{ request()->routeIs('accounting.index') ? 'active-sublink' : '' }}">Overview</a>
                    @endif
                    @if ($canAccountingChart)
                        <a href="{{ route('accounting.chart') }}" class="{{ request()->routeIs('accounting.chart') ? 'active-sublink' : '' }}">Chart Of Accounts</a>
                    @endif
                    @if ($canAccountingLedger)
                        <a href="{{ route('accounting.general-ledger') }}" class="{{ request()->routeIs('accounting.general-ledger') ? 'active-sublink' : '' }}">General Ledger</a>
                    @endif
                    @if ($canAccountingTrialBalance)
                        <a href="{{ route('accounting.trial-balance') }}" class="{{ request()->routeIs('accounting.trial-balance') ? 'active-sublink' : '' }}">Trial Balance</a>
                    @endif
                    @if ($canAccountingJournals)
                        <a href="{{ route('accounting.journals') }}" class="{{ request()->routeIs('accounting.journals') ? 'active-sublink' : '' }}">Journals</a>
                    @endif
                    @if ($canAccountingVouchers)
                        <a href="{{ route('accounting.vouchers') }}" class="{{ request()->routeIs('accounting.vouchers') ? 'active-sublink' : '' }}">Payment Vouchers</a>
                    @endif
                    @if ($canAccountingProfitLoss)
                        <a href="{{ route('accounting.profit-loss') }}" class="{{ request()->routeIs('accounting.profit-loss') ? 'active-sublink' : '' }}">Profit &amp; Loss</a>
                    @endif
                    @if ($canAccountingBalanceSheet)
                        <a href="{{ route('accounting.balance-sheet') }}" class="{{ request()->routeIs('accounting.balance-sheet') ? 'active-sublink' : '' }}">Balance Sheet</a>
                    @endif
                    @if ($canAccountingExpenses)
                        <a href="{{ route('accounting.expenses.index') }}" class="{{ request()->routeIs('accounting.expenses.*') ? 'active-sublink' : '' }}">Expenses</a>
                    @endif
                    @if ($canAccountingFixedAssets)
                        <a href="{{ route('accounting.fixed-assets.index') }}" class="{{ request()->routeIs('accounting.fixed-assets.*') ? 'active-sublink' : '' }}">Fixed Assets</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($reportsEnabled)
            <a href="{{ route('reports.index') }}" class="menu-link {{ request()->routeIs('reports.*') ? 'active-link' : '' }}" data-tooltip="Reports" aria-label="Reports">
                <span class="menu-short" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M5 19V9"></path>
                        <path d="M12 19V5"></path>
                        <path d="M19 19v-7"></path>
                        <path d="M3 19h18"></path>
                    </svg>
                </span>
                <span class="menu-label">Reports</span>
            </a>
        @endif

        @if ($supportEnabled)
            <a href="{{ route('support.index') }}" class="menu-link {{ request()->routeIs('support.*') ? 'active-link' : '' }}" data-tooltip="Support" aria-label="Support">
                <span class="menu-short" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M9.1 9a3 3 0 1 1 5.8 1c-.5 1.2-1.8 1.8-2.5 2.5-.5.5-.7 1-.7 1.5"></path>
                        <path d="M12 17.5h.01"></path>
                        <circle cx="12" cy="12" r="9"></circle>
                    </svg>
                </span>
                <span class="menu-label">Support</span>
            </a>
        @endif

        @if ($canViewAdmin)
            <details class="menu-group" {{ $adminOpen ? 'open' : '' }}>
                <summary class="dropdown-summary {{ $adminOpen ? 'active-link' : '' }}" data-tooltip="Administration" aria-label="Administration">
                    <span class="menu-short" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M12 3v6"></path>
                            <path d="M12 15v6"></path>
                            <path d="M3 12h6"></path>
                            <path d="M15 12h6"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                    </span>
                    <span class="menu-label">Administration</span>
                    <span class="arrow" aria-hidden="true">&gt;</span>
                </summary>

                <div class="dropdown-links">
                    @if ($canViewPlatform)
                        <a href="{{ route('admin.platform.index') }}" class="{{ request()->routeIs('admin.platform.index') ? 'active-sublink' : '' }}">Owner Workspace</a>
                    @endif
                    @if ($canViewPlatform && \Illuminate\Support\Facades\Route::has('admin.platform.backups.index'))
                        <a href="{{ route('admin.platform.backups.index') }}" class="{{ request()->routeIs('admin.platform.backups.*') ? 'active-sublink' : '' }}">Backups</a>
                    @endif
                    @if ($canViewPlatform && \Illuminate\Support\Facades\Route::has('admin.platform.client-exports.index'))
                        <a href="{{ route('admin.platform.client-exports.index') }}" class="{{ request()->routeIs('admin.platform.client-exports.*') ? 'active-sublink' : '' }}">Client Exports</a>
                    @endif
                    @if ($canManagePlatformClients)
                        <a href="{{ route('admin.platform.clients.index') }}" class="{{ request()->routeIs('admin.platform.clients.*', 'admin.platform.branches.*') ? 'active-sublink' : '' }}">Client Setup</a>
                    @endif
                    @if ($canManageUsers)
                        <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? 'active-sublink' : '' }}">Users</a>
                    @endif
                    @if ($canManageRoles)
                        <a href="{{ route('admin.roles.index') }}" class="{{ request()->routeIs('admin.roles.*') ? 'active-sublink' : '' }}">Roles</a>
                    @endif
                    @if ($canViewAudit)
                        <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active-sublink' : '' }}">Audit Trail</a>
                    @endif
                    @if ($canManageDataImport && \Illuminate\Support\Facades\Route::has('admin.imports.index'))
                        <a href="{{ route('admin.imports.index') }}" class="{{ request()->routeIs('admin.imports.*') ? 'active-sublink' : '' }}">Data Import</a>
                    @endif
                    @if ($settingsEnabled)
                        <a href="{{ route('settings.index') }}" class="{{ request()->routeIs('settings.*') ? 'active-sublink' : '' }}">Settings</a>
                    @endif
                </div>
            </details>
        @endif

        @if ($tenantWorkspaceActive)
            @include('layouts.christmas', ['onLogin' => false])
        @endif

        <button type="button" class="menu-link menu-button theme-toggle" id="themeToggle" data-tooltip="Dark Mode" aria-label="Switch to dark mode" aria-pressed="false">
            <span class="menu-short theme-toggle-icon" aria-hidden="true">
                <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" focusable="false">
                    <path d="M21 14.8A8.5 8.5 0 0 1 9.2 3 7 7 0 1 0 21 14.8Z"></path>
                </svg>
                <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" focusable="false">
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2"></path>
                    <path d="M12 20v2"></path>
                    <path d="m4.93 4.93 1.41 1.41"></path>
                    <path d="m17.66 17.66 1.41 1.41"></path>
                    <path d="M2 12h2"></path>
                    <path d="M20 12h2"></path>
                    <path d="m6.34 17.66-1.41 1.41"></path>
                    <path d="m19.07 4.93-1.41 1.41"></path>
                </svg>
            </span>
            <span class="menu-label" id="themeToggleLabel">Dark Mode</span>
            <span class="theme-toggle-state" aria-hidden="true"><span></span></span>
        </button>

        <a href="{{ route('account.password.edit') }}" class="menu-link {{ request()->routeIs('account.password.*') ? 'active-link' : '' }}" data-tooltip="Change Password" aria-label="Change Password">
            <span class="menu-short" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false">
                    <rect x="5" y="11" width="14" height="9" rx="2"></rect>
                    <path d="M8 11V8a4 4 0 1 1 8 0v3"></path>
                    <circle cx="12" cy="15.5" r="1"></circle>
                </svg>
            </span>
            <span class="menu-label">Change Password</span>
        </a>

        <form method="POST" action="{{ route('logout') }}" style="margin:0;" data-unsaved-warning="false">
            @csrf
            <button type="submit" class="menu-link menu-button" data-tooltip="Logout" aria-label="Logout">
                <span class="menu-short" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path d="M10 17l5-5-5-5"></path>
                        <path d="M15 12H4"></path>
                        <path d="M20 4v16"></path>
                    </svg>
                </span>
                <span class="menu-label">Logout</span>
            </button>
        </form>
    </nav>
    @if (($isElohimWorkspace || $vipSidebar) && $authUser)
        @include('layouts.sidebar-identity')
    @endif
    @if (!$vipSidebar && $tenantWorkspaceActive && str_contains(mb_strtolower((string) $displayClientName), 'vip pharmacy'))
        <div class="sidebar-brand-footer" aria-label="VIP Pharmacy">
            <img src="{{ asset('images/vip-sidebar-logo.jpg') }}" alt="" width="44" height="44">
            <span class="sidebar-brand-footer-copy">
                <strong>VIP Pharmacy</strong>
                <small>More than just Medicines</small>
            </span>
        </div>
    @endif
</aside>

<button
    type="button"
    class="mobile-sidebar-toggle"
    id="mobileSidebarToggle"
    onclick="toggleMobileSidebar()"
    aria-label="Open sidebar"
    title="Open menu"
>
    <span class="mobile-sidebar-toggle-bars" aria-hidden="true">
        <span></span>
        <span></span>
        <span></span>
    </span>
</button>

<div class="mobile-sidebar-backdrop" id="mobileSidebarBackdrop" onclick="toggleMobileSidebar(false)" hidden></div>
@include('layouts.vip-birthday-banner')

<footer class="app-shell-footer" data-mounted="0" aria-label="Application footer">
    <span>&copy; {{ $currentYear }} KIM DIGICORE LTD. All Rights Reserved.</span>
    <strong>Version {{ $appVersion }}</strong>
</footer>

<button
    type="button"
    class="sidebar-toggle sidebar-toggle-floating"
    id="sidebarExpandButton"
    onclick="toggleSidebar(false)"
    aria-label="Expand sidebar"
    title="Expand sidebar"
>
    <span aria-hidden="true">&rsaquo;</span>
</button>

<div class="sidebar-flyout" id="sidebarFlyout" hidden></div>

<div class="live-expiry-alert" id="liveExpiryAlert" hidden aria-live="polite">
    <div class="live-expiry-alert-card">
        <button type="button" class="live-expiry-alert-close" id="liveExpiryAlertClose" aria-label="Dismiss expiry warning">
            &times;
        </button>
        <div class="live-expiry-alert-kicker" id="liveExpiryAlertKicker"></div>
        <div class="live-expiry-alert-title" id="liveExpiryAlertTitle"></div>
        <div class="live-expiry-alert-body" id="liveExpiryAlertBody"></div>
        <div class="live-expiry-alert-list" id="liveExpiryAlertList"></div>
    </div>
</div>

<div class="live-cash-drawer-alert" id="liveCashDrawerAlert" hidden aria-live="polite">
    <div class="live-cash-drawer-alert-card">
        <button type="button" class="live-cash-drawer-alert-close" id="liveCashDrawerAlertClose" aria-label="Dismiss cash drawer warning">
            &times;
        </button>
        <div class="live-cash-drawer-alert-kicker" id="liveCashDrawerAlertKicker"></div>
        <div class="live-cash-drawer-alert-title" id="liveCashDrawerAlertTitle"></div>
        <div class="live-cash-drawer-alert-body" id="liveCashDrawerAlertBody"></div>
        <div class="live-cash-drawer-alert-list" id="liveCashDrawerAlertList"></div>
    </div>
</div>

<div class="kimrx-dialog" id="kimrxSystemDialog" hidden aria-hidden="true">
    <div class="kimrx-dialog-card" role="dialog" aria-modal="true" aria-labelledby="kimrxDialogTitle" aria-describedby="kimrxDialogMessage">
        <div class="kimrx-dialog-accent" aria-hidden="true"></div>
        <div class="kimrx-dialog-body">
            <div class="kimrx-dialog-icon" id="kimrxDialogIcon" aria-hidden="true">!</div>
            <div class="kimrx-dialog-copy">
                <div class="kimrx-dialog-kicker" id="kimrxDialogKicker">KIM Rx Notice</div>
                <h2 class="kimrx-dialog-title" id="kimrxDialogTitle">Confirm Action</h2>
                <p class="kimrx-dialog-message" id="kimrxDialogMessage">Please confirm before continuing.</p>
            </div>
        </div>
        <div class="kimrx-dialog-actions">
            <button type="button" class="kimrx-dialog-btn kimrx-dialog-btn-light" id="kimrxDialogCancel">Cancel</button>
            <button type="button" class="kimrx-dialog-btn kimrx-dialog-btn-primary" id="kimrxDialogConfirm">OK</button>
        </div>
    </div>
</div>
<style>
html,
body {
    max-width: 100%;
    overflow-x: hidden;
}

.sidebar {
    width: 260px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    padding: 18px 16px 24px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    color: white;
    background:
        linear-gradient(145deg, rgba(103, 255, 210, 0.22) 0%, transparent 24%),
        linear-gradient(180deg, #00a76f 0%, #008f7d 23%, #00739a 44%, #1556b3 68%, #4b1da7 100%);
    border-right: 1px solid rgba(188, 245, 235, 0.24);
    box-shadow: 0 20px 44px rgba(18, 30, 94, 0.28);
    transition: width 0.28s ease, box-shadow 0.28s ease;
    z-index: 1000;
}

.sidebar.collapsed {
    width: 80px;
}

.sidebar-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.brand {
    display: flex;
    align-items: center;
    min-width: 0;
    flex: 1;
}

.brand-copy {
    min-width: 0;
    width: 100%;
}

.brand h2 {
    margin: 0;
    font-size: 24px;
    line-height: 1.05;
    letter-spacing: -0.02em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.brand p {
    margin: 5px 0 0;
    font-size: 13px;
    opacity: 0.82;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sidebar-identity {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 58px;
    margin: -4px 0 16px;
    padding: 9px 10px;
    border: 1px solid rgba(203, 255, 244, 0.3);
    border-radius: 8px;
    background: rgba(0, 79, 100, 0.32);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
}

.sidebar-identity-avatar {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #ffffff;
    color: #155e54;
    font-size: 13px;
    font-weight: 900;
}

.sidebar-identity-copy {
    display: grid;
    min-width: 0;
    gap: 2px;
}

.sidebar-identity-short {
    display: none;
}

.sidebar-identity-copy small,
.sidebar-identity-copy span {
    color: rgba(255, 255, 255, 0.78);
    font-size: 10px;
    line-height: 1.2;
}

.sidebar-identity-copy strong {
    overflow: hidden;
    color: #ffffff;
    font-size: 13px;
    line-height: 1.25;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.menu {
    display: flex;
    flex-direction: column;
    gap: 10px;
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    padding-right: 4px;
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.28) transparent;
}

.menu::-webkit-scrollbar {
    width: 8px;
}

.menu::-webkit-scrollbar-track {
    background: transparent;
}

.menu::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.22);
    border-radius: 999px;
}

.menu::-webkit-scrollbar-thumb:hover {
    background: rgba(255, 255, 255, 0.32);
}

.owner-badge {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    margin: 0 0 16px;
    padding: 7px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.16);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: none;
}

.sidebar-alert {
    margin: 14px 0 18px;
    padding: 14px 14px 12px;
    border-radius: 16px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(255, 255, 255, 0.14);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
}

.sidebar-alert-warning {
    background: linear-gradient(180deg, rgba(255, 244, 214, 0.22), rgba(255, 255, 255, 0.12));
}

.sidebar-alert-cash {
    background: linear-gradient(180deg, rgba(220, 252, 231, 0.24), rgba(255, 255, 255, 0.12));
}

.sidebar-alert-title {
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: none;
}

.sidebar-alert-body {
    margin-top: 8px;
    font-size: 12px;
    line-height: 1.5;
    color: rgba(255, 255, 255, 0.92);
}

.sidebar-alert-list {
    display: grid;
    gap: 8px;
    margin-top: 12px;
}

.sidebar-alert-warning .sidebar-alert-list {
    max-height: 190px;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding-right: 4px;
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.42) rgba(255, 255, 255, 0.08);
}

.sidebar-alert-warning .sidebar-alert-list::-webkit-scrollbar {
    width: 6px;
}

.sidebar-alert-warning .sidebar-alert-list::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.08);
    border-radius: 999px;
}

.sidebar-alert-warning .sidebar-alert-list::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.42);
    border-radius: 999px;
}

.sidebar-alert-item {
    display: grid;
    gap: 2px;
    font-size: 11px;
    padding-top: 8px;
    border-top: 1px solid rgba(255, 255, 255, 0.12);
}

.sidebar-alert-item strong {
    font-size: 12px;
}

.sidebar-alert-item span {
    color: rgba(255, 255, 255, 0.78);
    line-height: 1.45;
}

.menu-group {
    margin: 0;
}

.menu-link,
.dropdown-summary {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 10px;
    width: 100%;
    padding: 12px 14px;
    border-radius: 8px;
    color: white;
    text-decoration: none;
    background: rgba(8, 48, 126, 0.34);
    border: 1px solid rgba(188, 231, 255, 0.24);
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
}

.menu-button {
    border: none;
    text-align: left;
    font-family: inherit;
}

.menu-link:hover,
.dropdown-summary:hover {
    background: rgba(15, 176, 170, 0.48);
    border-color: rgba(187, 255, 241, 0.48);
    transform: translateX(1px);
}

.active-link {
    background: linear-gradient(90deg, rgba(20, 202, 159, 0.9), rgba(13, 168, 184, 0.82)) !important;
    border-color: rgba(215, 255, 247, 0.62) !important;
    box-shadow: inset 3px 0 0 #e1fff8, 0 7px 18px rgba(8, 36, 105, 0.24);
}

.menu-label {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.menu-short {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 30px;
    min-width: 30px;
    height: 30px;
    border-radius: 10px;
    background: rgba(159, 240, 232, 0.2);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
}

.menu-short svg {
    width: 16px;
    height: 16px;
    stroke: currentColor;
    fill: none;
    stroke-width: 1.8;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.menu-hint {
    font-size: 11px;
    opacity: 0.7;
}

.dropdown-summary {
    list-style: none;
}

.dropdown-summary::-webkit-details-marker {
    display: none;
}

.arrow {
    margin-left: auto;
    font-size: 18px;
    line-height: 1;
    transition: transform 0.2s ease;
}

details[open] > .dropdown-summary .arrow {
    transform: rotate(90deg);
}

.dropdown-links {
    margin-top: 8px;
    padding-left: 14px;
    display: grid;
    gap: 6px;
}

.dropdown-links a {
    display: flex;
    align-items: center;
    padding: 10px 12px;
    border-radius: 10px;
    color: white;
    text-decoration: none;
    font-size: 13px;
    background: rgba(255, 255, 255, 0.07);
    border: 1px solid transparent;
    transition: background 0.2s ease, border-color 0.2s ease;
}

.dropdown-links a:hover {
    background: rgba(255, 255, 255, 0.14);
    border-color: rgba(255, 255, 255, 0.14);
}

.active-sublink {
    background: rgba(255, 255, 255, 0.2) !important;
    border-color: rgba(255, 255, 255, 0.18) !important;
    font-weight: 700;
}

.disabled-link {
    opacity: 0.55;
    cursor: not-allowed;
}

.sidebar-toggle {
    border: none;
    background: rgba(255, 255, 255, 0.14);
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 20px;
    transition: background 0.2s ease, transform 0.2s ease, opacity 0.2s ease;
    box-shadow: 0 10px 24px rgba(16, 24, 40, 0.18);
}

.sidebar-toggle:hover {
    background: rgba(255, 255, 255, 0.22);
    transform: translateY(-1px);
}

.sidebar-toggle-floating {
    position: fixed;
    top: 18px;
    left: 62px;
    width: 34px;
    height: 34px;
    border-radius: 999px;
    font-size: 18px;
    opacity: 0;
    pointer-events: none;
    z-index: 1150;
}

.sidebar.collapsed ~ .sidebar-toggle-floating {
    opacity: 1;
    pointer-events: auto;
}

.sidebar.collapsed .brand-copy,
.sidebar.collapsed .arrow,
.sidebar.collapsed .dropdown-links,
.sidebar.collapsed .menu-hint,
.sidebar.collapsed .owner-badge,
.sidebar.collapsed .sidebar-alert {
    display: none;
}

.sidebar.collapsed .sidebar-header {
    display: none;
}

.sidebar.collapsed .sidebar-identity {
    position: absolute;
    top: 10px;
    left: 8px;
    width: 64px;
    min-height: 68px;
    margin: 0;
    padding: 5px 4px;
    flex-direction: column;
    gap: 3px;
    justify-content: center;
    border-radius: 8px;
}

.sidebar.collapsed .sidebar-identity-avatar {
    width: 36px;
    height: 36px;
    flex-basis: 36px;
}

.sidebar.collapsed .sidebar-identity-copy {
    display: none;
}

.sidebar.collapsed .sidebar-identity-short {
    display: block;
    width: 100%;
    overflow: hidden;
    color: #ffffff;
    font-size: 10px;
    font-weight: 800;
    text-align: center;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.sidebar.collapsed .brand {
    flex: none;
    justify-content: center;
}

.sidebar.collapsed .sidebar-toggle-inline,
.sidebar.collapsed .menu-label {
    display: none;
}

.sidebar.collapsed .menu-short {
    display: inline-flex;
}

.theme-toggle {
    gap: 10px;
    justify-content: flex-start;
}

.theme-toggle .menu-short {
    display: inline-flex;
    flex: 0 0 auto;
}

.theme-toggle .menu-label {
    flex: 1;
}

.theme-icon {
    display: block;
}

.theme-icon-sun {
    display: none;
}

.theme-toggle-state {
    position: relative;
    width: 38px;
    height: 22px;
    flex: 0 0 auto;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.24);
}

.theme-toggle-state span {
    position: absolute;
    top: 3px;
    left: 3px;
    width: 14px;
    height: 14px;
    border-radius: 999px;
    background: #ffffff;
    box-shadow: 0 4px 10px rgba(15, 23, 42, 0.2);
    transition: transform 0.2s ease, background 0.2s ease;
}

.sidebar.collapsed .theme-toggle-state {
    display: none;
}

.sidebar.collapsed .theme-toggle {
    justify-content: center;
}

.sidebar.collapsed .menu {
    padding-top: 78px;
}

.sidebar.collapsed .menu-link,
.sidebar.collapsed .dropdown-summary {
    justify-content: center;
    padding-left: 0;
    padding-right: 0;
    position: relative;
    overflow: visible;
}

.sidebar-flyout {
    position: fixed;
    min-width: 220px;
    max-width: 280px;
    padding: 10px;
    border-radius: 16px;
    background: rgba(15, 23, 42, 0.96);
    color: #fff;
    border: 1px solid rgba(255, 255, 255, 0.12);
    box-shadow: 0 20px 44px rgba(15, 23, 42, 0.26);
    z-index: 1300;
}

.sidebar-flyout[hidden] {
    display: none;
}

.sidebar-flyout::before {
    content: '';
    position: absolute;
    left: -6px;
    top: 22px;
    width: 12px;
    height: 12px;
    background: rgba(15, 23, 42, 0.96);
    border-left: 1px solid rgba(255, 255, 255, 0.12);
    border-bottom: 1px solid rgba(255, 255, 255, 0.12);
    transform: rotate(45deg);
}

.sidebar-flyout-label,
.sidebar-flyout-title {
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 0.01em;
}

.sidebar-flyout-label {
    padding: 4px 6px;
}

.sidebar-flyout-title {
    padding: 4px 6px 10px;
    margin-bottom: 8px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.sidebar-flyout-links {
    display: grid;
    gap: 6px;
}

.sidebar-flyout-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 12px;
    border-radius: 10px;
    color: #fff;
    text-decoration: none;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid transparent;
    font-size: 13px;
    font-weight: 700;
    transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
}

.sidebar-flyout-link:hover {
    background: rgba(255, 255, 255, 0.16);
    border-color: rgba(255, 255, 255, 0.16);
    transform: translateX(1px);
}

.sidebar-flyout-link.active {
    background: rgba(255, 255, 255, 0.22);
    border-color: rgba(255, 255, 255, 0.18);
}

.app-shell-footer {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 18px;
    width: 100%;
    margin-top: 24px;
    padding: 12px 16px;
    border-radius: 14px;
    background: linear-gradient(135deg, rgba(15, 138, 148, 0.96), rgba(12, 109, 117, 0.96));
    border: 1px solid rgba(15, 138, 148, 0.34);
    box-shadow: 0 14px 30px rgba(12, 109, 117, 0.18);
    color: rgba(255, 255, 255, 0.94);
    font-size: 12px;
    backdrop-filter: blur(8px);
    box-sizing: border-box;
    text-align: center;
    min-height: 52px;
}

.app-shell-footer span {
    flex: 1;
    text-align: center;
}

.app-shell-footer strong {
    position: absolute;
    right: 16px;
    color: #ffffff;
    white-space: nowrap;
}

.app-shell-footer[data-mounted="0"] {
    display: none;
}


.kimrx-dialog {
    position: fixed;
    inset: 0;
    z-index: 3000;
    display: grid;
    place-items: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(5px);
}

.kimrx-dialog[hidden] {
    display: none !important;
}

.kimrx-dialog-card {
    position: relative;
    width: min(540px, 100%);
    overflow: hidden;
    border-radius: 18px;
    background: #ffffff;
    border: 1px solid rgba(0, 174, 239, 0.24);
    box-shadow: 0 28px 70px rgba(15, 23, 42, 0.34);
}

.kimrx-dialog-accent {
    height: 7px;
    background: linear-gradient(90deg, #ed1c24 0%, #00aeef 48%, #231f20 100%);
}

.kimrx-dialog-body {
    display: grid;
    grid-template-columns: 52px minmax(0, 1fr);
    gap: 16px;
    padding: 22px 24px 14px;
}

.kimrx-dialog-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border-radius: 16px;
    color: #ffffff;
    background: linear-gradient(135deg, #ed1c24 0%, #231f20 100%);
    box-shadow: 0 12px 26px rgba(237, 28, 36, 0.22);
    font-size: 25px;
    font-weight: 900;
}

.kimrx-dialog-kicker {
    color: #00aeef;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 0;
    text-transform: none;
}

.kimrx-dialog-title {
    margin: 5px 0 0;
    color: #111827;
    font-size: 22px;
    line-height: 1.18;
    font-weight: 900;
    letter-spacing: 0;
}

.kimrx-dialog-message {
    margin: 9px 0 0;
    color: #334155;
    font-size: 14px;
    line-height: 1.55;
    font-weight: 600;
}

.kimrx-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 24px 22px;
}

.kimrx-dialog-btn {
    min-width: 108px;
    border: none;
    border-radius: 999px;
    padding: 12px 18px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 900;
    letter-spacing: 0;
}

.kimrx-dialog-btn-light {
    color: #111827;
    background: #eef7fb;
    border: 1px solid rgba(0, 174, 239, 0.24);
}

.kimrx-dialog-btn-primary {
    color: #ffffff;
    background: linear-gradient(135deg, #ed1c24 0%, #0097cf 100%);
    box-shadow: 0 12px 24px rgba(0, 174, 239, 0.25);
}

.kimrx-dialog-btn:focus-visible {
    outline: 3px solid rgba(0, 174, 239, 0.35);
    outline-offset: 3px;
}

@media (max-width: 560px) {
    .kimrx-dialog-card {
        border-radius: 16px;
    }

    .kimrx-dialog-body {
        grid-template-columns: 1fr;
        gap: 12px;
        padding: 20px 18px 10px;
    }

    .kimrx-dialog-actions {
        flex-direction: column-reverse;
        padding: 12px 18px 18px;
    }

    .kimrx-dialog-btn {
        width: 100%;
    }
}
.live-expiry-alert {
    position: fixed;
    top: 22px;
    right: 22px;
    width: min(380px, calc(100vw - 36px));
    z-index: 1450;
}

.live-expiry-alert[hidden] {
    display: none;
}

.live-expiry-alert-card {
    position: relative;
    padding: 18px 18px 16px;
    border-radius: 20px;
    color: #0f172a;
    background: linear-gradient(180deg, rgba(255, 251, 235, 0.98), rgba(255, 244, 214, 0.98));
    border: 1px solid rgba(217, 119, 6, 0.22);
    box-shadow: 0 22px 48px rgba(15, 23, 42, 0.18);
}

.live-expiry-alert-kicker {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0;
    text-transform: none;
    color: #b45309;
}

.live-expiry-alert-title {
    margin-top: 8px;
    font-size: 18px;
    font-weight: 800;
    line-height: 1.2;
}

.live-expiry-alert-body {
    margin-top: 8px;
    font-size: 13px;
    line-height: 1.55;
    color: #475569;
}

.live-expiry-alert-list {
    display: grid;
    gap: 8px;
    margin-top: 14px;
    max-height: 262px;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding-right: 4px;
    scrollbar-width: thin;
    scrollbar-color: rgba(180, 83, 9, 0.48) rgba(217, 119, 6, 0.1);
}

.live-expiry-alert-list::-webkit-scrollbar {
    width: 6px;
}

.live-expiry-alert-list::-webkit-scrollbar-track {
    background: rgba(217, 119, 6, 0.1);
    border-radius: 999px;
}

.live-expiry-alert-list::-webkit-scrollbar-thumb {
    background: rgba(180, 83, 9, 0.48);
    border-radius: 999px;
}

.live-expiry-alert-item {
    padding: 10px 12px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(217, 119, 6, 0.12);
}

.live-expiry-alert-item strong {
    display: block;
    font-size: 13px;
}

.live-expiry-alert-item span {
    display: block;
    margin-top: 4px;
    font-size: 12px;
    line-height: 1.5;
    color: #64748b;
}

.live-expiry-alert-close {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 34px;
    height: 34px;
    border: none;
    border-radius: 999px;
    color: #475569;
    background: rgba(255, 255, 255, 0.7);
    cursor: pointer;
    font-size: 24px;
    line-height: 1;
}

.live-expiry-alert-close:hover {
    background: rgba(255, 255, 255, 0.92);
}

.live-cash-drawer-alert {
    position: fixed;
    right: 22px;
    bottom: 22px;
    width: min(380px, calc(100vw - 36px));
    z-index: 1450;
}

.live-cash-drawer-alert[hidden] {
    display: none;
}

.live-cash-drawer-alert-card {
    position: relative;
    padding: 18px 18px 16px;
    border-radius: 20px;
    color: #0f172a;
    background: linear-gradient(180deg, rgba(236, 253, 243, 0.98), rgba(220, 252, 231, 0.98));
    border: 1px solid rgba(6, 118, 71, 0.22);
    box-shadow: 0 22px 48px rgba(15, 23, 42, 0.18);
}

.live-cash-drawer-alert-kicker {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0;
    text-transform: none;
    color: #067647;
}

.live-cash-drawer-alert-title {
    margin-top: 8px;
    font-size: 18px;
    font-weight: 800;
    line-height: 1.2;
}

.live-cash-drawer-alert-body {
    margin-top: 8px;
    font-size: 13px;
    line-height: 1.55;
    color: #475569;
}

.live-cash-drawer-alert-list {
    display: grid;
    gap: 8px;
    margin-top: 14px;
}

.live-cash-drawer-alert-item {
    padding: 10px 12px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(6, 118, 71, 0.12);
}

.live-cash-drawer-alert-item strong {
    display: block;
    font-size: 13px;
}

.live-cash-drawer-alert-item span {
    display: block;
    margin-top: 4px;
    font-size: 12px;
    line-height: 1.5;
    color: #64748b;
}

.live-cash-drawer-alert-close {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 34px;
    height: 34px;
    border: none;
    border-radius: 999px;
    color: #475569;
    background: rgba(255, 255, 255, 0.7);
    cursor: pointer;
    font-size: 24px;
    line-height: 1;
}

.live-cash-drawer-alert-close:hover {
    background: rgba(255, 255, 255, 0.92);
}

#mainContent {
    position: relative;
    margin-left: 260px;
    width: calc(100vw - 260px);
    max-width: calc(100vw - 260px);
    min-height: 100vh;
    min-height: 100dvh;
    display: flex;
    flex-direction: column;
    padding: 20px clamp(16px, 2vw, 28px) 24px !important;
    overflow-x: hidden;
    border-left: 1px solid rgba(15, 23, 42, 0.06);
    transition: margin-left 0.28s ease, width 0.28s ease, max-width 0.28s ease;
}

#mainContent > .app-shell-footer {
    margin-top: auto;
    flex-shrink: 0;
}
#mainContent > * {
    max-width: 100%;
}

#mainContent .topbar,
#mainContent .panel {
    max-width: 100%;
}

#mainContent .items-table-wrap,
#mainContent .table-wrap,
#mainContent .search-results-wrap {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
}

#mainContent {
    scrollbar-gutter: stable both-edges;
}

#mainContent.expanded {
    margin-left: 80px;
    width: calc(100vw - 80px);
    max-width: calc(100vw - 80px);
}

html[data-theme="dark"] {
    color-scheme: dark;
    --page-bg: #0f172a;
    --panel-bg: #111827;
    --panel-soft: #182234;
    --line: #2f3b4f;
    --border-soft: #2f3b4f;
    --text-main: #e5edf6;
    --text-soft: #a7b4c7;
    --slate: #cbd5e1;
    --slate-soft: #182234;
    --blue-soft: rgba(37, 99, 235, 0.18);
    --teal-soft: rgba(20, 184, 166, 0.16);
    --violet-soft: rgba(124, 58, 237, 0.18);
    --amber-soft: rgba(217, 119, 6, 0.18);
    --rose-soft: rgba(220, 38, 38, 0.18);
    --emerald-soft: rgba(21, 128, 61, 0.18);
    --sidebar-start: #06121f;
    --sidebar-end: #12231d;
    --shadow-soft: 0 18px 42px rgba(0, 0, 0, 0.32);
}

html[data-theme="dark"] body {
    background:
        radial-gradient(circle at top right, rgba(20, 184, 166, 0.11), transparent 28%),
        linear-gradient(180deg, #07111f 0%, #0f172a 100%) !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] .sidebar {
    color: #dce9e4;
    background: #172420 !important;
    border-right: 1px solid #31423b;
    box-shadow: 4px 0 22px rgba(0, 0, 0, 0.22);
}

html[data-theme="dark"] .sidebar .brand h2 { color: #6ddd9a !important; }
html[data-theme="dark"] .sidebar .brand p { color: #a8bbb0 !important; }
html[data-theme="dark"] .sidebar .sidebar-identity {
    background: #21332b;
    border-color: #385244;
    box-shadow: none;
}
html[data-theme="dark"] .sidebar .sidebar-identity-avatar {
    color: #fff;
    background: #178458;
}
html[data-theme="dark"] .sidebar .sidebar-identity-copy strong,
html[data-theme="dark"] .sidebar .sidebar-identity-short { color: #edf6f1; }
html[data-theme="dark"] .sidebar .sidebar-identity-copy small,
html[data-theme="dark"] .sidebar .sidebar-identity-copy span { color: #acc1b5; }

html[data-theme="dark"] .sidebar .menu-label,
html[data-theme="dark"] .sidebar .arrow {
    color: #dce9e4 !important;
}

html[data-theme="dark"] .menu-link,
html[data-theme="dark"] .dropdown-summary,
html[data-theme="dark"] .sidebar-toggle {
    background: #22332c;
    border-color: #3a5044;
    color: #dce9e4;
}

html[data-theme="dark"] .menu-link:hover,
html[data-theme="dark"] .dropdown-summary:hover,
html[data-theme="dark"] .sidebar-toggle:hover {
    background: #2a4837;
    border-color: #548669;
}

html[data-theme="dark"] .active-link {
    color: #aaf0c4 !important;
    background: #284b38 !important;
    border-color: #46795b !important;
    box-shadow: inset 3px 0 0 #49bd7c;
}
html[data-theme="dark"] .sidebar .active-link .menu-label,
html[data-theme="dark"] .sidebar .active-link .arrow { color: #aaf0c4 !important; }

html[data-theme="dark"] .menu-short {
    background: #31473b;
    color: #b8dac6;
}

html[data-theme="dark"] .dropdown-links a {
    background: #1c2c25;
    border-color: #2c4035;
    color: #c2d3c8;
}

html[data-theme="dark"] .dropdown-links a:hover,
html[data-theme="dark"] .active-sublink {
    background: #315440 !important;
    border-color: #507e61 !important;
    color: #c2f1d0 !important;
}

html[data-theme="dark"] .owner-badge,
html[data-theme="dark"] .sidebar-alert,
html[data-theme="dark"] .theme-toggle {
    background: #22332c !important;
    border-color: #3a5044 !important;
}

html[data-theme="dark"] .sidebar-alert-warning {
    background: #382f22 !important;
    border-color: #6b5531 !important;
}

html[data-theme="dark"] .sidebar-alert-cash {
    background: #223b2d !important;
    border-color: #42684b !important;
}

html[data-theme="dark"] .sidebar-alert-body,
html[data-theme="dark"] .sidebar-alert-item span,
html[data-theme="dark"] .menu-hint {
    color: rgba(226, 232, 240, 0.78) !important;
}

html[data-theme="dark"] .sidebar-flyout {
    background: #1b2a22;
    border-color: #40594a;
    box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
}

html[data-theme="dark"] .sidebar-flyout::before {
    background: #1b2a22;
    border-left-color: #40594a;
    border-bottom-color: #40594a;
}

html[data-theme="dark"] .sidebar-flyout-title {
    border-bottom-color: rgba(148, 163, 184, 0.16);
}

html[data-theme="dark"] .sidebar-flyout-link {
    background: #263a2e;
    border-color: #3a5044;
}

html[data-theme="dark"] .sidebar-flyout-link:hover,
html[data-theme="dark"] .sidebar-flyout-link.active {
    background: #315440;
    border-color: #507e61;
}

html[data-theme="dark"] .mobile-sidebar-toggle {
    background: #0f172a;
    border: 1px solid rgba(45, 212, 191, 0.22);
    box-shadow: 0 16px 34px rgba(0, 0, 0, 0.38);
}

html[data-theme="dark"] .mobile-sidebar-backdrop {
    background: rgba(2, 6, 23, 0.7);
}

html[data-theme="dark"] .content,
html[data-theme="dark"] main.content,
html[data-theme="dark"] #mainContent {
    color: var(--text-main) !important;
    border-left-color: rgba(148, 163, 184, 0.16) !important;
}

html[data-theme="dark"] .topbar,
html[data-theme="dark"] .dashboard-topbar,
html[data-theme="dark"] .panel,
html[data-theme="dark"] .report-panel,
html[data-theme="dark"] .summary-card,
html[data-theme="dark"] .finance-card,
html[data-theme="dark"] .credit-panel,
html[data-theme="dark"] .insurance-panel,
html[data-theme="dark"] .insurance-summary-box,
html[data-theme="dark"] .search-wrap,
html[data-theme="dark"] .filters,
html[data-theme="dark"] .role-card,
html[data-theme="dark"] .info-box,
html[data-theme="dark"] .tabbar a,
html[data-theme="dark"] .meta-pill,
html[data-theme="dark"] .range-chip,
html[data-theme="dark"] [style*="background: white"],
html[data-theme="dark"] [style*="background:white"],
html[data-theme="dark"] [style*="background: #fff"],
html[data-theme="dark"] [style*="background:#fff"] {
    background: #111827 !important;
    border-color: #2f3b4f !important;
    box-shadow: 0 18px 42px rgba(0, 0, 0, 0.3) !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] .filters,
html[data-theme="dark"] .search-wrap,
html[data-theme="dark"] .credit-panel,
html[data-theme="dark"] .insurance-panel,
html[data-theme="dark"] .summary-card,
html[data-theme="dark"] .finance-card,
html[data-theme="dark"] .info-box,
html[data-theme="dark"] .role-card {
    background: #182234 !important;
}

html[data-theme="dark"] h1,
html[data-theme="dark"] h2,
html[data-theme="dark"] h3,
html[data-theme="dark"] h4,
html[data-theme="dark"] h5,
html[data-theme="dark"] h6,
html[data-theme="dark"] label,
html[data-theme="dark"] .field label,
html[data-theme="dark"] .form-group label,
html[data-theme="dark"] .panel-header h2,
html[data-theme="dark"] .topbar-title h1,
html[data-theme="dark"] .summary-card .value {
    color: var(--text-main) !important;
}

html[data-theme="dark"] p,
html[data-theme="dark"] small,
html[data-theme="dark"] .hint,
html[data-theme="dark"] .muted,
html[data-theme="dark"] .empty-row,
html[data-theme="dark"] .panel-subtitle,
html[data-theme="dark"] .topbar p,
html[data-theme="dark"] .topbar-title p,
html[data-theme="dark"] .panel-header p,
html[data-theme="dark"] .summary-card .label,
html[data-theme="dark"] .summary-card .meta,
html[data-theme="dark"] .insurance-panel-head p,
html[data-theme="dark"] .insurance-summary-label,
html[data-theme="dark"] [style*="color:#666"],
html[data-theme="dark"] [style*="color: #666"],
html[data-theme="dark"] [style*="color:#64748b"],
html[data-theme="dark"] [style*="color: #64748b"],
html[data-theme="dark"] [style*="color:#667085"],
html[data-theme="dark"] [style*="color: #667085"],
html[data-theme="dark"] [style*="color:#475467"],
html[data-theme="dark"] [style*="color: #475467"] {
    color: var(--text-soft) !important;
}

html[data-theme="dark"] input:not([type="checkbox"]):not([type="radio"]),
html[data-theme="dark"] select,
html[data-theme="dark"] textarea,
html[data-theme="dark"] .mini-input,
html[data-theme="dark"] .mini-select {
    background: #0b1220 !important;
    border-color: #334155 !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] input::placeholder,
html[data-theme="dark"] textarea::placeholder {
    color: #7f8ca3 !important;
}

html[data-theme="dark"] option {
    background: #0b1220;
    color: var(--text-main);
}

html[data-theme="dark"] .items-table-wrap,
html[data-theme="dark"] .table-wrap,
html[data-theme="dark"] .search-results-wrap,
html[data-theme="dark"] table {
    background: #111827 !important;
    border-color: #2f3b4f !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] table th {
    background: #182234 !important;
    border-color: #2f3b4f !important;
    color: #cbd5e1 !important;
}

html[data-theme="dark"] table td {
    border-color: #2f3b4f !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] tbody tr:hover td {
    background: rgba(45, 212, 191, 0.07) !important;
}

html[data-theme="dark"] .alert-success {
    background: rgba(21, 128, 61, 0.18) !important;
    color: #86efac !important;
}

html[data-theme="dark"] .alert-danger {
    background: rgba(185, 28, 28, 0.18) !important;
    color: #fecaca !important;
}

html[data-theme="dark"] .input-error {
    border-color: #fca5a5 !important;
}

html[data-theme="dark"] .alert-warning {
    background: rgba(217, 119, 6, 0.2) !important;
    color: #fde68a !important;
}

html[data-theme="dark"] .alert-info {
    background: rgba(37, 99, 235, 0.18) !important;
    color: #bfdbfe !important;
}

html[data-theme="dark"] .btn-light,
html[data-theme="dark"] .preset-btn,
html[data-theme="dark"] .tabbar a {
    background: #182234 !important;
    border-color: #334155 !important;
    color: #dbeafe !important;
}

html[data-theme="dark"] .tabbar a.active {
    background: #0f766e !important;
    border-color: #2dd4bf !important;
    color: #ffffff !important;
}

html[data-theme="dark"] .badge-retail,
html[data-theme="dark"] .badge-paid,
html[data-theme="dark"] .badge-approved,
html[data-theme="dark"] .badge-payment,
html[data-theme="dark"] .status-active {
    background: rgba(21, 128, 61, 0.18) !important;
    color: #86efac !important;
}

html[data-theme="dark"] .badge-wholesale,
html[data-theme="dark"] .badge-proforma,
html[data-theme="dark"] .badge-info,
html[data-theme="dark"] .pill {
    background: rgba(37, 99, 235, 0.18) !important;
    color: #bfdbfe !important;
}

html[data-theme="dark"] .badge-partial,
html[data-theme="dark"] .badge-pending {
    background: rgba(217, 119, 6, 0.2) !important;
    color: #fde68a !important;
}

html[data-theme="dark"] .badge-cancelled,
html[data-theme="dark"] .badge-reversal,
html[data-theme="dark"] .status-inactive,
html[data-theme="dark"] .error {
    background: rgba(185, 28, 28, 0.18) !important;
    color: #fecaca !important;
}

html[data-theme="dark"] .row-below-cost td {
    background: rgba(217, 119, 6, 0.12) !important;
}

html[data-theme="dark"] .kimrx-dialog-card {
    background: #111827 !important;
    border-color: #334155 !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] .kimrx-dialog-title {
    color: var(--text-main) !important;
}

html[data-theme="dark"] .kimrx-dialog-message {
    color: var(--text-soft) !important;
}

html[data-theme="dark"] .kimrx-dialog-btn-light {
    background: #182234 !important;
    color: var(--text-main) !important;
}

html[data-theme="dark"] .app-shell-footer {
    color: var(--text-soft) !important;
}

html[data-theme="dark"] .theme-icon-moon {
    display: none;
}

html[data-theme="dark"] .theme-icon-sun {
    display: block;
}

html[data-theme="dark"] .theme-toggle-state {
    background: rgba(34, 197, 94, 0.22);
}

html[data-theme="dark"] .theme-toggle-state span {
    transform: translateX(16px);
    background: #fef3c7;
}

@media (max-width: 900px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
        box-shadow: none;
        overflow: visible;
    }

    .sidebar.collapsed {
        width: 100%;
    }

    .menu {
        overflow: visible;
        padding-right: 0;
    }

    .sidebar-toggle-inline,
    .sidebar-toggle-floating {
        display: none !important;
    }

    .sidebar .brand-copy,
    .sidebar .menu-label,
    .sidebar .arrow,
    .sidebar .dropdown-links,
    .sidebar .menu-hint {
        display: initial;
    }

    .app-shell-footer {
        flex-direction: column;
        align-items: flex-start;
        text-align: left;
        min-height: 0;
    }

    .app-shell-footer span {
        text-align: left;
    }

    .app-shell-footer strong {
        position: static;
    }

    .sidebar.mobile-open .sidebar-header {
        margin-bottom: 14px;
    }

    .sidebar.mobile-open .brand h2 {
        font-size: 20px;
    }

    .sidebar.mobile-open .brand p {
        font-size: 11px;
    }

    .sidebar.mobile-open .menu {
        gap: 7px;
    }

    .sidebar.mobile-open .menu-link,
    .sidebar.mobile-open .dropdown-summary {
        min-height: 40px;
        padding: 10px 11px !important;
        border-radius: 12px;
        font-size: 13px;
    }

    .sidebar.mobile-open .dropdown-links {
        gap: 5px;
        margin-top: 6px;
        padding-left: 10px;
    }

    .sidebar.mobile-open .dropdown-links a {
        padding: 9px 10px;
        border-radius: 9px;
        font-size: 12px;
    }
    #mainContent,
    #mainContent.expanded {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        border-left: none;
        padding: 16px !important;
    }

    .sidebar-flyout {
        display: none;
    }

    
.kimrx-dialog {
    position: fixed;
    inset: 0;
    z-index: 3000;
    display: grid;
    place-items: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(5px);
}

.kimrx-dialog[hidden] {
    display: none !important;
}

.kimrx-dialog-card {
    position: relative;
    width: min(540px, 100%);
    overflow: hidden;
    border-radius: 18px;
    background: #ffffff;
    border: 1px solid rgba(0, 174, 239, 0.24);
    box-shadow: 0 28px 70px rgba(15, 23, 42, 0.34);
}

.kimrx-dialog-accent {
    height: 7px;
    background: linear-gradient(90deg, #ed1c24 0%, #00aeef 48%, #231f20 100%);
}

.kimrx-dialog-body {
    display: grid;
    grid-template-columns: 52px minmax(0, 1fr);
    gap: 16px;
    padding: 22px 24px 14px;
}

.kimrx-dialog-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border-radius: 16px;
    color: #ffffff;
    background: linear-gradient(135deg, #ed1c24 0%, #231f20 100%);
    box-shadow: 0 12px 26px rgba(237, 28, 36, 0.22);
    font-size: 25px;
    font-weight: 900;
}

.kimrx-dialog-kicker {
    color: #00aeef;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 0;
    text-transform: none;
}

.kimrx-dialog-title {
    margin: 5px 0 0;
    color: #111827;
    font-size: 22px;
    line-height: 1.18;
    font-weight: 900;
    letter-spacing: 0;
}

.kimrx-dialog-message {
    margin: 9px 0 0;
    color: #334155;
    font-size: 14px;
    line-height: 1.55;
    font-weight: 600;
}

.kimrx-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 24px 22px;
}

.kimrx-dialog-btn {
    min-width: 108px;
    border: none;
    border-radius: 999px;
    padding: 12px 18px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 900;
    letter-spacing: 0;
}

.kimrx-dialog-btn-light {
    color: #111827;
    background: #eef7fb;
    border: 1px solid rgba(0, 174, 239, 0.24);
}

.kimrx-dialog-btn-primary {
    color: #ffffff;
    background: linear-gradient(135deg, #ed1c24 0%, #0097cf 100%);
    box-shadow: 0 12px 24px rgba(0, 174, 239, 0.25);
}

.kimrx-dialog-btn:focus-visible {
    outline: 3px solid rgba(0, 174, 239, 0.35);
    outline-offset: 3px;
}

@media (max-width: 560px) {
    .kimrx-dialog-card {
        border-radius: 16px;
    }

    .kimrx-dialog-body {
        grid-template-columns: 1fr;
        gap: 12px;
        padding: 20px 18px 10px;
    }

    .kimrx-dialog-actions {
        flex-direction: column-reverse;
        padding: 12px 18px 18px;
    }

    .kimrx-dialog-btn {
        width: 100%;
    }
}
.live-expiry-alert {
        top: 12px;
        right: 12px;
        width: calc(100vw - 24px);
    }

    .live-cash-drawer-alert {
        right: 12px;
        bottom: 12px;
        width: calc(100vw - 24px);
    }
}

.mobile-sidebar-toggle,
.mobile-sidebar-backdrop {
    display: none;
}

@media (max-width: 900px) {
    body.mobile-sidebar-open {
        overflow: hidden;
    }

    .mobile-sidebar-toggle {
        position: fixed;
        top: 14px;
        left: 14px;
        z-index: 1300;
        width: 44px;
        height: 44px;
        border: none;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        background: linear-gradient(145deg, #00a76f 0%, #00739a 52%, #4b1da7 100%);
        box-shadow: 0 16px 34px rgba(15, 23, 42, 0.24);
        cursor: pointer;
        transition: opacity 0.18s ease, visibility 0.18s ease, transform 0.18s ease;
    }

    body.mobile-sidebar-open .mobile-sidebar-toggle {
        opacity: 0;
        pointer-events: none;
        visibility: hidden;
    }
    .mobile-sidebar-toggle-bars {
        display: grid;
        gap: 4px;
    }

    .mobile-sidebar-toggle-bars span {
        display: block;
        width: 21px;
        height: 2px;
        border-radius: 999px;
        background: #fff;
    }

    .mobile-sidebar-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1090;
        display: block;
        background: rgba(15, 23, 42, 0.48);
        backdrop-filter: blur(2px);
    }

    .mobile-sidebar-backdrop[hidden] {
        display: none !important;
    }

    .sidebar {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        width: min(80vw, 282px) !important;
        height: 100vh !important;
        height: 100dvh !important;
        max-height: 100dvh;
        padding: 14px 12px 18px !important;
        overflow: hidden !important;
        transform: translateX(-108%);
        transition: transform 0.28s ease, box-shadow 0.28s ease !important;
        box-shadow: 0 24px 56px rgba(15, 23, 42, 0.32) !important;
        z-index: 1200 !important;
    }

    .sidebar.mobile-open {
        transform: translateX(0);
    }

    .sidebar.collapsed {
        width: min(80vw, 282px) !important;
    }

    .sidebar .menu,
    .sidebar.collapsed .menu {
        overflow-y: auto !important;
        overflow-x: hidden !important;
        padding-top: 0 !important;
        padding-right: 4px !important;
    }

    .sidebar-toggle-inline {
        display: inline-flex !important;
    }

    .sidebar-toggle-floating {
        display: none !important;
    }

    .sidebar.collapsed .sidebar-header {
        display: flex !important;
    }

    .sidebar.collapsed .brand {
        flex: 1 !important;
        justify-content: flex-start !important;
    }

    .sidebar.collapsed .brand-copy,
    .sidebar.collapsed .menu-hint,
    .sidebar.collapsed .owner-badge,
    .sidebar.collapsed .sidebar-alert {
        display: block !important;
    }

    .sidebar.collapsed .sidebar-identity {
        position: static !important;
        width: auto !important;
        min-height: 58px !important;
        margin: -4px 0 16px !important;
        padding: 9px 10px !important;
        justify-content: flex-start !important;
        border-radius: 8px !important;
    }

    .sidebar.collapsed .sidebar-identity-avatar {
        width: 38px !important;
        height: 38px !important;
        flex-basis: 38px !important;
    }

    .sidebar.collapsed .sidebar-identity-copy {
        display: grid !important;
    }

    .sidebar.collapsed .sidebar-identity-short {
        display: none !important;
    }

    .sidebar.collapsed .menu-label,
    .sidebar.collapsed .arrow {
        display: inline !important;
    }

    .sidebar.collapsed .dropdown-links {
        display: grid !important;
    }

    .sidebar.collapsed .menu-short {
        display: inline-flex !important;
    }

    .sidebar.collapsed .theme-toggle-state {
        display: inline-block !important;
    }

    .sidebar.collapsed .menu-link,
    .sidebar.collapsed .dropdown-summary {
        justify-content: flex-start !important;
        gap: 10px !important;
        padding: 12px 14px !important;
        position: static !important;
        overflow: hidden !important;
    }

    #mainContent,
    #mainContent.expanded {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        border-left: none !important;
        padding: 72px 12px 16px !important;
    }
}

.sidebar-brand-footer {
    display: flex;
    align-items: center;
    gap: 9px;
    flex: 0 0 auto;
    min-height: 62px;
    margin-top: 12px;
    padding: 8px;
    border: 1px solid #e4eee9;
    border-radius: 8px;
    background: #f3faf6;
    color: #183b2e;
}

.sidebar-brand-footer img {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border-radius: 6px;
    background: #fff;
    object-fit: cover;
}

.sidebar-brand-footer-copy {
    display: grid;
    min-width: 0;
    gap: 3px;
}

.sidebar-brand-footer-copy strong,
.sidebar-brand-footer-copy small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.sidebar-brand-footer-copy strong { font-size: 11px; }
.sidebar-brand-footer-copy small { font-size: 9px; color: #567267; }

.sidebar-brand-elohim {
    margin: -4px 0 16px;
    background: #f3f8ff;
    border-color: #d5e3f5;
    color: #114b93;
}

.sidebar-brand-elohim .sidebar-brand-footer-copy small { color: #476891; }

.sidebar > .sidebar-identity:last-child { margin: 12px 0 0; }

.sidebar.collapsed .sidebar-brand-footer {
    justify-content: center;
    padding: 6px;
}

.sidebar.collapsed .sidebar-brand-footer-copy { display: none; }

html[data-theme="light"] .sidebar {
    color: #202e38;
    background: #ffffff;
    border-right: 1px solid #e2e9ec;
    box-shadow: 4px 0 22px rgba(28, 58, 59, 0.06);
}

html[data-theme="light"] .sidebar .brand h2 { color: #087544; font-size: 17px; letter-spacing: 0; }
html[data-theme="light"] .sidebar .brand p { color: #64727b; }
html[data-theme="light"] .sidebar .sidebar-identity {
    background: #f6f9f9;
    border-color: #e3e9eb;
    box-shadow: none;
}
html[data-theme="light"] .sidebar .sidebar-identity-avatar {
    color: #fff;
    background: #07875b;
}
html[data-theme="light"] .sidebar .sidebar-identity-copy strong,
html[data-theme="light"] .sidebar .sidebar-identity-short { color: #22343a; }
html[data-theme="light"] .sidebar .sidebar-identity-copy small,
html[data-theme="light"] .sidebar .sidebar-identity-copy span { color: #63747b; }
html[data-theme="light"] .sidebar .menu { scrollbar-color: #d3e2dc transparent; }
html[data-theme="light"] .sidebar .menu-link,
html[data-theme="light"] .sidebar .dropdown-summary,
html[data-theme="light"] .sidebar .sidebar-toggle {
    color: #25343d;
    background: #fff;
    border: 1px solid #e5ebed;
    box-shadow: none;
}
html[data-theme="light"] .sidebar .menu-link:hover,
html[data-theme="light"] .sidebar .dropdown-summary:hover,
html[data-theme="light"] .sidebar .sidebar-toggle:hover {
    color: #076b43;
    background: #f2faf6;
    border-color: #cce8d9;
}
html[data-theme="light"] .sidebar .active-link {
    color: #076b43 !important;
    background: #eaf8f0 !important;
    border-color: #d7eee0 !important;
    box-shadow: inset 3px 0 0 #09965b;
}
html[data-theme="light"] .sidebar .menu-short {
    color: #34434d;
    background: #f3f6f6;
}
html[data-theme="light"] .sidebar .active-link .menu-short {
    color: #087749;
    background: #d9f2e4;
}
html[data-theme="light"] .sidebar .dropdown-links a {
    color: #41515b;
    background: #f4f7f8;
    border-color: transparent;
}
html[data-theme="light"] .sidebar .dropdown-links a:hover,
html[data-theme="light"] .sidebar .active-sublink {
    color: #086b43 !important;
    background: #e2f5eb !important;
    border-color: #d3ebdc !important;
}
html[data-theme="light"] .sidebar .owner-badge,
html[data-theme="light"] .sidebar .sidebar-alert,
html[data-theme="light"] .sidebar .theme-toggle {
    color: #294048;
    background: #f7faf9;
    border-color: #e3ebea;
}
html[data-theme="light"] .sidebar .sidebar-alert-body,
html[data-theme="light"] .sidebar .sidebar-alert-item span,
html[data-theme="light"] .sidebar .menu-hint { color: #50646b; }
html[data-theme="light"] .sidebar .sidebar-alert-item { border-color: #e4e9e8; }
html[data-theme="light"] .sidebar .sidebar-alert-warning { background: #fffbef; border-color: #f0e4c7; }
html[data-theme="light"] .sidebar .sidebar-alert-cash { background: #effaf3; border-color: #d3ebdc; }
html[data-theme="light"] .sidebar .theme-toggle-state { background: #dae6e1; border-color: #cbdad4; }
html[data-theme="light"] .sidebar-toggle-floating {
    color: #263a40;
    background: #fff;
    border: 1px solid #dce7e3;
    box-shadow: 0 6px 18px rgba(24, 54, 49, 0.12);
}
html[data-theme="light"] .sidebar-flyout {
    color: #24383f;
    background: #fff;
    border-color: #dce7e3;
    box-shadow: 0 14px 34px rgba(24, 54, 49, 0.14);
}
html[data-theme="light"] .sidebar-flyout::before { background: #fff; border-color: #dce7e3; }
html[data-theme="light"] .sidebar-flyout-title { border-color: #e4ebe8; }
html[data-theme="light"] .sidebar-flyout-link { color: #354b52; background: #f4f7f6; }
html[data-theme="light"] .sidebar-flyout-link:hover,
html[data-theme="light"] .sidebar-flyout-link.active {
    color: #086b43;
    background: #e2f5eb;
    border-color: #d3ebdc;
}

html[data-theme="dark"] .sidebar-brand-footer {
    color: #dce9e4;
    background: #223b2e;
    border-color: #41624b;
}
html[data-theme="dark"] .sidebar-brand-footer-copy small { color: #acc1b5; }

html[data-theme="dark"] .sidebar-brand-elohim {
    color: #e9f2ff;
    background: #103d76;
    border-color: #4676b1;
}

html[data-theme="dark"] .sidebar-brand-elohim .sidebar-brand-footer-copy small { color: #c4d9f1; }

.vip-anniversary-banner {
    display: flex;
    align-items: center;
    gap: 9px;
    flex: 0 0 auto;
    margin: 0 0 14px;
    padding: 10px;
    border: 1px solid #c9e9d7;
    border-radius: 6px;
    background: #ecf8f0;
    color: #13613e;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.35;
}

.vip-anniversary-banner span:first-child { font-size: 20px; }
.sidebar.collapsed .vip-anniversary-banner { display: none; }

html[data-theme="dark"] .vip-anniversary-banner {
    border-color: #426a50;
    background: #1b3827;
    color: #d5f5dd;
}

@media (max-width: 900px) {
    .sidebar.collapsed .sidebar-brand-footer-copy { display: grid; }
}

#sidebar,
#mobileSidebarToggle,
#mobileSidebarBackdrop,
.app-shell-footer,
#sidebarExpandButton,
#sidebarFlyout,
#liveExpiryAlert,
#liveCashDrawerAlert,
#kimrxSystemDialog {
    visibility: visible;
}
</style>

<script>
(() => {
    const storageKey = 'kimrx.sidebar.collapsed';
    const themeStorageKey = 'kimrx.theme';
    const expiryReminderConfig = @json($expiryAlertConfig);
    const cashDrawerAlertConfig = @json($cashDrawerAlertConfig);
    let hideFlyoutTimer = null;
    let activeFlyoutTrigger = null;
    let expiryReminderTimer = null;
    let lastExpiryReminderCheckAt = 0;
    let cashDrawerAlertTimer = null;
    let lastCashDrawerAlertCheckAt = 0;

    function systemTheme() {
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches
            ? 'dark'
            : 'light';
    }

    function storedTheme() {
        try {
            const theme = window.localStorage.getItem(themeStorageKey);

            if (['dark', 'light'].includes(theme)) {
                return theme;
            }
        } catch (error) {
        }

        return null;
    }

    function currentTheme() {
        const theme = document.documentElement.dataset.theme || storedTheme() || systemTheme();

        return theme === 'dark' ? 'dark' : 'light';
    }

    function applyTheme(theme, persist = false) {
        const selectedTheme = theme === 'dark' ? 'dark' : 'light';
        const isDark = selectedTheme === 'dark';
        const toggle = document.getElementById('themeToggle');
        const label = document.getElementById('themeToggleLabel');

        document.documentElement.dataset.theme = selectedTheme;
        document.documentElement.style.colorScheme = selectedTheme;

        if (persist) {
            try {
                window.localStorage.setItem(themeStorageKey, selectedTheme);
            } catch (error) {
            }
        }

        if (toggle) {
            toggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            toggle.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            toggle.setAttribute('data-tooltip', isDark ? 'Light Mode' : 'Dark Mode');
        }

        if (label) {
            label.textContent = isDark ? 'Light Mode' : 'Dark Mode';
        }
    }

    function setupThemeToggle() {
        const toggle = document.getElementById('themeToggle');

        applyTheme(currentTheme(), false);

        if (!toggle) {
            return;
        }

        toggle.addEventListener('click', () => {
            applyTheme(currentTheme() === 'dark' ? 'light' : 'dark', true);
        });

        if (window.matchMedia) {
            const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
            const syncSystemTheme = () => {
                if (!storedTheme()) {
                    applyTheme(systemTheme(), false);
                }
            };

            if (typeof mediaQuery.addEventListener === 'function') {
                mediaQuery.addEventListener('change', syncSystemTheme);
            } else if (typeof mediaQuery.addListener === 'function') {
                mediaQuery.addListener(syncSystemTheme);
            }
        }
    }

    function setupKimRxDialog() {
        const dialog = document.getElementById('kimrxSystemDialog');

        if (!dialog || window.KimRxDialog) {
            return;
        }

        const titleNode = document.getElementById('kimrxDialogTitle');
        const messageNode = document.getElementById('kimrxDialogMessage');
        const kickerNode = document.getElementById('kimrxDialogKicker');
        const iconNode = document.getElementById('kimrxDialogIcon');
        const confirmButton = document.getElementById('kimrxDialogConfirm');
        const cancelButton = document.getElementById('kimrxDialogCancel');
        let resolver = null;
        let lastFocused = null;

        function closeDialog(result) {
            dialog.hidden = true;
            dialog.setAttribute('aria-hidden', 'true');

            if (lastFocused && typeof lastFocused.focus === 'function') {
                lastFocused.focus();
            }

            const resolve = resolver;
            resolver = null;

            if (resolve) {
                resolve(result);
            }
        }

        function openDialog(options = {}) {
            return new Promise((resolve) => {
                resolver = resolve;
                lastFocused = document.activeElement;

                const confirmOnly = options.confirmOnly === true;
                titleNode.textContent = options.title || (confirmOnly ? 'Notice' : 'Confirm Action');
                messageNode.textContent = options.message || 'Please confirm before continuing.';
                kickerNode.textContent = options.kicker || 'KIM Rx Notice';
                iconNode.textContent = options.icon || (confirmOnly ? 'i' : '!');
                confirmButton.textContent = options.confirmText || (confirmOnly ? 'OK' : 'Continue');
                cancelButton.textContent = options.cancelText || 'Cancel';
                cancelButton.hidden = confirmOnly;

                dialog.hidden = false;
                dialog.setAttribute('aria-hidden', 'false');
                confirmButton.focus();
            });
        }

        confirmButton.addEventListener('click', () => closeDialog(true));
        cancelButton.addEventListener('click', () => closeDialog(false));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog && !cancelButton.hidden) {
                closeDialog(false);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (dialog.hidden) {
                return;
            }

            if (event.key === 'Escape' && !cancelButton.hidden) {
                event.preventDefault();
                closeDialog(false);
            }
        });

        window.KimRxDialog = {
            confirm(options = {}) {
                return openDialog({
                    title: options.title || 'Confirm Action',
                    message: options.message || 'Do you want to continue?',
                    kicker: options.kicker || 'KIM Rx Confirmation',
                    icon: options.icon || '!',
                    confirmText: options.confirmText || 'Continue',
                    cancelText: options.cancelText || 'Cancel',
                });
            },
            alert(options = {}) {
                return openDialog({
                    title: options.title || 'Notice',
                    message: typeof options === 'string' ? options : (options.message || 'Notice'),
                    kicker: options.kicker || 'KIM Rx Notice',
                    icon: options.icon || 'i',
                    confirmText: options.confirmText || 'OK',
                    confirmOnly: true,
                });
            },
        };

        const nativeAlert = window.alert?.bind(window);
        window.alert = function (message) {
            if (window.KimRxDialog?.alert) {
                window.KimRxDialog.alert({ message: String(message ?? '') });
                return;
            }

            if (nativeAlert) {
                nativeAlert(message);
            }
        };
    }

    setupKimRxDialog();

    window.KimRxConfirm = function (options = {}) {
        setupKimRxDialog();

        if (!window.KimRxDialog?.confirm) {
            console.error('[KIM Rx] The custom confirmation dialog could not be initialized.');
            return Promise.resolve(false);
        }

        return window.KimRxDialog.confirm(options);
    };

    function decodeKimRxConfirmMessage(value) {
        return String(value || '')
            .replace(/\\'/g, "'")
            .replace(/\\"/g, '"')
            .replace(/&quot;/g, '"')
            .replace(/&#039;/g, "'")
            .replace(/&amp;/g, '&');
    }

    function setupKimRxConfirmForms() {
        document.querySelectorAll('form[onsubmit*="confirm("]').forEach((form) => {
            const raw = form.getAttribute('onsubmit') || '';
            const match = raw.match(/confirm\((['"])([\s\S]*?)\1\)/);

            if (!match) {
                return;
            }

            form.dataset.kimrxConfirmMessage = decodeKimRxConfirmMessage(match[2]);
            form.removeAttribute('onsubmit');
        });

        document.addEventListener('submit', (event) => {
            const form = event.target instanceof HTMLFormElement ? event.target : null;

            if (!form || !form.dataset.kimrxConfirmMessage) {
                return;
            }

            if (form.dataset.kimrxConfirmBypass === 'true') {
                form.dataset.kimrxConfirmBypass = 'false';
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            if (typeof event.stopImmediatePropagation === 'function') {
                event.stopImmediatePropagation();
            }

            const fallbackConfirmed = () => window.confirm(form.dataset.kimrxConfirmMessage);
            const confirmation = window.KimRxDialog?.confirm
                ? window.KimRxDialog.confirm({
                    title: 'Confirm Action',
                    message: form.dataset.kimrxConfirmMessage,
                    confirmText: 'Yes, continue',
                    cancelText: 'Cancel',
                })
                : Promise.resolve(fallbackConfirmed());

            confirmation.then((confirmed) => {
                if (!confirmed) {
                    return;
                }

                form.dataset.kimrxConfirmBypass = 'true';

                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(event.submitter || undefined);
                    return;
                }

                form.submit();
            });
        }, true);
    }
    function syncSidebarState(collapsed) {
        const sidebar = document.getElementById('sidebar');
        const content = document.getElementById('mainContent');
        const collapseButton = document.getElementById('sidebarCollapseButton');
        const expandButton = document.getElementById('sidebarExpandButton');
        const flyout = document.getElementById('sidebarFlyout');

        if (!sidebar) {
            return;
        }

        sidebar.classList.toggle('collapsed', collapsed);

        if (content) {
            content.classList.toggle('expanded', collapsed);
        }

        if (collapseButton) {
            collapseButton.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }

        if (expandButton) {
            expandButton.setAttribute('aria-expanded', collapsed ? 'true' : 'false');
        }

        if (flyout) {
            flyout.hidden = true;
            flyout.innerHTML = '';
        }

        activeFlyoutTrigger = null;
    }

    function sidebarIsCollapsed() {
        const sidebar = document.getElementById('sidebar');

        return !!sidebar && sidebar.classList.contains('collapsed') && window.innerWidth > 900;
    }

    function mobileSidebarMode() {
        return window.matchMedia('(max-width: 900px)').matches;
    }

    function setMobileSidebarOpen(open) {
        const sidebar = document.getElementById('sidebar');
        const backdrop = document.getElementById('mobileSidebarBackdrop');
        const toggle = document.getElementById('mobileSidebarToggle');

        if (!sidebar) {
            return;
        }

        sidebar.classList.toggle('mobile-open', open);
        document.body.classList.toggle('mobile-sidebar-open', open);

        if (backdrop) {
            backdrop.hidden = !open;
        }

        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('aria-label', open ? 'Close sidebar' : 'Open sidebar');
            toggle.setAttribute('title', open ? 'Close menu' : 'Open menu');
        }

        if (!open) {
            hideFlyout();
        }
    }

    window.toggleMobileSidebar = function (forceOpen) {
        const sidebar = document.getElementById('sidebar');

        if (!sidebar) {
            return;
        }

        const nextOpen = typeof forceOpen === 'boolean'
            ? forceOpen
            : !sidebar.classList.contains('mobile-open');

        setMobileSidebarOpen(nextOpen);
    };
    function clearFlyoutTimer() {
        if (hideFlyoutTimer) {
            window.clearTimeout(hideFlyoutTimer);
            hideFlyoutTimer = null;
        }
    }

    function hideFlyout() {
        const flyout = document.getElementById('sidebarFlyout');

        clearFlyoutTimer();

        if (!flyout) {
            return;
        }

        flyout.hidden = true;
        flyout.innerHTML = '';
        activeFlyoutTrigger = null;
    }

    function scheduleFlyoutHide() {
        clearFlyoutTimer();
        hideFlyoutTimer = window.setTimeout(hideFlyout, 120);
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatLiveMoney(value, currencySymbol = 'UGX') {
        const amount = Number(value || 0);

        return `${currencySymbol} ${amount.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })}`;
    }

    function hideLiveExpiryAlert() {
        const root = document.getElementById('liveExpiryAlert');

        if (!root) {
            return;
        }

        root.hidden = true;
    }

    function renderLiveExpiryAlert(warning) {
        const root = document.getElementById('liveExpiryAlert');
        const kicker = document.getElementById('liveExpiryAlertKicker');
        const title = document.getElementById('liveExpiryAlertTitle');
        const body = document.getElementById('liveExpiryAlertBody');
        const list = document.getElementById('liveExpiryAlertList');

        if (!root || !kicker || !title || !body || !list || !warning || Number(warning.count || 0) <= 0) {
            return;
        }

        const count = Number(warning.count || 0);
        kicker.textContent = 'Expiry Warning';
        title.textContent = 'Soon expiring stock needs attention.';
        body.textContent = `${count.toLocaleString()} batch${count === 1 ? '' : 'es'} need attention. Dispense the nearest-expiry stock first.`;

        const items = Array.isArray(warning.items) ? warning.items : [];
        list.innerHTML = items.map((item) => {
            const parts = [item.batch_number];

            if (item.strength) {
                parts.push(item.strength);
            }

            if (item.risk_label) {
                parts.push(item.risk_label);
            }

            return `
                <div class="live-expiry-alert-item">
                    <strong>${escapeHtml(item.product_name || 'Unknown Product')}</strong>
                    <span>${escapeHtml(parts.filter(Boolean).join(' | '))}</span>
                </div>
            `;
        }).join('');

        root.hidden = false;
    }

    function hideLiveCashDrawerAlert() {
        const root = document.getElementById('liveCashDrawerAlert');

        if (!root) {
            return;
        }

        root.hidden = true;
    }

    function renderLiveCashDrawerAlert(warning) {
        const root = document.getElementById('liveCashDrawerAlert');
        const kicker = document.getElementById('liveCashDrawerAlertKicker');
        const title = document.getElementById('liveCashDrawerAlertTitle');
        const body = document.getElementById('liveCashDrawerAlertBody');
        const list = document.getElementById('liveCashDrawerAlertList');

        if (!root || !kicker || !title || !body || !list || !warning || Number(warning.count || 0) <= 0) {
            return;
        }

        const currency = warning.currency_symbol || 'UGX';
        kicker.textContent = 'Cash Drawer Alert';
        title.textContent = 'Drawer threshold reached.';
        body.textContent = `Tracked drawer balance is ${formatLiveMoney(warning.current_balance, currency)}. Threshold is ${formatLiveMoney(warning.alert_threshold, currency)}. Record a draw with a clear reason.`;

        const items = [
            ['Opening Balance', warning.opening_balance],
            ['Cash POS Sales', warning.cash_sales_total],
            ['Cash Collections', warning.cash_collections_total],
            ['Documented Draws', warning.draws_total],
        ];

        list.innerHTML = items.map(([label, amount]) => `
            <div class="live-cash-drawer-alert-item">
                <strong>${escapeHtml(label)}</strong>
                <span>${escapeHtml(formatLiveMoney(amount, currency))}</span>
            </div>
        `).join('');

        root.hidden = false;
    }

    function normalizedReminderHours() {
        if (!expiryReminderConfig || !Array.isArray(expiryReminderConfig.hours)) {
            return [];
        }

        return expiryReminderConfig.hours
            .map((value) => Number(value))
            .filter((value) => Number.isFinite(value) && value >= 0 && value <= 23)
            .sort((left, right) => left - right);
    }

    function nextExpiryReminderAt() {
        const hours = normalizedReminderHours();

        if (!hours.length) {
            return null;
        }

        const now = new Date();

        for (const hour of hours) {
            const candidate = new Date(now);
            candidate.setHours(hour, 0, 0, 0);

            if (candidate.getTime() > now.getTime()) {
                return candidate;
            }
        }

        const nextDay = new Date(now);
        nextDay.setDate(nextDay.getDate() + 1);
        nextDay.setHours(hours[0], 0, 0, 0);

        return nextDay;
    }

    function scheduleExpiryReminderCheck() {
        if (expiryReminderTimer) {
            window.clearTimeout(expiryReminderTimer);
            expiryReminderTimer = null;
        }

        if (!expiryReminderConfig?.enabled || !expiryReminderConfig?.endpoint) {
            return;
        }

        const nextAt = nextExpiryReminderAt();

        if (!nextAt) {
            return;
        }

        const delay = Math.max(1000, nextAt.getTime() - Date.now() + 300);

        expiryReminderTimer = window.setTimeout(() => {
            requestExpiryReminder(true);
        }, delay);
    }

    function requestExpiryReminder(force = false) {
        if (!expiryReminderConfig?.enabled || !expiryReminderConfig?.endpoint || !window.fetch) {
            return Promise.resolve();
        }

        const now = Date.now();

        if (!force && now - lastExpiryReminderCheckAt < 30000) {
            return Promise.resolve();
        }

        lastExpiryReminderCheckAt = now;

        return window.fetch(expiryReminderConfig.endpoint, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
        })
            .then((response) => {
                if (!response.ok) {
                    return null;
                }

                return response.json();
            })
            .then((payload) => {
                if (payload?.available && payload.warning) {
                    renderLiveExpiryAlert(payload.warning);
                }
            })
            .catch(() => {
            })
            .finally(() => {
                scheduleExpiryReminderCheck();
            });
    }

    function scheduleCashDrawerReminderCheck() {
        if (cashDrawerAlertTimer) {
            window.clearTimeout(cashDrawerAlertTimer);
            cashDrawerAlertTimer = null;
        }

        if (!cashDrawerAlertConfig?.enabled || !cashDrawerAlertConfig?.endpoint) {
            return;
        }

        const pollSeconds = Math.max(15, Number(cashDrawerAlertConfig.pollSeconds || 60));

        cashDrawerAlertTimer = window.setTimeout(() => {
            requestCashDrawerReminder(true);
        }, pollSeconds * 1000);
    }

    function requestCashDrawerReminder(force = false) {
        if (!cashDrawerAlertConfig?.enabled || !cashDrawerAlertConfig?.endpoint || !window.fetch) {
            return Promise.resolve();
        }

        const now = Date.now();

        if (!force && now - lastCashDrawerAlertCheckAt < 30000) {
            return Promise.resolve();
        }

        lastCashDrawerAlertCheckAt = now;

        return window.fetch(cashDrawerAlertConfig.endpoint, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
        })
            .then((response) => {
                if (!response.ok) {
                    return null;
                }

                return response.json();
            })
            .then((payload) => {
                if (payload?.available && payload.warning) {
                    renderLiveCashDrawerAlert(payload.warning);
                }
            })
            .catch(() => {
            })
            .finally(() => {
                scheduleCashDrawerReminderCheck();
            });
    }

    function positionFlyout(trigger, flyout) {
        const rect = trigger.getBoundingClientRect();
        const top = Math.max(12, Math.min(rect.top, window.innerHeight - flyout.offsetHeight - 12));

        flyout.style.top = `${top}px`;
        flyout.style.left = `${rect.right + 14}px`;
    }

    function buildFlyoutContent(trigger) {
        const label = trigger.querySelector('.menu-label')?.textContent?.trim()
            || trigger.getAttribute('data-tooltip')
            || 'Menu';

        if (!trigger.classList.contains('dropdown-summary')) {
            return `<div class="sidebar-flyout-label">${escapeHtml(label)}</div>`;
        }

        const group = trigger.parentElement;
        const links = group ? Array.from(group.querySelectorAll('.dropdown-links a')) : [];

        const linkMarkup = links.map((link) => {
            const activeClass = link.classList.contains('active-sublink') ? ' active' : '';

            return `<a href="${link.href}" class="sidebar-flyout-link${activeClass}">${escapeHtml(link.textContent.trim())}</a>`;
        }).join('');

        return `
            <div class="sidebar-flyout-title">${escapeHtml(label)}</div>
            <div class="sidebar-flyout-links">${linkMarkup || `<div class="sidebar-flyout-label">No actions</div>`}</div>
        `;
    }

    function showFlyout(trigger) {
        const flyout = document.getElementById('sidebarFlyout');

        if (!flyout || !sidebarIsCollapsed()) {
            hideFlyout();
            return;
        }

        clearFlyoutTimer();
        flyout.innerHTML = buildFlyoutContent(trigger);
        flyout.hidden = false;
        activeFlyoutTrigger = trigger;
        positionFlyout(trigger, flyout);
    }

    function bindFlyoutInteractions() {
        const flyout = document.getElementById('sidebarFlyout');

        if (!flyout) {
            return;
        }

        flyout.addEventListener('mouseenter', () => {
            clearFlyoutTimer();
        });

        flyout.addEventListener('mouseleave', () => {
            scheduleFlyoutHide();
        });

        document.querySelectorAll('#sidebar .menu-link, #sidebar .dropdown-summary').forEach((trigger) => {
            trigger.addEventListener('mouseenter', () => {
                showFlyout(trigger);
            });

            trigger.addEventListener('mouseleave', () => {
                scheduleFlyoutHide();
            });
        });
    }

    window.toggleSidebar = function (forceCollapsed) {
        const sidebar = document.getElementById('sidebar');

        if (!sidebar) {
            return;
        }

        if (mobileSidebarMode()) {
            const nextOpen = typeof forceCollapsed === 'boolean'
                ? !forceCollapsed
                : !sidebar.classList.contains('mobile-open');

            setMobileSidebarOpen(nextOpen);
            return;
        }

        const nextCollapsed = typeof forceCollapsed === 'boolean'
            ? forceCollapsed
            : !sidebar.classList.contains('collapsed');

        syncSidebarState(nextCollapsed);

        try {
            window.localStorage.setItem(storageKey, nextCollapsed ? '1' : '0');
        } catch (error) {
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        let collapsed = false;
        const liveExpiryAlertClose = document.getElementById('liveExpiryAlertClose');
        const liveCashDrawerAlertClose = document.getElementById('liveCashDrawerAlertClose');
        const shellFooter = document.querySelector('.app-shell-footer');
        const mainContent = document.getElementById('mainContent');

        try {
            collapsed = window.localStorage.getItem(storageKey) === '1';
        } catch (error) {
        }

        setupKimRxDialog();
        setupKimRxConfirmForms();
        setupThemeToggle();
        syncSidebarState(collapsed);
        setMobileSidebarOpen(false);
        bindFlyoutInteractions();

        if (shellFooter && mainContent) {
            mainContent.appendChild(shellFooter);
            shellFooter.dataset.mounted = '1';
        }

        document.querySelectorAll('#sidebar .dropdown-summary').forEach((summary) => {
            summary.addEventListener('click', (event) => {
                const sidebar = document.getElementById('sidebar');

                if (!sidebar || !sidebar.classList.contains('collapsed') || mobileSidebarMode()) {
                    return;
                }

                event.preventDefault();

                const group = summary.parentElement;
                window.toggleSidebar(false);

                if (group && group.tagName === 'DETAILS') {
                    group.open = true;
                }
            });
        });

        document.querySelectorAll('#sidebar .menu-link').forEach((link) => {
            link.addEventListener('click', () => {
                if (mobileSidebarMode()) {
                    setMobileSidebarOpen(false);
                }
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                setMobileSidebarOpen(false);
            }
        });

        if (liveExpiryAlertClose) {
            liveExpiryAlertClose.addEventListener('click', () => {
                hideLiveExpiryAlert();
            });
        }

        if (liveCashDrawerAlertClose) {
            liveCashDrawerAlertClose.addEventListener('click', () => {
                hideLiveCashDrawerAlert();
            });
        }

        if (expiryReminderConfig?.initialWarning) {
            renderLiveExpiryAlert(expiryReminderConfig.initialWarning);
        }

        if (cashDrawerAlertConfig?.initialWarning) {
            renderLiveCashDrawerAlert(cashDrawerAlertConfig.initialWarning);
        }

        scheduleExpiryReminderCheck();
        scheduleCashDrawerReminderCheck();

        window.addEventListener('resize', () => {
            if (!mobileSidebarMode()) {
                setMobileSidebarOpen(false);
            }

            if (!sidebarIsCollapsed()) {
                hideFlyout();
            } else {
                const flyout = document.getElementById('sidebarFlyout');

                if (flyout && !flyout.hidden && activeFlyoutTrigger) {
                    positionFlyout(activeFlyoutTrigger, flyout);
                }
            }
        });

        document.addEventListener('scroll', () => {
            const flyout = document.getElementById('sidebarFlyout');

            if (flyout && !flyout.hidden && activeFlyoutTrigger) {
                positionFlyout(activeFlyoutTrigger, flyout);
            }
        }, true);

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                requestExpiryReminder();
                requestCashDrawerReminder();
            }
        });

        window.addEventListener('focus', () => {
            requestExpiryReminder();
            requestCashDrawerReminder();
        });
    });
})();
</script>

@include('layouts.unsaved-changes-script')








