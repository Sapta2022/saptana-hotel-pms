@extends('layouts.admin')
@section('title', 'Check out '.$r->reference)
@section('content')
@php $bal = $r->balance(); @endphp
<div class="topbar"><h1>Check out: {{ $r->guest?->name }} <span class="muted">room {{ $r->room?->number }}</span></h1><a class="btn ghost" href="{{ route('admin.reservations.show', $r) }}">Back</a></div>
<div class="grid g2" style="align-items:start">
<div class="card">
    <h3>Bill so far</h3>
    <table>
        @foreach ($r->nightly_rates ?? [] as $n)<tr><td>{{ \Carbon\Carbon::parse($n['date'])->format('d M') }} room</td><td class="num">{{ number_format($n['net'] ?? $n['rate'], 2) }}</td></tr>@endforeach
        @foreach ($r->addons as $a)<tr><td>{{ $a->name }}</td><td class="num">{{ number_format($a->total, 2) }}</td></tr>@endforeach
        <tr><td>GST (room &amp; add-ons)</td><td class="num">{{ number_format($r->total_amount - collect($r->nightly_rates ?? [])->sum('net') - $r->addons->sum('total'), 2) }}</td></tr>
        @foreach ($r->folioItems()->where('voided', false)->orderBy('posted_on')->get() as $f)<tr><td>{{ $f->description }} <span class="muted small">({{ $f->posted_on->format('d M') }}, incl. GST)</span></td><td class="num">{{ number_format($f->total, 2) }}</td></tr>@endforeach
        <tr><th>Total</th><th class="num">{{ \App\Support\Money::inr($r->billTotal()) }}</th></tr>
        <tr><td>Received</td><td class="num">{{ number_format($r->paid(), 2) }}</td></tr>
        <tr><th>Balance due</th><th class="num" style="color:{{ $bal > 0.009 ? '#c0392b' : '#1b8a5a' }}">{{ \App\Support\Money::inr($bal) }}</th></tr>
    </table>
    @if ($bal > 0.009 && \App\Support\Access::allows(auth()->user(), 'billing'))
    <form method="post" action="{{ route('admin.payments.record', $r) }}" class="toolbar" style="margin-top:10px">@csrf<input type="hidden" name="type" value="payment">
        <div class="field"><label>Take payment</label><input type="number" step="0.01" name="amount" value="{{ $bal }}" style="width:120px"></div>
        <div class="field"><label>Method</label><select name="method">@foreach(['cash','upi','card','bank','cheque'] as $m)<option>{{ $m }}</option>@endforeach</select></div>
        <button class="btn sm" type="submit">Record payment</button></form>
    @endif
</div>
<form class="card" method="post" action="{{ route('admin.checkout.store', $r) }}">@csrf
    <h3>Check out</h3>
    @if ($r->check_out->gt(today()))<label style="font-weight:400"><input type="checkbox" name="shorten" value="1"> Guest is leaving early: charge only the nights stayed</label><br>@endif
    <label style="font-weight:400"><input type="checkbox" name="issue_invoice" value="1" checked> Issue the GST invoice and message the guest</label>
    @if ($bal > 0.009 && $r->company)
        @php $avail = \App\Support\CompanyLedger::available($r->company); @endphp
        <div class="flash" style="margin-top:10px;background:#fff1d6;color:#8a5b00">
            <label style="font-weight:400"><input type="checkbox" name="charge_to_company" value="1" checked> Bill the balance of {{ \App\Support\Money::inr($bal) }} to <b>{{ $r->company->name }}</b></label>
            <div class="small">Credit available: {{ $avail === null ? 'no limit set' : \App\Support\Money::inr($avail) }}@if($avail !== null && $bal > $avail) <b style="color:#c0392b">&middot; over the limit{{ auth()->user()->hasRole('manager') ? ' (manager can override)' : ': ask a manager' }}</b>@endif</div>
            @if (auth()->user()->hasRole('manager'))<label style="font-weight:400"><input type="checkbox" name="override" value="1"> Override credit limit</label> <input name="override_reason" placeholder="Reason if overriding">@endif
        </div>
    @elseif ($bal > 0.009)
        @if (auth()->user()->hasRole('manager'))
        <div class="flash err" style="margin-top:10px"><b>Balance of {{ \App\Support\Money::inr($bal) }} is unpaid.</b> Take payment first, or as a manager check out anyway:
            <label style="font-weight:400"><input type="checkbox" name="override" value="1"> Check out with balance</label>
            <input name="override_reason" placeholder="Reason (required)"></div>
        @else
        <div class="flash err" style="margin-top:10px">Balance of {{ \App\Support\Money::inr($bal) }} is unpaid. Take payment first, or ask a manager.</div>
        @endif
    @endif
    <p style="margin-top:12px"><button class="btn alt" type="submit">Check out</button></p>
</form>
</div>
@endsection
