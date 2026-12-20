<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Kitchen ticket {{ $order->order_number }}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: Arial, Helvetica, sans-serif; color: #000; width: 72mm; margin: 0 auto; padding: 4mm 2mm; }
  h1 { font-size: 22px; text-align: center; }
  .big { font-size: 20px; font-weight: bold; text-align: center; border: 3px solid #000; padding: 6px; margin: 8px 0; }
  .meta { font-size: 13px; text-align: center; }
  hr { border: none; border-top: 2px dashed #000; margin: 8px 0; }
  .line { font-size: 16px; font-weight: bold; margin: 6px 0; }
  .sub { font-size: 13px; margin-left: 14px; }
  .warn { font-size: 14px; font-weight: bold; color: #b00; margin-left: 14px; }
  .note { font-size: 14px; font-style: italic; margin: 6px 0; }
  @media print { body { width: 72mm; } }
</style>
</head>
<body>
  <h1>KITCHEN — {{ $order->order_number }}</h1>
  <p class="meta">{{ $printed_at->format('h:i A, d M Y') }} · {{ ucfirst(str_replace('_', ' ', $order->channel->value)) }}</p>
  @if ($order->table)<p class="big">TABLE {{ $order->table->number }}</p>@endif
  @if ($order->token_number)<p class="big">TOKEN {{ $order->token_number }}</p>@endif
  <hr>
  @foreach ($items as $line)
    <p class="line">{{ $line->quantity }}x {{ $line->name }}</p>
    @foreach ($line->addons as $addon)
      <p class="sub">+ {{ $addon->name }} x{{ $addon->quantity }}</p>
    @endforeach
    @if ($line->removed_ingredients)<p class="warn">NO: {{ implode(', ', (array) $line->removed_ingredients) }}</p>@endif
    @if ($line->special_note)<p class="warn">NOTE: {{ $line->special_note }}</p>@endif
  @endforeach
  @if ($order->special_note)<hr><p class="note">Order note: {{ $order->special_note }}</p>@endif
  <hr>
  <p class="meta">No prices on this ticket. Bump when ready.</p>
</body>
</html>
