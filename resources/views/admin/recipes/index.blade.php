@extends('layouts.admin')
@section('title', 'Recipe costing')
@section('content')
<div class="topbar"><h1>Recipe costing</h1><span class="muted">Food cost % = ingredient cost &divide; menu price</span></div>
<div class="grid g3" style="margin-bottom:12px">
    <div class="card"><div class="muted small">Dishes with a recipe</div><h2 style="margin:4px 0">{{ collect($rows)->whereNotNull('cost')->count() }} / {{ count($rows) }}</h2></div>
    <div class="card"><div class="muted small">Average food cost</div><h2 style="margin:4px 0">{{ $avg !== null ? $avg.'%' : '-' }}</h2></div>
    <div class="card"><div class="muted small">Above 40% cost</div><h2 style="margin:4px 0;color:#c0392b">{{ collect($rows)->filter(fn ($r) => $r['pct'] !== null && $r['pct'] > 40)->count() }}</h2></div>
</div>
<div class="tablewrap"><table><thead><tr><th>Dish</th><th>Category</th><th class="num">Menu price</th><th class="num">Cost / portion</th><th class="num">Margin</th><th class="num">Food cost %</th><th></th></tr></thead><tbody>
@foreach ($rows as $r)<tr><td>{{ $r['item']->name }}</td><td>{{ $r['item']->category?->name }}</td><td class="num">{{ number_format($r['price'], 2) }}</td>
<td class="num">{{ $r['cost'] !== null ? number_format($r['cost'], 2) : '-' }}</td><td class="num">{{ $r['margin'] !== null ? number_format($r['margin'], 2) : '-' }}</td>
<td class="num">@if ($r['pct'] !== null)<span style="color:{{ $r['pct'] > 40 ? '#c0392b' : ($r['pct'] > 32 ? '#b7791f' : '#2f855a') }}"><b>{{ $r['pct'] }}%</b></span>@else - @endif</td>
<td><a class="btn sm ghost" href="{{ route('admin.recipes.edit', $r['item']) }}">{{ $r['recipe'] ? 'Open recipe' : 'Add recipe' }}</a></td></tr>@endforeach</tbody></table></div>
@endsection
