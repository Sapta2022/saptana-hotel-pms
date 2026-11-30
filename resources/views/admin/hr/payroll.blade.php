@extends('layouts.admin')
@section('title', 'Payroll')
@section('content')
<div class="topbar"><h1>Payroll <span class="muted small">{{ $month->format('F Y') }}</span></h1>
    <a class="btn" href="{{ route('admin.payroll.index', ['month' => $month->format('Y-m'), 'csv' => 1]) }}">Download CSV</a></div>
@if(auth()->user()->hasRole('manager'))@include('admin.hr._nav')@endif
<form method="get" class="toolbar"><div class="field"><label>Month</label><input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()"></div></form>
@if($p['in_progress'])<div class="flash" style="background:#fff1d6;color:#8a5b00">This month is still running. Days after {{ $p['through']->format('d M') }} are not counted yet, so pay shown is earned so far.</div>@endif
<div class="tablewrap"><table>
<thead><tr><th>Staff</th><th class="num">Salary</th><th class="num">Present</th><th class="num">Half</th><th class="num">Paid leave</th><th class="num">Weekly off</th><th class="num">Unpaid leave</th><th class="num">Absent</th><th class="num">Payable days</th><th class="num">Gross pay</th></tr></thead><tbody>
@foreach($p['rows'] as $r)
<tr><td><b>{{ $r['user']->name }}</b><div class="muted small">{{ $r['user']->designation }}</div>
    @if($r['absent_dates'])<div class="small" style="color:#c0392b">Absent: {{ implode(', ', $r['absent_dates']) }}</div>@endif
    @if($r['no_clock_out'])<div class="small" style="color:#8a5b00">No clock-out: {{ implode(', ', $r['no_clock_out']) }}</div>@endif</td>
<td class="num">{{ $r['salary'] !== null ? number_format($r['salary'], 2) : '-' }}</td><td class="num">{{ $r['present'] }}</td><td class="num">{{ $r['half'] }}</td><td class="num">{{ $r['leave_paid'] }}</td><td class="num">{{ $r['off'] }}</td><td class="num">{{ $r['leave_unpaid'] }}</td><td class="num">{{ $r['absent'] }}</td><td class="num"><b>{{ $r['payable'] }}</b></td>
<td class="num"><b>{{ $r['gross'] !== null ? number_format($r['gross'], 2) : 'set salary' }}</b></td></tr>
@endforeach
<tr><th colspan="9">Total gross</th><th class="num">{{ number_format($p['total'], 2) }}</th></tr></tbody></table></div>
<p class="muted small">Pay = monthly salary &divide; {{ $p['days_in_month'] }} days &times; payable days. Gross only: PF, ESI, professional tax, TDS and advances are not deducted here, so confirm those with your accountant before paying. Full day = {{ config('hotel.full_day_hours') }}+ hours, half day = {{ config('hotel.half_day_hours') }}+ hours. Days with no roster entry treat {{ ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][(int) config('hotel.weekly_off_day', 0)] }} as the weekly off.</p>
@endsection
