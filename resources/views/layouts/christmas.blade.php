@if (now('Africa/Kampala')->toDateString() >= '2026-12-01' && now('Africa/Kampala')->toDateString() <= '2027-01-02')
<style>
    #kr-holiday { display: contents; }
    #kr-holiday[hidden], #kr-lights[hidden], html.kr-holiday-ended #kr-greeting { display:none !important; }
    #kr-greeting {
        text-align:center; text-wrap:balance; color:#08764c;
        font:800 15px/1.4 system-ui,sans-serif; align-self:center;
    }
    #kr-holiday #kr-greeting { margin:10px 0 5px; font-size:13px; }
    .topbar > #kr-greeting { margin-top:8px; }
    @media (min-width:1201px) {
        .topbar:has(> #kr-greeting) {
            display:grid; grid-template-columns:minmax(0,1fr) minmax(280px,1fr);
            column-gap:16px;
        }
        .topbar > #kr-greeting { grid-column:2; grid-row:1 / span 2; margin:0; }
    }
    #kr-greeting small { display:block; margin-top:3px; color:#b12338; font-size:12px; font-weight:700; }
    html[data-theme="dark"] #kr-greeting { color:#8ae5bd; }
    html[data-theme="dark"] #kr-greeting small { color:#ffa3af; }
    @media (min-width:1201px) {
        :is(.dashboard-topbar,.desk-topbar) > #kr-greeting { flex:1 0 235px; }
    }
    @media (min-width:901px) and (max-width:1200px) {
        :is(.dashboard-topbar,.desk-topbar):has(> #kr-greeting) { flex-wrap:wrap; }
        :is(.dashboard-topbar,.desk-topbar) > #kr-greeting { flex-basis:100%; order:1; }
    }
    #kr-light-switch.kr-login-switch {
        display:flex; align-items:center; gap:6px; margin:4px auto; padding:6px;
        background:transparent; border:0; color:#38536b; font:500 13px system-ui; cursor:pointer;
    }
    #kr-light-switch svg { width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:1.8; }
    #kr-light-switch[aria-pressed="false"] svg { opacity:.5; }
    #kr-lights, #kr-lights * { pointer-events:none !important; user-select:none; }
    #kr-lights {
        position:fixed; inset:0; z-index:1000; overflow:hidden; contain:strict;
        display:flex; --drop:4px; --size:4px; opacity:.78;
    }
    #kr-lights.kr-full { --drop:12px; --size:7px; opacity:1; }
    #kr-lights .kr-loop { position:relative; flex:1; height:var(--drop); }
    #kr-lights svg { display:block; width:100%; height:100%; }
    #kr-lights .kr-bulb {
        position:absolute; width:var(--size); height:calc(var(--size) * 1.55);
        transform-origin:50% 0; border-radius:45% 45% 65% 65% / 35% 35% 80% 80%;
        background:radial-gradient(ellipse at 35% 35%, white 0%, currentColor 48%, #0004 130%), currentColor;
        box-shadow:0 0 5px currentColor, 0 0 11px currentColor;
        animation:kr-twinkle 3.2s ease-in-out infinite;
    }
    #kr-lights .kr-bulb::before {
        content:""; position:absolute; bottom:85%; left:15%; width:70%; height:34%;
        background:#244338; border-radius:1px;
    }
    #kr-lights .kr-flake {
        position:absolute; top:-24px; font:16px/1 "Segoe UI Symbol",sans-serif;
        animation:kr-fall linear infinite; opacity:.52;
    }
    #kr-lights:not(.kr-full) .kr-flake {
        color:#248fcb; opacity:.64; animation-name:kr-edge-fall;
    }
    html[data-theme="dark"] #kr-lights:not(.kr-full) .kr-flake { color:#bceaff; }
    #kr-lights .kr-flake.kr-ornament {
        font:17px/1 "Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji",sans-serif;
        animation-name:kr-sway; opacity:.84;
    }
    #kr-lights.kr-full .kr-ornament { font-size:21px; --drift:15px; }
    #kr-lights .kr-ornament.kr-gift { top:-38px; font-size:24px; }
    #kr-lights.kr-full .kr-ornament.kr-gift { font-size:30px; }
    @keyframes kr-sway {
        from { transform:translate(-50%,0) rotate(-12deg) }
        50% { transform:translate(calc(-50% + var(--drift,4px)),52vh) rotate(12deg) }
        to { transform:translate(-50%,calc(100vh + 48px)) rotate(-12deg) }
    }
    @keyframes kr-edge-fall {
        from { transform:translate(-50%,0) rotate(0deg) }
        50% { transform:translate(-20%,52vh) rotate(130deg) }
        to { transform:translate(-50%,calc(100vh + 48px)) rotate(300deg) }
    }
    @keyframes kr-twinkle {
        0%, 54%, 100% { opacity:1; }
        68%, 85% { opacity:0; }
    }
    @keyframes kr-fall {
        from { transform:translate(-18px,0) rotate(0deg) }
        50% { transform:translate(28px,52vh) rotate(130deg) }
        to { transform:translate(-10px,calc(100vh + 48px)) rotate(300deg) }
    }
    @media (prefers-reduced-motion: reduce) {
        #kr-lights .kr-bulb { animation:none; }
        #kr-lights .kr-flake { display:none; }
    }
    @media (max-width:600px) {
        #kr-lights.kr-full { --drop:7px; --size:5px; }
        #kr-lights .kr-ornament.kr-gift { font-size:20px; }
        #kr-lights.kr-full .kr-ornament.kr-gift { font-size:25px; }
        #kr-lights .kr-flake:not(.kr-gift):nth-child(even),
        #kr-lights .kr-desktop-gift { display:none; }
    }
    @media print { #kr-holiday, #kr-lights, #kr-greeting { display:none !important; } }
</style>
<div id="kr-holiday" hidden>
    @push('christmas-greeting')
        <div id="kr-greeting">
            <span aria-hidden="true">🎄</span> MERRY CHRISTMAS AND A PROSPEROUS 2027! <span aria-hidden="true">🎁</span>
            <small>FROM KIM DIGICORE LIMITED</small>
        </div>
    @endpush
    @if ($onLogin)
        @stack('christmas-greeting')
    @endif
    <button type="button" id="kr-light-switch" class="{{ $onLogin ? 'kr-login-switch' : 'menu-link menu-button' }}"
            aria-label="Christmas lights" data-tooltip="Christmas lights" aria-pressed="true">
        <span class="{{ $onLogin ? '' : 'menu-short' }}" aria-hidden="true">
            <svg viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                <path d="M15 14c.2-1 .7-1.7 1.5-2.5A6.5 6.5 0 1 0 7.5 12c.7.7 1.3 1.5 1.5 2.5M9 18h6M10 22h4"/>
            </svg>
        </span>
        <span class="{{ $onLogin ? '' : 'menu-label' }}">Christmas lights: <span id="kr-state"></span></span>
    </button>
</div>
<script>
(() => {
    const panel = document.getElementById('kr-holiday');
    const button = document.getElementById('kr-light-switch');
    const greeting = @json($onLogin || request()->routeIs('dashboard'));
    const key = 'kimrx:christmas:2026';
    const end = Date.parse('2027-01-03T00:00:00+03:00');
    const layer = document.createElement('div');
    layer.id = 'kr-lights';
    layer.setAttribute('aria-hidden', 'true');
    if (greeting) layer.className = 'kr-full';
    const colors = ['#ff364d','#ffb300','#00bf80','#4196ff','#ffbf38'];
    const loops = Math.max(2, Math.min(9, Math.round(innerWidth / 290)));
    for (let i = 0; i < loops; i++) {
        const loop = document.createElement('div');
        loop.className = 'kr-loop';
        loop.innerHTML = '<svg viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0 0 Q50 192 100 0" fill="none" stroke="#25493e" stroke-width="1.4" vector-effect="non-scaling-stroke"/></svg>';
        for (let n = 0; n < 8; n++) {
            const bulb = document.createElement('span');
            const x = (n + .5) / 8;
            bulb.className = 'kr-bulb';
            Object.assign(bulb.style, {
                left: x * 100 + '%', top: 'calc(' + 384*x*(1-x) + '% + 1px)',
                transform: 'translateX(-50%) rotate(' + (x-.5)*38 + 'deg)',
                color: colors[(8*i+n) % colors.length]
            });
            loop.append(bulb);
        }
        layer.append(loop);
    }
    // Keep both edges populated when the mobile layout hides alternate flakes.
    const edges = [3, 7, 96, 92, 10, 4, 90, 97];
    const ornaments = ['🎄','🧑‍🎄'];
    const gifts = greeting ? [1, 6, 11] : [1, 6];
    const slots = greeting ? [3, 8, 14] : [2, 5];
    const count = greeting ? 16 : edges.length;
    for (let i = 0; i < count; i++) {
        const flake = document.createElement('span');
        flake.className = 'kr-flake';
        let icon = slots.indexOf(i);
        if (gifts.includes(i)) {
            flake.classList.add('kr-ornament', 'kr-gift');
            if (i === 6) flake.classList.add('kr-desktop-gift');
            flake.textContent = '🎁';
        } else if (icon >= 0) {
            flake.classList.add('kr-ornament');
            flake.textContent = ornaments[icon % ornaments.length];
            // Change the icon only between passes, while it is off screen.
            flake.addEventListener('animationiteration', () => {
                icon = (icon + 1) % ornaments.length;
                flake.textContent = ornaments[icon];
            });
        } else {
            flake.textContent = greeting ? ['\u2744','\u2726','\u2740'][i%3] : '\u2744';
            if (greeting) flake.style.color = ['#73bae4','#db9e12','#ef8091'][i%3];
        }
        const duration = 15 + i%6;
        Object.assign(flake.style, {
            left: (greeting ? (i+.5)*100/count : edges[i]) + '%',
            animationDuration: duration + 's', animationDelay: -duration*(i+.5)/count + 's'
        });
        layer.append(flake);
    }
    function show(enabled) {
        layer.hidden = !enabled;
        button.setAttribute('aria-pressed', String(enabled));
        document.getElementById('kr-state').textContent = enabled ? 'On' : 'Off';
    }
    button.addEventListener('click', () => {
        show(layer.hidden);
        try { localStorage.setItem(key, layer.hidden ? 'off' : 'on'); } catch {}
    });
    let timer;
    function refresh() {
        clearTimeout(timer);
        const remaining = end - Date.now();
        if (remaining <= 0) {
            document.documentElement.classList.add('kr-holiday-ended');
            panel.hidden = layer.hidden = true;
            return;
        }
        try { show(localStorage.getItem(key) !== 'off'); } catch { show(!layer.hidden); }
        panel.hidden = false;
        timer = setTimeout(refresh, Math.min(remaining, 86400000));
    }
    refresh();
    document.body.append(layer);
    window.addEventListener('pageshow', refresh);
    window.addEventListener('storage', e => { if (e.key === key) refresh(); });
})();
</script>
@endif
