<div class="rx-wordmark">
    <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true">
        <path fill="#00a795" d="M11 1h10v10h10v10H21v10H11V21H1V11h10z"/>
        <path stroke="white" stroke-width="2" fill="none" d="M1 16h9l3-6 5 12 3-6h10"/>
    </svg>
    KIM <b>Rx</b> <small>2027</small>
</div>
<div class="rx-pharmacy">
    <img src="{{ asset('images/vip-sidebar-logo.jpg') }}" alt="" width="42" height="42">
    <div>
        <h2>VIP Pharmacy</h2>
        <small>More than just Medicines</small>
        <p>{{ $displayBranchName }}</p>
    </div>
</div>
<style>
    #sidebar {
        --nav-bg: #effaf7;
        --nav-ink: #18334b;
        --nav-muted: #50677c;
        --nav-icon: #006b61;
        --nav-hover: #d9f3ec;
        --nav-edge: #cedee3;
        --nav-head: #fff;
        background: linear-gradient(var(--nav-head) 64px, var(--nav-bg) 64px) !important;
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
        --nav-hover: #244561;
        --nav-edge: #345069;
        --nav-head: #10263e;
    }
    #sidebar .sidebar-header { gap: 4px; align-items: start; margin-bottom: 13px; }
    #sidebar .sidebar-toggle-inline { margin-top: 4px; }
    #sidebar .rx-wordmark {
        display: flex; align-items: center; gap: 5px; color: var(--nav-ink);
        font-size: 21px; font-weight: 700; padding: 22px 16px 12px;
        margin: -18px -16px 12px; border-bottom: 1px solid var(--nav-edge);
    }
    #sidebar.collapsed:not(.mobile-open) { background: var(--nav-bg) !important; }
    html[data-theme="light"] #sidebar .menu-link:not(.active-link) .menu-short img { filter: none !important; }
    #sidebar .rx-wordmark b { color: var(--nav-icon); }
    #sidebar .rx-wordmark small {
        font-size: 10px; color: var(--nav-muted); border: 1px solid var(--nav-edge);
        padding: 2px 4px; border-radius: 4px;
    }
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
    #sidebar :is(.menu-link,.dropdown-summary,.dropdown-links a):hover {
        background: var(--nav-hover) !important; color: var(--nav-ink) !important;
    }
    #sidebar .menu .active-link, #sidebar .menu .dropdown-links .active-sublink {
        background: #006b61 !important; color: white !important;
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
