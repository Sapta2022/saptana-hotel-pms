<!doctype html><html><head><meta charset="utf-8"><title>KOT {{ $o->number }}</title>
<style>body{font-family:monospace;font-size:14px;width:300px;margin:8px auto}h2{margin:0;text-align:center}hr{border:0;border-top:1px dashed #000}.q{font-size:18px;font-weight:bold}</style></head>
<body @if(request('print'))onload="window.print()"@endif>
<h2>KITCHEN ORDER</h2><div style="text-align:center">{{ $o->number }} &middot; {{ \App\Services\OrderService::TYPES[$o->type] }}</div>
<div style="text-align:center;font-size:18px"><b>{{ $o->room ? 'ROOM '.$o->room->number : ($o->table_label ?: '') }}</b></div><hr>
@foreach($lines as $time => $group)
    <div>Sent {{ $time }}</div>
    @foreach($group as $l)<div><span class="q">{{ $l->quantity }} &times;</span> {{ $l->name }}@if($l->note)<br>&nbsp;&nbsp;&rarr; {{ $l->note }}@endif</div>@endforeach<hr>
@endforeach
@if($o->notes)<div>NOTE: {{ $o->notes }}</div><hr>@endif
</body></html>
