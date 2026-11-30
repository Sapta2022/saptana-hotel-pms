<!doctype html><html><head><meta charset="utf-8"><title>Bill {{ $o->number }}</title>
<style>body{font-family:Arial,sans-serif;font-size:13px;max-width:360px;margin:10px auto}table{width:100%;border-collapse:collapse}td{padding:3px 0}.r{text-align:right}hr{border:0;border-top:1px dashed #555}@media print{.np{display:none}}</style></head>
<body>
<div style="text-align:center"><b style="font-size:16px">{{ $currentHotel?->name }}</b><br>{{ $currentHotel?->address }}<br>@if($currentHotel?->gstin)GSTIN: {{ $currentHotel->gstin }}@endif</div><hr>
<div>Bill no: <b>{{ $o->number }}</b><br>Date: {{ $o->billed_at->format('d M Y H:i') }}<br>{{ \App\Services\OrderService::TYPES[$o->type] }} {{ $o->room ? '- Room '.$o->room->number.' ('.$o->reservation?->guest?->name.')' : ($o->table_label ? '- '.$o->table_label : '') }}</div><hr>
<table>@foreach($o->items as $l)<tr><td>{{ $l->quantity }} &times; {{ $l->name }}</td><td class="r">{{ number_format($l->total, 2) }}</td></tr>@endforeach</table><hr>
<table><tr><td>Subtotal</td><td class="r">{{ number_format($o->subtotal, 2) }}</td></tr>
@foreach($o->items->groupBy(fn($l)=>(float)$l->gst_rate) as $rate => $g)@php $t = \App\Services\Gst::tax((float)$g->sum('total'), (float)$rate); [$c,$s] = \App\Services\Gst::halves($t); @endphp
@if($rate > 0)<tr><td>CGST {{ $rate/2 }}%</td><td class="r">{{ number_format($c, 2) }}</td></tr><tr><td>SGST {{ $rate/2 }}%</td><td class="r">{{ number_format($s, 2) }}</td></tr>@endif @endforeach
<tr><td><b>Total</b></td><td class="r"><b>{{ number_format($o->total, 2) }}</b></td></tr></table><hr>
<div>{{ $o->payment_method ? 'Paid by '.strtoupper($o->payment_method) : 'Charged to room '.$o->room?->number }}</div>
<p style="text-align:center">Thank you. Visit again.</p>
<p class="np" style="text-align:center"><button onclick="window.print()">Print</button></p>
</body></html>
