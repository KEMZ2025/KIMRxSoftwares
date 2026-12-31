<div class="rx-wordmark">
    <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true">
        <path fill="#23cfbd" d="M11 1h10v10h10v10H21v10H11V21H1V11h10z"/>
        <path stroke="white" stroke-width="2" fill="none" d="M1 16h9l3-6 5 12 3-6h10"/>
    </svg>
    KIM <b>Rx</b> <small>2027</small>
</div>
<style>
    #sidebar {
        background: #10263e !important;
        color: #f1f7fc !important;
        font-family: "Segoe UI", sans-serif;
        border-right: 1px solid #203954;
    }
    #sidebar .rx-wordmark {
        display: flex; align-items: center; gap: 6px; color: white;
        font-size: 23px; font-weight: 700; margin-bottom: 12px;
    }
    #sidebar .rx-wordmark b { color: #41e3cd; }
    #sidebar .rx-wordmark small {
        color: #cee4f6; font-size: 10px; border: 1px solid #537089;
        padding: 2px 5px; border-radius: 4px;
    }
    #sidebar .sidebar-header { margin-bottom: 10px; }
    #sidebar .brand h2 { font-size: 15px; letter-spacing: 0; color: white; }
    #sidebar .brand p { color: #cee1f1; }
    #sidebar .sidebar-identity { background: #193550; border-color: #2f4b65; border-radius: 8px; }
    #sidebar .sidebar-identity-copy strong { color: white; }
    #sidebar .sidebar-identity-copy :is(span,small) { color: #c7d9e8; }
    #sidebar .menu { gap: 3px; }
    #sidebar .menu-short { background: transparent; color: inherit; }
    #sidebar .sidebar-identity-short { color: white; }
    #sidebar .sidebar-toggle { background: #203d58; color: white; border-color: #36526b; }
    #sidebar .dropdown-links a { background: #193550; color: #dbeafa; }
    #sidebar .dropdown-links a:hover { background: #26506a !important; color: white !important; }
    #sidebar :is(.menu-link,.dropdown-summary) {
        background: transparent !important; color: #e3eef8 !important;
        border-radius: 7px; font-size: 14px; font-weight: 500;
        box-shadow: none !important; border-color: transparent !important;
    }
    #sidebar:not(.collapsed) :is(.menu-link,.dropdown-summary) { padding: 8px 12px; min-height: 40px; }
    #sidebar :is(.menu-link,.dropdown-summary):hover { background: #23435f !important; }
    #sidebar .menu .active-link, #sidebar .dropdown-links .active-sublink {
        background: #007d78 !important; color: white !important;
    }
    #sidebar:not(.collapsed) .menu::before,
    #sidebar:not(.collapsed) details:has(> summary:is([data-tooltip="Products"],[data-tooltip="Accounting"]))::before {
        display: block; padding: 13px 12px 7px; color: #a3bdd5;
        font-size: 10px; font-weight: 600; text-transform: uppercase;
    }
    #sidebar .menu::before { content: "Workspace"; }
    #sidebar details:has(> summary[data-tooltip="Products"])::before { content: "Inventory"; }
    #sidebar details:has(> summary[data-tooltip="Accounting"])::before { content: "Finance"; }
    #sidebar.collapsed :is(.menu,details)::before { content: none; }
</style>
