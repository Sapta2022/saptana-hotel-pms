@extends('layouts.admin')
@section('title', 'Recipe - '.$item->name)
@section('content')
<div class="topbar"><h1>Recipe: {{ $item->name }}</h1><a class="btn ghost" href="{{ route('admin.recipes.index') }}">Back</a></div>
<div class="grid g3" style="margin-bottom:12px">
    <div class="card"><div class="muted small">Menu price</div><h2 style="margin:4px 0">&#8377;{{ number_format($item->price, 2) }}</h2></div>
    <div class="card"><div class="muted small">Cost per portion</div><h2 style="margin:4px 0">{{ $cost !== null ? '₹'.number_format($cost, 2) : '-' }}</h2></div>
    <div class="card"><div class="muted small">Food cost</div><h2 style="margin:4px 0">{{ $cost !== null && $item->price > 0 ? round($cost / $item->price * 100, 1).'%' : '-' }}</h2></div>
</div>
<form method="post" action="{{ route('admin.recipes.save', $item) }}" class="card">@csrf
<div class="grid g2"><div class="field"><label>This recipe makes (portions)</label><input type="number" step="0.01" min="0.01" name="portions" value="{{ old('portions', $recipe?->portions ?? 1) }}" required></div>
<div class="field"><label>Notes</label><input name="notes" value="{{ old('notes', $recipe?->notes) }}"></div></div>
<div class="tablewrap"><table><thead><tr><th>Ingredient (from stock)</th><th style="width:140px">Qty for whole recipe</th><th style="width:110px">Waste %</th></tr></thead><tbody>
@php $lines = $recipe?->lines ?? collect(); @endphp
@for ($n = 0; $n < max(6, $lines->count() + 2); $n++)
@php $l = $lines[$n] ?? null; @endphp
<tr><td><select name="lines[{{ $n }}][stock_item_id]"><option value="">-</option>@foreach ($stock as $i)<option value="{{ $i->id }}" @selected(old('lines.'.$n.'.stock_item_id', $l?->stock_item_id) == $i->id)>{{ $i->name }} ({{ $i->unit }}, last cost {{ number_format($i->last_cost, 2) }})</option>@endforeach</select></td>
<td><input type="number" step="0.001" min="0" name="lines[{{ $n }}][quantity]" value="{{ old('lines.'.$n.'.quantity', $l ? (float) $l->quantity : '') }}"></td>
<td><input type="number" step="0.1" min="0" max="90" name="lines[{{ $n }}][waste_percent]" value="{{ old('lines.'.$n.'.waste_percent', $l ? (float) $l->waste_percent : 0) }}"></td></tr>
@endfor</tbody></table></div>
<button class="btn" type="submit" style="margin-top:10px">Save recipe</button></form>
@if ($recipe)
<form method="post" action="{{ route('admin.recipes.produce', $item) }}" class="card toolbar" style="margin-top:12px" onsubmit="return confirm('Take these ingredients out of stock?')">@csrf
    <div><b>Cook a batch</b><br><span class="muted small">Takes the ingredients out of stock, charged to the kitchen. Fails if anything is short.</span></div>
    <div class="field"><label>Portions</label><input type="number" step="0.01" min="0.01" name="portions" value="{{ (float) $recipe->portions }}" required></div>
    <div class="field"><label>&nbsp;</label><button class="btn alt" type="submit">Take from stock</button></div></form>@endif
@endsection
