@extends('layouts.admin')
@section('title', 'Laundry')
@section('content')
<div class="topbar"><h1>Laundry</h1><div>
    <a class="btn ghost" href="{{ route('admin.resource.index', 'laundry-prices') }}">Price list</a>
    <a class="btn" href="{{ route('admin.laundry.create') }}">+ New laundry order</a></div></div>
<div class="toolbar">@foreach (['live' => 'In progress', 'today' => 'Today', 'done' => 'Delivered / cancelled'] as $k => $v)<a class="btn sm {{ $show === $k ? '' : 'ghost' }}" href="?show={{ $k }}">{{ $v }}</a>@endforeach</div>
@if ($show === 'live')
<div class="kanban">
@foreach (\App\Services\LaundryService::STATUSES as $st => $label)
    @if ($st !== 'delivered')
    <div class="kcol"><h3>{{ $label }} ({{ $orders->where('status', $st)->count() }})</h3>
    @foreach ($orders->where('status', $st) as $o)
        <div class="kcard"><a href="{{ route('admin.laundry.show', $o) }}"><b>{{ $o->number }}</b></a> <span class="badge">{{ \App\Services\LaundryService::KINDS[$o->kind] }}</span><br>
        {{ $o->room ? 'Room '.$o->room->number.' - ' : '' }}{{ $o->customer_name ?: 'Hotel linen' }}<br>
        <span class="small muted">{{ $o->items->sum('quantity') }} pcs &middot; due {{ $o->due_at?->format('d M H:i') }}@if($o->service === 'express') &middot; <b style="color:#c0392b">express</b>@endif</span>
        @php $next = ['received' => 'washing', 'washing' => 'ready', 'ready' => 'delivered'][$st]; @endphp
        <form method="post" action="{{ route('admin.laundry.advance', [$o, $next]) }}" style="margin-top:6px">@csrf<button class="btn sm ghost" type="submit">Mark {{ $next }}</button></form></div>
    @endforeach</div>
    @endif
@endforeach
</div>
@else
<div class="tablewrap"><table><thead><tr><th>No.</th><th>For</th><th>Pieces</th><th>Total</th><th>Status</th><th>Created</th></tr></thead><tbody>
@forelse ($orders as $o)<tr><td><a href="{{ route('admin.laundry.show', $o) }}">{{ $o->number }}</a></td><td>{{ $o->room ? 'Room '.$o->room->number.' - ' : '' }}{{ $o->customer_name ?: 'Hotel linen' }}</td><td>{{ $o->items->sum('quantity') }}</td><td>&#8377;{{ number_format($o->total, 2) }}</td><td><span class="badge b-{{ $o->status }}">{{ $o->status }}</span></td><td class="small">{{ $o->created_at->format('d M H:i') }}</td></tr>
@empty<tr><td colspan="6" class="muted">Nothing here.</td></tr>@endforelse</tbody></table></div>
@endif
@endsection
