<div class="rx-pharmacy">
    <img src="{{ asset('images/vip-sidebar-logo.jpg') }}" alt="" width="42" height="42">
    <div>
        <h2>VIP Pharmacy</h2>
        <small>More than just Medicines</small>
        <p>{{ $displayBranchName }}</p>
    </div>
</div>
<style>
    :root {
        --vip-button-green: #00914C;
        --vip-button-hover: #C530EA;
        --vip-button-pressed: #9820B8;
    }
    /* Several screens reuse the same button classes for different actions. */
    #sidebar .menu :is(.menu-link, .dropdown-summary, .dropdown-links a):not(:disabled):not([aria-disabled="true"]),
    #mainContent[data-dashboard-period] .apply-btn:not(:disabled):not([aria-disabled="true"]),
    body :is(
        .btn-add, .btn-pay, .btn-approve, .btn-adjust, .quick-customer-save,
        @unless (request()->routeIs('customers.payments.reverse.*'))
            .btn-save,
        @endunless
        @if (request()->routeIs('admin.*'))
            .btn-primary,
        @endif
        @if (request()->routeIs('purchases.index'))
            .btn-filter,
        @endif
        @if (request()->routeIs('sales.proforma'))
            .btn-secondary,
        @endif
        @if (request()->routeIs('products.create', 'products.edit', 'units.*', 'categories.*', 'account.password.edit', 'purchases.show'))
            [class="btn"]:not([style]),
        @endif
        .btn[style*="background:#1f7a4f"]
    ):not(:disabled):not([aria-disabled="true"]) {
        &:not(:where(#sidebar *)) {
            background: var(--vip-button-green) !important;
            color: white;
        }
        @media (prefers-reduced-motion: no-preference) {
            transition: background-color .2s ease, color .2s ease;
        }
        &:is(:hover, :focus-visible, :active) {
            background: var(--vip-button-hover) !important;
            color: white !important;
            opacity: 1 !important;
            filter: none !important;
        }
        &:active { background: var(--vip-button-pressed) !important; }
    }
    #sidebar {
        --nav-bg: #effaf7;
        --nav-ink: #18334b;
        --nav-muted: #50677c;
        --nav-icon: #006b61;
        --nav-edge: #cedee3;
        background: var(--nav-bg) !important;
        color: var(--nav-ink);
        border-right: 1px solid var(--nav-edge);
        box-shadow: none;
        font-family: "Segoe UI", sans-serif;
    }
    html[data-theme="dark"] #sidebar {
        --nav-bg: #10263e;
        --nav-ink: #edf6ff;
        --nav-muted: #b6cde0;
        --nav-icon: #6de4d3;
        --nav-edge: #345069;
    }
    #sidebar .sidebar-header {
        gap: 4px; align-items: center; padding: 8px 0 16px; margin-bottom: 10px;
        border-bottom: 1px solid var(--nav-edge);
    }
    #sidebar .sidebar-identity {
        position: static; flex: none; margin: 12px 0 0 !important;
        border-color: var(--nav-edge); padding: 12px 10px;
    }
    #sidebar .sidebar-identity-copy { gap: 4px; }
    #sidebar .sidebar-identity-copy strong {
        font-size: 15px; white-space: normal; overflow-wrap: anywhere;
    }
    #sidebar .sidebar-identity-copy :is(small, span) { font-size: 12px; }
    #sidebar.collapsed:not(.mobile-open) .menu { padding-top: 0; }
    #sidebar.collapsed:not(.mobile-open) .sidebar-identity { align-self: center; padding: 5px 4px; }
    #sidebar.mobile-open .sidebar-identity { flex-direction: row; gap: 10px; }
    html[data-theme="light"] #sidebar .menu-link:not(.active-link) .menu-short img { filter: none !important; }
    #sidebar .rx-pharmacy { display: flex; align-items: center; gap: 9px; }
    #sidebar .rx-pharmacy img { border-radius: 6px; object-fit: contain; background: white; }
    #sidebar .rx-pharmacy > div { min-width: 0; }
    #sidebar .rx-pharmacy h2 { color: var(--nav-ink); font-size: 15px; letter-spacing: 0; }
    #sidebar .rx-pharmacy small { font-size: 10px; color: var(--nav-muted); }
    #sidebar .rx-pharmacy p { font-size: 12px; margin-top: 3px; opacity: 1; color: var(--nav-icon); }
    #sidebar .menu { gap: 2px; }
    #sidebar :is(.menu-link,.dropdown-summary) {
        background: transparent; border-color: transparent;
        color: var(--nav-ink); font-size: 14px; font-weight: 500;
        box-shadow: none; border-radius: 6px;
    }
    #sidebar:not(.collapsed) :is(.menu-link,.dropdown-summary) { padding: 6px 10px; min-height: 40px; }
    #sidebar .menu-short { background: transparent; color: var(--nav-icon); }
    #sidebar .dropdown-links a { background: transparent; color: var(--nav-ink); }
    #sidebar .menu :is(.menu-link,.dropdown-summary):is(:hover,:active,:focus-visible) :is(.menu-short,.menu-label,.arrow) {
        color: white !important;
    }
    #sidebar .menu .menu-link:is(:hover,:active,:focus-visible) .menu-short img { filter: invert(1) !important; }
    #sidebar .menu .active-link, #sidebar .menu .dropdown-links .active-sublink {
        background: var(--vip-button-green) !important; color: white !important;
        border-color: transparent !important; box-shadow: none;
    }
    #sidebar .menu .active-link :is(.menu-label,.menu-short,.arrow) { color: white; background: transparent; }
    #sidebar:not(.collapsed) .menu::before,
    #sidebar:not(.collapsed) details:has(> summary:is([data-tooltip="Products"],[data-tooltip="Accounting"]))::before {
        display: block; padding: 10px 12px 6px; color: var(--nav-muted);
        font-size: 10px; font-weight: 600; text-transform: uppercase;
    }
    #sidebar:not(.collapsed) .menu::before { content: "Workspace"; }
    #sidebar:not(.collapsed) details:has(> summary[data-tooltip="Products"])::before { content: "Inventory"; }
    #sidebar:not(.collapsed) details:has(> summary[data-tooltip="Accounting"])::before { content: "Finance"; }
</style>
