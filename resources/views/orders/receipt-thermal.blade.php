<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Receipt {{ $order->order_number }}</title>
<style>
  /* 80mm thermal receipt. Plain tables only — no flex/grid — so the same
     markup prints from the browser and renders in DomPDF. */
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: "Courier New", monospace; font-size: 12px; color: #000; width: 72mm; margin: 0 auto; padding: 4mm 2mm; }
  h1 { font-size: 16px; text-align: center; letter-spacing: 1px; }
  .center { text-align: center; }
  .small { font-size: 10px; }
  .token { font-size: 28px; font-weight: bold; text-align: center; border: 2px solid #000; padding: 4px; margin: 6px 0; }
  hr { border: none; border-top: 1px dashed #000; margin: 6px 0; }
  table { width: 100%; border-collapse: collapse; }
  td { vertical-align: top; padding: 1px 0; }
  td.qty { width: 12%; }
  td.amt { width: 24%; text-align: right; }
  .totals td { padding: 2px 0; }
  .totals td:last-child { text-align: right; }
  .grand { font-size: 15px; font-weight: bold; }
  .note { font-size: 10px; font-style: italic; }
  @media print { body { width: 72mm; } }
</style>
</head>
<body>
  <h1>{{ $branch?->name ?? config('predictchain.name') }}</h1>
  <p class="center small">{{ $branch?->address }}{{ $branch?->phone ? ' · '.$branch->phone : '' }}</p>
  <p class="center small">Order {{ $order->order_number }} · {{ $printed_at->format('d M Y, h:i A') }}</p>
  @if ($order->token_number)
    <p class="token">TOKEN {{ $order->token_number }}</p>
  @endif
  <p class="small">
    Channel: {{ ucfirst(str_replace('_', ' ', $order->channel->value)) }} ·
    {{ ucfirst($order->fulfillment->value) }}
    @if ($order->table) · Table {{ $order->table->number }} @endif
    <br>
    @if ($order->customer_name) Customer: {{ $order->customer_name }} @endif
    @if ($order->customer_phone) · {{ $order->customer_phone }} @endif
  </p>
  <hr>
  <table>
    @foreach ($items as $line)
      <tr>
        <td class="qty">{{ $line->quantity }}x</td>
        <td>{{ $line->name }}</td>
        <td class="amt">{{ number_format($line->line_total_minor / 100, 2) }}</td>
      </tr>
      @foreach ($line->addons as $addon)
        <tr><td></td><td class="small">+ {{ $addon->name }} x{{ $addon->quantity }}</td><td class="amt small">{{ number_format($addon->price_minor * $addon->quantity / 100, 2) }}</td></tr>
      @endforeach
      @if ($line->removed_ingredients)<tr><td></td><td class="note">No: {{ implode(', ', (array) $line->removed_ingredients) }}</td><td></td></tr>@endif
      @if ($line->special_note)<tr><td></td><td class="note">{{ $line->special_note }}</td><td></td></tr>@endif
    @endforeach
  </table>
  <hr>
  <table class="totals">
    <tr><td>Subtotal</td><td>{{ number_format($order->subtotal_minor / 100, 2) }}</td></tr>
    @if ($order->discount_minor > 0)<tr><td>Discount</td><td>-{{ number_format($order->discount_minor / 100, 2) }}</td></tr>@endif
    @if ($order->service_charge_minor > 0)<tr><td>Service charge</td><td>{{ number_format($order->service_charge_minor / 100, 2) }}</td></tr>@endif
    <tr><td>Tax</td><td>{{ number_format($order->tax_minor / 100, 2) }}</td></tr>
    @if ($order->delivery_fee_minor > 0)<tr><td>Delivery</td><td>{{ number_format($order->delivery_fee_minor / 100, 2) }}</td></tr>@endif
    <tr class="grand"><td>TOTAL ({{ config('predictchain.currency', 'PKR') }})</td><td>{{ number_format($order->total_minor / 100, 2) }}</td></tr>
  </table>
  <hr>
  @foreach ($payments as $payment)
    <p class="small">{{ ucfirst($payment->method->value) }} — {{ number_format($payment->amount_minor / 100, 2) }} ({{ $payment->status->value }})</p>
  @endforeach
  @if ($balance_minor > 0)<p><strong>Balance due: {{ number_format($balance_minor / 100, 2) }}</strong></p>@endif
  @if ($order->special_note)<p class="note">Note: {{ $order->special_note }}</p>@endif
  <hr>
  <p class="center small">Thank you — hot food, honest prices.<br>Cashier: {{ $order->salesperson?->name ?? 'Counter' }}</p>
  <script>
    if (new URLSearchParams(location.search).get('autoprint') === '1') { window.print(); }
  </script>
</body>
</html>
