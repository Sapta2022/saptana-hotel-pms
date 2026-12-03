@extends('layouts.admin')
@section('title', 'Purchase orders')
@section('content')
<div class="topbar"><h1>Purchase orders</h1><div><a class="btn ghost" href="{{ route('admin.resource.index', 'suppliers') }}">Suppliers</a><a class="btn" href="{{ route('admin.purchase.create') }}">+ New purchase order</a></div></div>
<div class="tablewrap"><table><thead><tr><th>No.</th><th>Supplier</th><th>Date</th><th class="num">Total</th><th>Status</th></tr></thead><tbody>
@forelse ($orders as $o)<tr><td><a href="{{ route('admin.purchase.show', $o) }}">{{ $o->number }}</a></td><td>{{ $o->supplier?->name }}</td><td>{{ $o->order_date->format('d M Y') }}</td><td class="num">&#8377;{{ number_format($o->total, 2) }}</td>
<td><span class="badge b-{{ $o->status === 'ordered' ? 'open' : ($o->status === 'received' ? 'done' : 'cancelled') }}">{{ $o->status }}</span></td></tr>
@empty<tr><td colspan="5" class="muted">No purchase orders yet.</td></tr>@endforelse</tbody></table></div>
@endsection
