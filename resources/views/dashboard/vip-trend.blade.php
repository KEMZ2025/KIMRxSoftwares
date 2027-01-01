@php
    $today = today();
    $windows = [7, 14, 30];
    $selectedDays = $filters['period'] === 'today' ? 7 : null;
    foreach ($windows as $days) {
        if ($filters['date_to'] === $today->toDateString() &&
            $filters['date_from'] === $today->copy()->subDays($days - 1)->toDateString()) {
            $selectedDays = $days;
        }
    }
@endphp
<div class="rx-trend-head">
    <h2 class="panel-title">Sales vs Purchases</h2>
    <div class="rx-trend-key"><i></i>Sales<i></i>Purchases</div>
    <label class="rx-trend-period" title="{{ $trendChart['subtitle'] }}. Changing this range updates the dashboard.">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v5m10-5v5M3 11h18"/>
        </svg>
        <select id="rxTrendPeriod" aria-label="Dashboard date range">
            @if (!$selectedDays)
                <option selected disabled>{{ $filters['period'] === 'custom' ? 'Custom Range' : ($filters['period'] === 'this_week' ? 'This Week' : 'This Month') }}</option>
            @endif
            @foreach ($windows as $days)
                <option value="{{ route('dashboard', ['period' => 'custom', 'date_from' => $today->copy()->subDays($days - 1)->toDateString(), 'date_to' => $today->toDateString()]) }}" @selected($selectedDays === $days)>Last {{ $days }} days</option>
            @endforeach
        </select>
    </label>
</div>
<div class="rx-plot">
    <svg id="trendChart" tabindex="0" role="slider" aria-label="Sales and purchases in UGX, {{ $trendChart['subtitle'] }}" aria-valuemin="1"></svg>
    <output hidden></output>
</div>
<script>
(() => {
    const {labels, sales, purchases} = @json($trendChart);
    const svg = document.getElementById('trendChart');
    const tip = svg.nextElementSibling;
    document.getElementById('rxTrendPeriod').addEventListener('change', event => location.assign(event.target.value));
    const last = labels.length - 1;
    if (last < 0) return;

    const money = new Intl.NumberFormat('en-UG', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const compact = new Intl.NumberFormat('en', {notation: 'compact', maximumSignificantDigits: 3});
    const peak = Math.max(1, ...sales, ...purchases);
    const scale = 10 ** Math.floor(Math.log10(peak / 4));
    const step = [1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5, 10].find(n => n * scale >= peak / 4) * scale;
    const top = 16, bottom = 198;
    const y = value => bottom - value / (step * 4) * (bottom - top);
    const left = 48;
    let spacing, current = last;
    const x = i => left + spacing * i;

    // Horizontal tangents at turning points prevent invented peaks between dates.
    function curve(values) {
        const points = values.map(y);
        const slopes = points.map((v, i) => {
            const a = v - points[i - 1], b = points[i + 1] - v;
            return a * b > 0 ? 2 * a * b / (a + b) : 0;
        });
        let line = 'M' + left + ' ' + points[0];
        for (let i = 1; i <= last; i++) {
            line += ' C' + (x(i - 1) + spacing / 3) + ' ' + (points[i - 1] + slopes[i - 1] / 3)
                + ' ' + (x(i) - spacing / 3) + ' ' + (points[i] - slopes[i] / 3)
                + ' ' + x(i) + ' ' + points[i];
        }
        return line;
    }
    function inspect(index, visible = true) {
        current = Math.max(0, Math.min(last, index));
        const summary = labels[current] + '\nSales: UGX ' + money.format(sales[current])
            + '\nPurchases: UGX ' + money.format(purchases[current]);
        svg.setAttribute('aria-valuenow', current + 1);
        svg.setAttribute('aria-valuetext', summary);
        const guide = svg.querySelector('.rx-guide');
        guide.setAttribute('visibility', visible ? 'visible' : 'hidden');
        guide.setAttribute('transform', 'translate(' + x(current) + ' 0)');
        tip.hidden = !visible;
        tip.textContent = summary;
        tip.style.left = Math.max(0, Math.min(svg.clientWidth - tip.offsetWidth,
            x(current) > svg.clientWidth / 2 ? x(current) - tip.offsetWidth - 10 : x(current) + 10)) + 'px';
    }

    function render() {
        const width = svg.clientWidth;
        if (!width) return;
        const right = width - 25;
        spacing = (right - left) / Math.max(1, last);
        const stride = Math.max(1, Math.ceil(60 / Math.max(1, spacing)));
        let markup = `<defs><linearGradient id="rxFill" x2="0" y2="100%">
            <stop stop-color="#008f86" stop-opacity=".18"/>
            <stop offset="100%" stop-color="#008f86" stop-opacity=".015"/>
        </linearGradient></defs>`;
        for (let i = 0; i <= 4; i++) {
            const row = y(i * step);
            markup += `<line x1="38" x2="${width - 4}" y1="${row}" y2="${row}"/>
                <text x="0" y="${row + 4}">${compact.format(i * step)}</text>`;
        }
        labels.forEach((label, i) => {
            if (i === last || (i % stride === 0 && last - i >= stride)) {
                markup += `<text x="${x(i)}" y="226" text-anchor="middle">${label}</text>`;
            }
        });
        const line = curve(sales);
        markup += `<path d="${line} L${right} ${bottom} L${left} ${bottom} Z" fill="url(#rxFill)"/>`;
        for (const [values, path, color] of [[purchases, curve(purchases), '#ef9839'], [sales, line, '#008f86']]) {
            markup += `<path d="${path}" stroke="${color}" stroke-width="2.8" fill="none"/>`;
            values.forEach((value, i) => {
                markup += `<circle cx="${x(i)}" cy="${y(value)}" r="${spacing < 12 ? 2 : 3.7}"
                    fill="var(--panel-bg)" stroke="${color}" stroke-width="2"/>`;
            });
        }
        svg.innerHTML = markup + `<line class="rx-guide" y1="${top}" y2="${bottom}"/>`;
        svg.setAttribute('aria-valuemax', last + 1);
        inspect(current, !tip.hidden);
    }

    function point(event) {
        inspect(Math.round((event.clientX - svg.getBoundingClientRect().left - left) / spacing));
    }
    svg.addEventListener('pointermove', point);
    svg.addEventListener('pointerdown', point);
    svg.addEventListener('pointerleave', event => {
        if (event.pointerType !== 'touch') inspect(current, false);
    });
    svg.addEventListener('focus', () => inspect(current));
    svg.addEventListener('blur', () => inspect(current, false));
    svg.addEventListener('keydown', event => {
        const keys = {ArrowLeft: current - 1, ArrowDown: current - 1, ArrowRight: current + 1, ArrowUp: current + 1, Home: 0, End: last};
        if (event.key === 'Escape') inspect(current, false);
        if (Object.hasOwn(keys, event.key)) {
            event.preventDefault();
            inspect(keys[event.key]);
        }
    });
    render();
    new ResizeObserver(render).observe(svg);
})();
</script>
