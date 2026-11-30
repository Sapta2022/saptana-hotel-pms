@extends('layouts.admin')
@section('title', 'Reports')
@section('content')
<div class="topbar"><h1>Reports</h1><a class="btn ghost" href="{{ request()->fullUrlWithQuery(['csv' => 1]) }}">Download CSV</a></div>
<form class="toolbar" method="get">
    <div class="field"><label>Report</label><select name="report">@foreach(\App\Services\ReportService::REPORTS as $k => $l)<option value="{{ $k }}" @selected($key===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label>From</label><input type="date" name="from" value="{{ $from->toDateString() }}"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="{{ $to->toDateString() }}"></div>
    <button class="btn" type="submit">Run</button>
</form>
<h3>{{ $report['title'] }} <span class="muted small">{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}</span></h3>
@php $fmt = function ($v, $i) use ($report) { return in_array($i, $report['money']) && is_numeric($v) ? number_format((float) $v, 2) : $v; }; @endphp
<div class="tablewrap"><table>
<thead><tr>@foreach($report['columns'] as $i => $c)<th class="{{ in_array($i, $report['money']) ? 'num' : '' }}">{{ $c }}</th>@endforeach</tr></thead>
<tbody>
@forelse($report['rows'] as $row)<tr>@foreach($row as $i => $v)<td class="{{ in_array($i, $report['money']) ? 'num' : '' }}">{{ $fmt($v, $i) }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($report['columns']) }}" class="muted center">Nothing in this period.</td></tr>@endforelse
@if($report['totals'])<tr>@foreach($report['totals'] as $i => $v)<th class="{{ in_array($i, $report['money']) ? 'num' : '' }}">{{ $fmt($v, $i) }}</th>@endforeach</tr>@endif
</tbody></table></div>
@endsection
