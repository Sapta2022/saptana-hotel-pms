@extends('layouts.admin')
@section('title', 'Roster')
@section('content')
<div class="topbar"><h1>Roster <span class="muted small">week of {{ $monday->format('d M Y') }}</span></h1><div>
    <a class="btn ghost" href="{{ route('admin.hr.roster', ['week' => $monday->copy()->subWeek()->toDateString()]) }}">&larr; Previous</a>
    <a class="btn ghost" href="{{ route('admin.hr.roster', ['week' => $monday->copy()->addWeek()->toDateString()]) }}">Next &rarr;</a></div></div>
@include('admin.hr._nav')
<form method="post" action="{{ route('admin.hr.roster.save') }}">@csrf<input type="hidden" name="week" value="{{ $monday->toDateString() }}">
<div class="tablewrap"><table>
<thead><tr><th>Staff</th>@foreach($days as $d)<th>{{ $d->format('D d') }}</th>@endforeach</tr></thead><tbody>
@foreach($staff as $u)
<tr><td><b>{{ $u->name }}</b><div class="muted small">{{ $u->roleLabel() }}</div></td>
@foreach($days as $d)
@php $cur = ($grid[$u->id][$d->toDateString()] ?? null)?->shift; $onL = ($leave[$u->id] ?? collect())->contains(fn ($l) => $d->betweenIncluded($l->from_date, $l->to_date)); @endphp
<td style="{{ $onL ? 'background:#fff1d6' : '' }}"><select name="shift[{{ $u->id }}][{{ $d->toDateString() }}]" style="width:100%"><option value="">-</option>
    @foreach(config('hotel.shifts') as $k => $s)<option value="{{ $k }}" @selected($cur===$k)>{{ $s[0] }}</option>@endforeach</select>@if($onL)<div class="small">on leave</div>@endif</td>
@endforeach</tr>@endforeach</tbody></table></div>
<p><button class="btn" type="submit">Save roster</button></p></form>
<form method="post" action="{{ route('admin.hr.roster.copy') }}" data-confirm="Copy last week over this week?">@csrf<input type="hidden" name="week" value="{{ $monday->toDateString() }}"><button class="btn ghost" type="submit">Copy last week's roster here</button></form>
<p class="muted small">Shift times: @foreach(config('hotel.shifts') as $s){{ $s[0] }}{{ $s[1] ? ' '.$s[1].'-'.$s[2] : '' }}@if(! $loop->last), @endif @endforeach. Edit them in config/hotel.php.</p>
@endsection
