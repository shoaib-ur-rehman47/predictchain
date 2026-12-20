<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'PredictChain report' }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #0b0908; }
        h1 { font-size: 22px; text-transform: uppercase; margin: 0 0 4px; }
        h2 { font-size: 14px; text-transform: uppercase; margin: 18px 0 6px; border-bottom: 2px solid #0b0908; padding-bottom: 4px; }
        p.meta { color: #555; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #0b0908; padding: 5px 8px; text-align: left; }
        th { background: #c9a35c; }
        td.num, th.num { text-align: right; }
    </style>
</head>
<body>
    <h1>PredictChain — {{ $title ?? 'Report' }}</h1>
    <p class="meta">{{ $from->format('j M Y') }} → {{ $to->format('j M Y') }} · Generated {{ now()->format('j M Y, H:i') }} · {{ config('predictchain.currency', 'PKR') }}</p>

    @if (isset($byDay))
        <h2>Sales by day</h2>
        <table>
            <thead><tr><th>Date</th><th class="num">Orders</th><th class="num">Revenue</th><th class="num">AOV</th></tr></thead>
            <tbody>
                @foreach ($byDay as $row)
                    <tr><td>{{ $row['date'] }}</td><td class="num">{{ $row['orders'] }}</td><td class="num">{{ money($row['revenue_minor']) }}</td><td class="num">{{ money($row['aov_minor']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (isset($byItem))
        <h2>Top items</h2>
        <table>
            <thead><tr><th>Item</th><th class="num">Quantity</th><th class="num">Revenue</th></tr></thead>
            <tbody>
                @foreach ($byItem as $row)
                    <tr><td>{{ $row['item'] }}</td><td class="num">{{ $row['quantity'] }}</td><td class="num">{{ money($row['revenue_minor']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (isset($byChannel))
        <h2>By channel</h2>
        <table>
            <thead><tr><th>Channel</th><th class="num">Orders</th><th class="num">Revenue</th><th class="num">AOV</th></tr></thead>
            <tbody>
                @foreach ($byChannel as $row)
                    <tr><td>{{ str_replace('_', ' ', $row['channel']) }}</td><td class="num">{{ $row['orders'] }}</td><td class="num">{{ money($row['revenue_minor']) }}</td><td class="num">{{ money($row['aov_minor']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (isset($tax))
        <h2>Tax</h2>
        <table>
            <thead><tr><th>Rate</th><th class="num">Taxable sales</th><th class="num">Tax collected</th></tr></thead>
            <tbody>
                @foreach ($tax['by_rate'] as $row)
                    <tr><td>{{ $row['rate_percent'] }}%</td><td class="num">{{ money($row['taxable_minor']) }}</td><td class="num">{{ money($row['tax_minor']) }}</td></tr>
                @endforeach
                <tr><td><strong>Total ({{ $tax['orders'] }} orders)</strong></td><td class="num"><strong>{{ money($tax['taxable_sales_minor']) }}</strong></td><td class="num"><strong>{{ money($tax['tax_collected_minor']) }}</strong></td></tr>
            </tbody>
        </table>
    @endif
</body>
</html>
