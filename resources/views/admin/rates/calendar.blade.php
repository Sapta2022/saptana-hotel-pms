@extends('layouts.admin')
@section('title', 'Rate calendar')
@section('content')
<div class="topbar"><h1>Rate calendar</h1><a class="btn ghost" href="{{ route('admin.rates.index') }}">Rates & plans</a></div>
<form method="get" class="card" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    <div class="field"><label>From</label><input type="date" name="from" value="{{ $from->toDateString() }}"></div>
    <div class="field"><label>Days</label><select name="days">@foreach ([14,21,30,45,60] as $n)<option value="{{ $n }}" @selected($days==$n)>{{ $n }}</option>@endforeach</select></div>
    <div class="field"><label>Show prices for plan</label><select name="plan"><option value="">Standard room rate</option>@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($plan?->id==$p->id)>{{ $p->name }}</option>@endforeach</select></div>
    <button class="btn" type="submit">Show</button>
</form>
<p class="muted small">Each cell: price per night before GST (seasons and the chosen plan applied), and rooms left. Red means sold out.</p>
<div class="tablewrap"><table class="rc">
<thead><tr><th>Room type</th>@foreach (array_keys(reset($grid) ?: []) as $d)@php $c = \Carbon\Carbon::parse($d); @endphp<th style="text-align:center;{{ $c->isWeekend() ? 'background:#fff7e0' : '' }}">{{ $c->format('d') }}<br><span class="muted small">{{ $c->format('D') }}</span></th>@endforeach</tr></thead>
<tbody>
@foreach ($types as $t)
<tr><td><b>{{ $t->name }}</b></td>
@foreach ($grid[$t->id] as $d => $cell)
<td style="text-align:center;{{ $cell['left'] < 1 ? 'background:#fde8e6;color:#c0392b' : '' }}"><b>{{ number_format($cell['rate']) }}</b><br><span class="small">{{ $cell['left'] < 1 ? 'full' : $cell['left'].' left' }}</span></td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@endsection
