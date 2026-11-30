@extends('layouts.admin')
@section('title', 'Lost & found')
@section('content')
<div class="topbar"><h1>Lost &amp; found</h1></div>
<form class="toolbar" method="get">
    <div class="field"><label>Show</label><select name="status" onchange="this.form.submit()">@foreach(['stored'=>'In storage','returned'=>'Returned','disposed'=>'Disposed','all'=>'All'] as $k=>$l)<option value="{{ $k }}" @selected($status===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label>Search</label><input name="q" value="{{ request('q') }}"></div><button class="btn ghost" type="submit">Search</button></form>
<div class="tablewrap"><table>
<thead><tr><th>Item</th><th>Found</th><th>Likely owner</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($items as $i)
<tr><td><b>{{ $i->item }}</b><div class="muted small">{{ $i->description }}</div></td>
<td>{{ $i->found_on->format('d M Y') }}<div class="muted small">{{ $i->room ? 'Room '.$i->room->number : '' }} {{ $i->found_by ? 'by '.$i->found_by : '' }}</div></td>
<td class="small">@if(($o = $owners[$i->id] ?? null) && $o->guest){{ $o->guest->name }}<br>{{ $o->guest->phone }}<br><a href="{{ route('admin.reservations.show', $o) }}">{{ $o->reference }}</a>@else<span class="muted">unknown</span>@endif</td>
<td><span class="badge b-{{ $i->status==='stored' ? 'pending' : ($i->status==='returned' ? 'done' : 'void') }}">{{ $i->status }}</span>@if($i->status==='returned')<div class="small muted">to {{ $i->claimed_by }} on {{ $i->returned_on?->format('d M') }}</div>@endif</td>
<td>@if($i->status==='stored')
    <form method="post" action="{{ route('admin.lostfound.update', $i) }}" style="display:inline-flex;gap:3px">@csrf<input type="hidden" name="status" value="returned"><input name="claimed_by" placeholder="Collected by" required style="width:110px"><button class="btn sm alt" type="submit">Returned</button></form>
    <form method="post" action="{{ route('admin.lostfound.update', $i) }}" style="display:inline" data-confirm="Mark as disposed?">@csrf<input type="hidden" name="status" value="disposed"><button class="btn sm ghost" type="submit">Dispose</button></form>
@endif</td></tr>
@empty<tr><td colspan="5" class="muted center">Nothing here.</td></tr>@endforelse</tbody></table></div>
{{ $items->links() }}
<div class="card" style="margin-top:16px"><h3>Log a found item</h3>
<form method="post" action="{{ route('admin.lostfound.store') }}">@csrf
<div class="grid g3">
    <div class="field"><label>Item</label><input name="item" required></div>
    <div class="field"><label>Room</label><select name="room_id"><option value="">Public area</option>@foreach($rooms as $rm)<option value="{{ $rm->id }}">{{ $rm->number }}</option>@endforeach</select></div>
    <div class="field"><label>Found on</label><input type="date" name="found_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
    <div class="field"><label>Found by</label><input name="found_by"></div>
    <div class="field" style="grid-column:span 2"><label>Description</label><input name="description" placeholder="Colour, brand, where it is stored"></div>
</div><button class="btn" type="submit">Log item</button></form></div>
@endsection
