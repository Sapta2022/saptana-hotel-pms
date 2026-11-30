@extends('layouts.admin')
@section('title', 'Cash shifts')
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); @endphp
<div class="topbar"><h1>Cash shifts</h1></div>
<div class="grid g2" style="align-items:start">
<div class="card">
    @if($mine)
        <h3>Your shift is open</h3>
        <p class="muted">Since {{ $mine->opened_at->format('d M H:i') }}. Opening cash {{ $inr($mine->opening_cash) }}.<br>
        Cash payments you record are counted here. Expected in drawer: <b>{{ $inr($mineExpected) }}</b>.</p>
        <form method="post" action="{{ route('admin.cash.close', $mine) }}">@csrf
            <div class="field"><label>Cash counted in the drawer</label><input type="number" step="0.01" min="0" name="counted_cash" required></div>
            <div class="field"><label>Note</label><input name="note" placeholder="Optional"></div>
            <button class="btn alt" type="submit">Close shift</button>
        </form>
        <p><a href="{{ route('admin.cash.show', $mine) }}">See this shift's payments</a></p>
    @else
        <h3>Start your shift</h3>
        <form method="post" action="{{ route('admin.cash.open') }}">@csrf
            <div class="field"><label>Cash in the drawer now</label><input type="number" step="0.01" min="0" name="opening_cash" value="0" required></div>
            <button class="btn" type="submit">Open shift</button>
        </form>
    @endif
</div>
<div class="card">
    <h3>Open shifts</h3>
    @forelse($open as $s)<div>{{ $s->user?->name }} since {{ $s->opened_at->format('d M H:i') }} <a href="{{ route('admin.cash.show', $s) }}">view</a></div>@empty<div class="muted">None.</div>@endforelse
</div>
</div>
<h3 style="margin-top:18px">Closed shifts</h3>
<div class="tablewrap"><table>
<thead><tr><th>Staff</th><th>Opened</th><th>Closed</th><th class="num">Opening</th><th class="num">Expected</th><th class="num">Counted</th><th class="num">Difference</th><th></th></tr></thead>
<tbody>
@forelse($history as $s)
<tr><td>{{ $s->user?->name }}</td><td>{{ $s->opened_at->format('d M H:i') }}</td><td>{{ $s->closed_at->format('d M H:i') }}</td>
<td class="num">{{ number_format($s->opening_cash,2) }}</td><td class="num">{{ number_format($s->expected_cash,2) }}</td><td class="num">{{ number_format($s->counted_cash,2) }}</td>
<td class="num" style="color:{{ abs($s->difference) > 0.009 ? '#c0392b' : '#1b8a5a' }}">{{ number_format($s->difference,2) }}</td>
<td><a href="{{ route('admin.cash.show', $s) }}">Open</a></td></tr>
@empty<tr><td colspan="8" class="muted center">No closed shifts yet.</td></tr>@endforelse
</tbody></table></div>
{{ $history->links() }}
@endsection
