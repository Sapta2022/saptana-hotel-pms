@extends('layouts.admin')
@section('title', 'Activity log')
@section('content')
<div class="topbar"><h1>Activity log</h1></div>
<form class="toolbar" method="get">
    <div class="field"><label>Who</label><select name="user_id"><option value="">Everyone</option>@foreach($users as $id=>$n)<option value="{{ $id }}" @selected(request('user_id')==$id)>{{ $n }}</option>@endforeach</select></div>
    <div class="field"><label>Search</label><input name="q" value="{{ request('q') }}"></div>
    <div class="field"><label>Date</label><input type="date" name="date" value="{{ request('date') }}"></div>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="tablewrap"><table><thead><tr><th>When</th><th>Who</th><th>Action</th><th>What</th><th>IP</th></tr></thead><tbody>
@forelse ($rows as $a)<tr><td>{{ $a->created_at->format('d M H:i:s') }}</td><td>{{ $a->user?->name ?? 'Guest/system' }}</td><td><code>{{ $a->action }}</code></td><td>{{ $a->summary }}</td><td class="muted small">{{ $a->ip }}</td></tr>
@empty<tr><td colspan="5" class="muted center">Nothing logged.</td></tr>@endforelse</tbody></table></div>
{{ $rows->links() }}
@endsection
