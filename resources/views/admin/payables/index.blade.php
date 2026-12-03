@extends('layouts.admin')
@section('title', 'Supplier payments')
@section('content')
<div class="topbar"><h1>Supplier payments</h1><a class="btn ghost" href="{{ route('admin.purchase.index') }}">Purchase orders</a></div>
<div class="grid g3" style="margin-bottom:12px">
    <div class="card"><div class="muted small">Total owed to suppliers</div><h2 style="margin:4px 0">&#8377;{{ number_format($totals['balance'], 2) }}</h2></div>
    <div class="card"><div class="muted small">Overdue</div><h2 style="margin:4px 0;color:{{ $totals['overdue'] > 0 ? '#c0392b' : 'inherit' }}">&#8377;{{ number_format($totals['overdue'], 2) }}</h2></div>
    <div class="card"><div class="muted small">Suppliers with a balance</div><h2 style="margin:4px 0">{{ count($rows) }}</h2></div>
</div>
<h3>Ageing by supplier</h3>
<div class="tablewrap"><table><thead><tr><th>Supplier</th><th class="num">Not due</th><th class="num">1-30 days</th><th class="num">31-60</th><th class="num">60+</th><th class="num">Balance</th></tr></thead><tbody>
@forelse ($rows as $r)<tr><td><a href="{{ route('admin.payables.supplier', $r['supplier']) }}">{{ $r['supplier']->name }}</a>@if($r['advance'] > 0)<br><span class="small muted">&#8377;{{ number_format($r['advance'], 2) }} paid on account</span>@endif</td>
<td class="num">{{ number_format($r['current'], 2) }}</td><td class="num">{{ number_format($r['d30'], 2) }}</td><td class="num">{{ number_format($r['d60'], 2) }}</td><td class="num">{{ number_format($r['d90'], 2) }}</td><th class="num">{{ number_format($r['balance'], 2) }}</th></tr>
@empty<tr><td colspan="6" class="muted">No supplier owes anything. Open a supplier below to record a bill.</td></tr>@endforelse</tbody></table></div>
<h3 style="margin-top:16px">Next bills to pay</h3>
<div class="tablewrap"><table><thead><tr><th>Supplier</th><th>Bill</th><th>Due</th><th class="num">Outstanding</th></tr></thead><tbody>
@forelse ($due as $b)<tr><td><a href="{{ route('admin.payables.supplier', $b->supplier) }}">{{ $b->supplier?->name }}</a></td><td>{{ $b->bill_no }}</td><td>{{ $b->due_date->format('d M Y') }} @if($b->isOverdue())<span class="badge b-cancelled">overdue</span>@endif</td><td class="num">{{ number_format($b->outstanding(), 2) }}</td></tr>
@empty<tr><td colspan="4" class="muted">No open bills.</td></tr>@endforelse</tbody></table></div>
<h3 style="margin-top:16px">All suppliers</h3>
<div class="card">@forelse ($suppliers as $s)<a class="btn sm ghost" style="margin:2px" href="{{ route('admin.payables.supplier', $s) }}">{{ $s->name }}</a>@empty<span class="muted">No suppliers yet. <a href="{{ route('admin.resource.create', 'suppliers') }}">Add one</a>.</span>@endforelse</div>
@endsection
