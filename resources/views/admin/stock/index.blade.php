@extends('layouts.admin')
@section('title', 'Stock')
@section('content')
<div class="topbar"><h1>Store &amp; stock</h1><div>
    <a class="btn ghost" href="{{ route('admin.resource.create', 'stock-items') }}">+ New item</a>
    @if (\App\Support\Access::allows(auth()->user(), 'purchase'))<a class="btn ghost" href="{{ route('admin.purchase.create', ['low' => 1]) }}">Order low-stock items</a><a class="btn" href="{{ route('admin.purchase.create') }}">+ Purchase order</a>@endif</div></div>
<div class="stats"><div class="stat"><b>{{ $items->count() }}</b><span>Items shown</span></div><div class="stat"><b style="color:{{ $low ? '#c0392b' : '#1b8a5a' }}">{{ $low }}</b><span>Running low</span></div><div class="stat"><b>&#8377;{{ number_format($value) }}</b><span>Stock value (at last cost)</span></div></div>
<form class="toolbar" method="get"><div class="field"><label>Search</label><input name="q" value="{{ request('q') }}"></div>
<div class="field"><label>Category</label><select name="category"><option value="">All</option>@foreach (config('hotel.stock_categories') as $k => $v)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $v }}</option>@endforeach</select></div>
<div class="field"><label style="font-weight:400"><input type="checkbox" name="low" value="1" @checked(request()->boolean('low'))> Low stock only</label></div><button class="btn sm" type="submit">Filter</button></form>
<div class="tablewrap"><table><thead><tr><th>Item</th><th>Category</th><th class="num">In stock</th><th class="num">Minimum</th><th class="num">Last cost</th><th></th></tr></thead><tbody>
@forelse ($items as $i)<tr><td><a href="{{ route('admin.stock.show', $i) }}"><b>{{ $i->name }}</b></a> <span class="muted small">{{ $i->sku }}</span></td><td>{{ config('hotel.stock_categories')[$i->category] ?? $i->category }}</td>
<td class="num">{{ rtrim(rtrim((string) $i->qty, '0'), '.') ?: 0 }} {{ $i->unit }} @if($i->isLow())<span class="badge b-urgent">low</span>@endif</td><td class="num">{{ rtrim(rtrim((string) $i->min_level, '0'), '.') ?: 0 }}</td><td class="num">&#8377;{{ number_format($i->last_cost, 2) }}</td>
<td class="right"><a class="btn sm ghost" href="{{ route('admin.resource.edit', ['stock-items', $i->id]) }}">Edit</a></td></tr>
@empty<tr><td colspan="6" class="muted">No items.</td></tr>@endforelse</tbody></table></div>
@endsection
