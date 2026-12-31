<style>
    body {
        --rx-line: #dbe5ee;
        --rx-accent: #007d78;
        --rx-pale: #dcf5f0;
        --panel-bg: #fff;
        --text-main: #102942;
        --text-soft: #506781;
        background: #f4f7fa;
        font-family: "Segoe UI", sans-serif;
    }
    html[data-theme="dark"] body {
        --rx-line: #384d60;
        --rx-accent: #56decc;
        --rx-pale: #153f42;
        --panel-bg: #142539;
        --text-main: #eef6ff;
        --text-soft: #b3c6da;
        background: #0c1828;
    }
    #mainContent {
        display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(380px, 1fr);
        gap: 18px; align-content: start; min-width: 0;
        color: var(--text-main); font-variant-numeric: tabular-nums;
        container-type: inline-size;
    }
    #mainContent :is(.overview-grid,.middle-grid,.table-grid) { display: contents; }
    #mainContent :is(.dashboard-topbar,details,.report-panel,.insight-panel,.table-grid > article:last-child) { grid-column: 1 / -1; }
    #mainContent .middle-grid > article { order: 1; }
    .rx-methods { order: 2; }
    #mainContent .table-grid > article:first-child { order: 3; }
    #mainContent .summary-panel { order: 4; }
    #mainContent .insight-panel { order: 5; }
    #mainContent .table-grid > article:last-child { order: 6; }
    #mainContent > .app-shell-footer { order: 7; grid-column: 1 / -1; }
    #mainContent :is(.dashboard-topbar,.panel,.finance-card) {
        min-width: 0; background: var(--panel-bg); border: 1px solid var(--rx-line);
        border-radius: 8px; box-shadow: none; padding: 18px; margin: 0;
    }
    #mainContent :is(.panel-title,.topbar-title h1,.card-label,.card-value,.field label) {
        color: var(--text-main); letter-spacing: 0; text-transform: none;
    }
    #mainContent .panel-title { font-size: 17px; }
    #mainContent .topbar-title h1 { font-size: 26px; }
    #mainContent :is(.panel-head,.summary-head,.dashboard-topbar) { flex-wrap: wrap; gap: 8px; }
    #mainContent :is(.report-head,.panel-kicker,.summary-head .panel-subtitle,.table-grid .panel-subtitle,
        .middle-grid > article .meta-pill,.insight-panel .panel-subtitle,.summary-card::before) { display: none; }
    #mainContent .report-panel {
        display: flex; align-items: end; flex-wrap: wrap; gap: 14px; padding: 0;
        border: 0; background: transparent !important; box-shadow: none; color: var(--text-main);
    }
    #mainContent :is(.preset-grid,.report-custom-grid,.report-actions) { margin: 0; gap: 6px; }
    #mainContent .preset-grid { flex: 1 1 350px; }
    #mainContent .report-custom-grid { flex: 1 1 285px; }
    #mainContent :is(.preset-btn,.field input,.apply-btn,.reset-link) {
        height: 38px; border-radius: 6px; font-size: 13px; font-weight: 600;
        padding: 0 8px; background: var(--panel-bg); border: 1px solid var(--rx-line);
        color: var(--text-main); min-width: 0; box-shadow: none;
    }
    #mainContent .field input::-webkit-calendar-picker-indicator { filter: none; }
    html[data-theme="dark"] #mainContent .field input { color-scheme: dark; }
    #mainContent .reset-link { display: inline-flex; align-items: center; }
    #mainContent .preset-btn:is(.active,:hover), #mainContent .reset-link:hover {
        color: var(--rx-accent); background: var(--rx-pale); border-color: var(--rx-accent);
    }
    #mainContent .apply-btn { background: #007d78; color: white; }
    .rx-metrics { flex: 1 0 100%; min-width: 0; display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: 14px; }
    .rx-metrics article > div { display: flex; gap: 9px; align-items: center; font-size: 14px; }
    .rx-metrics strong { display: block; font-size: 23px; margin: 10px 0 3px; overflow-wrap: anywhere; }
    .rx-metrics small, .rx-methods footer, .rx-total span { color: var(--text-soft); font-size: 12px; }
    .rx-metrics i {
        display: grid; place-items: center; flex: none; width: 32px; height: 32px;
        border-radius: 7px; color: #007d78; background: #e5f6f4;
        --icon: url('{{ asset('vendor/lucide-dashboard/hand-coins.svg') }}');
    }
    .rx-metrics article:nth-child(2) i { background: #edf3ff; color: #396cec; --icon: url('{{ asset('vendor/lucide-dashboard/truck.svg') }}'); }
    .rx-metrics article:nth-child(3) i { background: #f5efff; color: #8752d6; }
    .rx-metrics article:nth-child(4) i { background: #fff2e0; color: #c15b00; --icon: url('{{ asset('vendor/lucide-dashboard/clock-3.svg') }}'); }
    .rx-metrics i::before { content: ""; width: 18px; height: 18px; background: currentColor; mask: var(--icon) center / contain no-repeat; }
    #mainContent .chart-shell { height: auto; background: none; padding: 0; border: none; overflow-x: auto; }
    #trendChart { min-width: 460px; }
    #trendChart text { fill: var(--text-soft); font-size: 14px; }
    #trendChart line { stroke: var(--rx-line); stroke-dasharray: 4 4; }
    #trendChart path:last-of-type { stroke: #00897e; }
    #trendChart path:nth-of-type(2) { fill: rgba(0,137,126,.09); }
    #trendChart circle:first-child { fill: #00897e; }
    .rx-methods { display: flex; flex-direction: column; }
    .rx-breakdown { flex: 1; display: flex; align-items: center; flex-wrap: wrap; gap: 16px; padding: 16px 0; }
    .rx-total { width: 154px; margin: auto; position: relative; }
    .rx-total svg { display: block; width: 100%; transform: rotate(-90deg); fill: none; stroke-width: 11; }
    .rx-total span { position: absolute; inset: 14%; display: grid; align-content: center; text-align: center; }
    .rx-total strong { font-size: 13px; overflow-wrap: anywhere; }
    .rx-methods strong { color: var(--text-main); }
    .rx-legend { flex: 1 1 165px; display: grid; gap: 12px; font-size: 13px; }
    .rx-legend > div, .rx-methods footer { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 5px; }
    .rx-legend i { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 6px; }
    .rx-methods footer { padding-top: 15px; border-top: 1px solid var(--rx-line); }
    #mainContent .summary-grid { grid-template-columns: repeat(2,minmax(0,1fr)); gap: 0; }
    #mainContent .summary-card {
        display: flex; align-items: center; gap: 10px; min-height: 0; padding: 12px 4px;
        background: none; border: none; border-top: 1px solid var(--rx-line); border-radius: 0; box-shadow: none;
    }
    #mainContent .summary-icon { height: 34px; width: 34px; border-radius: 7px; }
    #mainContent .card-value { font-size: 19px; margin: 3px 0; overflow-wrap: anywhere; }
    #mainContent .card-label { font-size: 13px; }
    #mainContent .finance-grid { grid-template-columns: repeat(auto-fit,minmax(min(100%,260px),1fr)); }
    #mainContent .table-wrap { min-width: 0; overflow: auto; border-radius: 6px; }
    #mainContent .table-grid article:first-child table { min-width: 0; }
    @container (max-width: 970px) {
        .rx-metrics { grid-template-columns: repeat(2,minmax(0,1fr)); }
    }
    @media (max-width: 1200px) {
        #mainContent { grid-template-columns: minmax(0,1fr); }
    }
    @container (max-width: 580px) {
        #mainContent .panel { padding: 12px; }
        #mainContent .preset-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .rx-metrics { gap: 8px; }
        .rx-metrics strong { font-size: 17px; }
        .rx-metrics article > div { font-size: 12px; gap: 4px; }
        #mainContent .summary-card { flex-wrap: wrap; }
    }
    @container (max-width: 360px) {
        .rx-metrics { grid-template-columns: minmax(0,1fr); }
    }
</style>
