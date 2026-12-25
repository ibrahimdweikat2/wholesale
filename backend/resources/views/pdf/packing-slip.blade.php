<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Packing list</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 0; }
        h1 { font-size: 22px; margin: 0; }
        .muted { color: #5E5E5A; }
        .row { width: 100%; }
        .box { border: 1px solid #E6E6E2; border-radius: 8px; padding: 10px 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th { text-align: left; font-size: 9px; letter-spacing: 1px; color: #5E5E5A; border-bottom: 1px solid #111; padding: 6px 4px; }
        td { border-bottom: 1px solid #E6E6E2; padding: 7px 4px; vertical-align: top; }
        .qty { font-size: 14px; font-weight: bold; text-align: center; width: 80px; }
        .check { width: 24px; }
        .check span { display: inline-block; width: 12px; height: 12px; border: 1px solid #111; }
        .next { page-break-before: always; }
        .pick { font-size: 10px; color: #3D3D3A; margin-top: 2px; }
    </style>
</head>
<body>
@foreach ($orders as $order)
<div class="{{ $loop->first ? '' : 'next' }}">
    <table class="row" style="margin-top:0">
        <tr>
            <td style="border:none;padding:0">
                <img src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(resource_path('images/logo-print.jpg'))) }}" alt="AMANA" style="width:200px;height:64px;margin-bottom:6px">
                <div class="muted">{{ settings('store.legal_name') }} · {{ settings('store.warehouse_location') }}</div>
            </td>
            <td style="border:none;padding:0;text-align:right">
                <h1>Packing list</h1>
                <div><b>{{ $order->number }}</b> · placed {{ $order->placed_at->format('M j, Y') }}</div>
                <div class="muted">{{ $order->shipping_method->label() }}{{ $order->po_number ? ' · PO '.$order->po_number : '' }}</div>
            </td>
        </tr>
    </table>

    <table class="row" style="margin-top:14px">
        <tr>
            <td style="border:none;padding:0 8px 0 0;width:50%">
                <div class="box">
                    <div class="muted" style="font-size:9px;letter-spacing:1px">{{ $order->isPickup() ? 'PICKUP FOR' : 'SHIP TO' }}</div>
                    <b>{{ $order->company->display_name }}</b><br>
                    @if ($order->isPickup())
                        Pickup at {{ settings('store.warehouse_location') }}
                    @else
                        {{ $order->ship_to['recipient'] ?? '' }}<br>
                        {{ $order->ship_to['line1'] ?? '' }}{{ ! empty($order->ship_to['line2']) ? ', '.$order->ship_to['line2'] : '' }}<br>
                        {{ $order->ship_to['city'] ?? '' }}, {{ $order->ship_to['state'] ?? '' }} {{ $order->ship_to['zip'] ?? '' }}
                    @endif
                </div>
            </td>
            <td style="border:none;padding:0 0 0 8px;width:50%">
                <div class="box">
                    <div class="muted" style="font-size:9px;letter-spacing:1px">NOTE FOR THE WAREHOUSE</div>
                    {{ $order->warehouse_note ?: 'None' }}
                </div>
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th class="check"></th>
                <th>ITEM</th>
                <th>SOLD AS</th>
                <th style="text-align:center">HOW MANY</th>
                <th style="text-align:right">SINGLE PIECES</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->lines as $line)
                <tr>
                    <td class="check"><span></span></td>
                    <td>
                        <b>{{ $line->product_name }}</b>
                        <div class="muted">{{ $line->brand_name }}{{ $line->item_number ? ' · '.$line->item_number : '' }}</div>
                        @foreach ($line->items as $item)
                            <div class="pick">
                                {{-- Mixed cartons exist on older orders only. --}}
                                @if ($line->kind->value === 'mixed')
                                    {{ $item->product_name }}: {{ $item->quantity }} per carton
                                @else
                                    {{ $item->variant_name }}: {{ \App\Support\Words::count(intdiv($item->quantity, $line->lot()), $line->word()) }}
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td>{{ $line->unit_label }}</td>
                    <td class="qty">{{ $line->amount() }}</td>
                    <td style="text-align:right">
                        {{ $line->quantity * $line->base_qty_per_unit }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="muted" style="margin-top:18px">
        Packed by ____________________ · Checked by ____________________ · Cartons ______
    </p>
</div>
@endforeach
</body>
</html>
