@extends('layouts.admin')
@section('title', $item->name)
@section('content')
<div class="topbar"><h1>{{ $item->name }}</h1><a class="btn ghost" href="{{ route('admin.stock.index') }}">All stock</a></div>
<div class="stats"><div class="stat"><b>{{ rtrim(rtrim((string) $item->qty, '0'), '.') ?: 0 }} {{ $item->unit }}</b><span>In stock @if($item->isLow())<span class="badge b-urgent">low</span>@endif</span></div>
<div class="stat"><b>{{ rtrim(rtrim((string) $item->min_level, '0'), '.') ?: 0 }}</b><span>Minimum level</span></div><div class="stat"><b>&#8377;{{ number_format($item->last_cost, 2) }}</b><span>Last cost</span></div></div>
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Change stock</h3>
<form method="post" action="{{ route('admin.stock.move', $item) }}">@csrf
<div class="field"><label>What happened?</label><select name="action"><option value="in">Stock came in</option><option value="out">Taken out / used</option><option value="count">Stock count (set the real number)</option></select></div>
<div class="grid g2"><div class="field"><label>Quantity ({{ $item->unit }})</label><input type="number" step="0.01" min="0" name="qty" required></div>
<div class="field"><label>Cost per {{ $item->unit }} (stock in)</label><input type="number" step="0.01" min="0" name="unit_cost"></div></div>
<div class="field"><label>For department (taken out)</label><select name="department_id"><option value="">-</option>@foreach ($depts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
<div class="field"><label>Note</label><input name="note" maxlength="150"></div><button class="btn" type="submit">Save</button></form></div>
<div class="card"><h3>History</h3><div class="tablewrap"><table><thead><tr><th>When</th><th>Type</th><th class="num">Qty</th><th class="num">Balance</th><th>Detail</th></tr></thead><tbody>
@forelse ($moves as $m)<tr><td class="small">{{ $m->created_at->format('d M H:i') }}</td><td>{{ $m->type }}</td><td class="num">{{ $m->qty > 0 ? '+' : '' }}{{ rtrim(rtrim((string) $m->qty, '0'), '.') }}</td><td class="num">{{ rtrim(rtrim((string) $m->balance_after, '0'), '.') ?: 0 }}</td>
<td class="small">{{ $m->department?->name }} {{ $m->reference }} {{ $m->note }} <span class="muted">{{ $m->user?->name }}</span></td></tr>
@empty<tr><td colspan="5" class="muted">No movements yet.</td></tr>@endforelse</tbody></table></div></div></div>
@endsection
