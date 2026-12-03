<!doctype html><html><head><meta charset="utf-8"><title>{{ $o->number }}</title>
<style>body{font:14px/1.4 monospace;max-width:300px;margin:10px auto}table{width:100%;border-collapse:collapse}td{padding:2px 0}hr{border:0;border-top:1px dashed #000}</style></head>
<body onload="window.print()"><b>{{ $currentHotel?->name }}</b><br>Laundry slip {{ $o->number }}<br>{{ $o->created_at->format('d M Y H:i') }}<hr>
{{ $o->room ? 'Room '.$o->room->number : ($o->customer_name ?: 'Hotel linen') }}<br>Due {{ $o->due_at?->format('d M H:i') }} ({{ $o->service }})<hr>
<table>@foreach ($o->items as $l)<tr><td>{{ $l->quantity }} x {{ $l->name }}</td><td style="text-align:right">{{ $o->kind === 'hotel' ? '' : number_format($l->total, 2) }}</td></tr>@endforeach</table><hr>
@if ($o->kind !== 'hotel')GST {{ number_format($o->tax_total, 2) }}<br><b>Total {{ number_format($o->total, 2) }}</b>@endif</body></html>
