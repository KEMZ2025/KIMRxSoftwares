<div class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Direction</th><th>Reason</th><th class="amount text-right">Inventory Impact</th><th class="amount text-right">Loss Posted</th></tr></thead>
        <tbody>
            @forelse($adjustmentBreakdown as $row)
                <tr>
                    <td>{{ $row['direction'] }}</td>
                    <td>{{ $row['reason'] }}</td>
                    <td class="amount text-right">{{ number_format($row['direction_key'] === 'increase' ? $row['value'] : -$row['value'], 2) }}</td>
                    <td class="amount text-right">{{ number_format($row['loss_value'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No adjustments in this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
