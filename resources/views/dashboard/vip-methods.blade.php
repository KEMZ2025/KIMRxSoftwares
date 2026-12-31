@php
    $palette = ['#00897e', '#f2ad24', '#f66b74', '#487bf0', '#9badbf'];
    $drawRing = $totalReceived > 0 && collect($moneyByMethod)->min('amount') >= 0;
    $offset = 0;
@endphp
<article class="panel rx-methods">
    <h2 class="panel-title">Money Received By Method</h2>
    <div class="rx-breakdown">
        <div class="rx-total">
            <svg viewBox="0 0 100 100" aria-hidden="true">
                <circle cx="50" cy="50" r="43" stroke="var(--rx-line)" />
                @if ($drawRing)
                    @foreach ($moneyByMethod as $method)
                        @php($share = 100 * (float) $method['amount'] / $totalReceived)
                        <circle cx="50" cy="50" r="43" pathLength="100" stroke="{{ $palette[$loop->index % count($palette)] }}"
                            stroke-dasharray="{{ $share }} 100" stroke-dashoffset="{{ -$offset }}" />
                        @php($offset += $share)
                    @endforeach
                @endif
            </svg>
            <span>Received<strong>{{ number_format((float) $totalReceived, 2) }}</strong></span>
        </div>
        <div class="rx-legend">
            @foreach ($moneyByMethod as $method)
                <div><span><i style="background:{{ $palette[$loop->index % count($palette)] }}"></i>{{ $method['label'] }}</span>
                    <strong>{{ number_format((float) $method['amount'], 2) }}</strong>
                </div>
            @endforeach
        </div>
    </div>
    <footer>Previous Credit Collected <strong>{{ number_format((float) ($financeMap['Previous Credit Collected']['value'] ?? 0), 2) }}</strong></footer>
</article>
