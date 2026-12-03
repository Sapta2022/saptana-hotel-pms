@extends('layouts.admin')
@section('title', 'New purchase order')
@section('content')
<div class="topbar"><h1>New purchase order</h1><a class="btn ghost" href="{{ route('admin.purchase.index') }}">Back</a></div>
@if ($suppliers->isEmpty())<div class="flash err">Add a supplier first. <a href="{{ route('admin.resource.create', 'suppliers') }}">Add supplier</a></div>@endif
<form method="post" action="{{ route('admin.purchase.store') }}">@csrf
<div class="card"><div class="grid g3">
    <div class="field"><label>Supplier *</label><select name="supplier_id" required>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="field"><label>Order date</label><input type="date" name="order_date" value="{{ old('order_date', today()->toDateString()) }}" required></div>
    <div class="field"><label>Expected on</label><input type="date" name="expected_on" value="{{ old('expected_on') }}"></div></div>
<div class="tablewrap"><table><thead><tr><th>Item</th><th style="width:110px">Qty</th><th style="width:130px">Cost each</th><th style="width:90px">GST %</th></tr></thead><tbody>
@php $rows = max(6, $prefill->count() + 2); @endphp
@for ($n = 0; $n < $rows; $n++)
@php $pre = $prefill[$n] ?? null; @endphp
<tr><td><select name="lines[{{ $n }}][stock_item_id]"><option value="">-</option>@foreach ($items as $i)<option value="{{ $i->id }}" @selected(old('lines.'.$n.'.stock_item_id', $pre?->id) == $i->id)>{{ $i->name }} ({{ rtrim(rtrim((string) $i->qty, '0'), '.') ?: 0 }} {{ $i->unit }} in stock)</option>@endforeach</select></td>
<td><input type="number" step="0.01" min="0" name="lines[{{ $n }}][quantity]" value="{{ old('lines.'.$n.'.quantity', $pre ? max(1, (float) $pre->min_level * 2 - (float) $pre->qty) : '') }}"></td>
<td><input type="number" step="0.01" min="0" name="lines[{{ $n }}][unit_cost]" value="{{ old('lines.'.$n.'.unit_cost', $pre?->last_cost) }}"></td>
<td><input type="number" step="0.01" min="0" name="lines[{{ $n }}][gst_rate]" value="{{ old('lines.'.$n.'.gst_rate', 18) }}"></td></tr>
@endfor</tbody></table></div>
<div class="field" style="margin-top:12px"><label>Notes</label><input name="notes" value="{{ old('notes') }}"></div>
<button class="btn" type="submit">Raise purchase order</button></div></form>
@endsection
