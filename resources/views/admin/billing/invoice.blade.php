@extends($layout)
@section('title', 'Invoice '.$inv->number)
@section('bodyclass', 'paper')
@section('content')
@php $h = $currentHotel; $res = $inv->reservation; @endphp
<div class="@if($layout === 'layouts.public') wrap @endif" style="max-width:860px;margin:{{ $layout === 'layouts.public' ? '20px auto' : '0' }}">
    <div class="topbar no-print">
        <h1>Invoice {{ $inv->number }} <span class="badge b-{{ $inv->status }}">{{ $inv->status }}</span></h1>
        <div>
            <button class="btn" onclick="window.print()">Print</button>
            <a class="btn ghost" href="{{ $signed ? route('admin.invoice.pdf', $inv) : \Illuminate\Support\Facades\URL::signedRoute('invoice.public.pdf', $inv) }}" target="_blank">Download PDF</a>
            @if ($signed)<a class="btn ghost" href="{{ $signed }}" target="_blank">Guest link</a>@endif
        </div>
    </div>
    <div class="card" style="padding:26px">
        <div style="display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap">
            <div><h2 style="margin:0">{{ $h->name }}</h2>{{ $h->address }}, {{ $h->city }} {{ $h->state }}<br>{{ $h->phone }} &middot; {{ $h->email }}<br><b>GSTIN: {{ $h->gstin ?: '-' }}</b></div>
            <div class="right"><h2 style="margin:0">TAX INVOICE</h2>No: <b>{{ $inv->number }}</b><br>Date: {{ $inv->issued_on->format('d M Y') }}<br>@if($res)Booking: {{ $res->reference }}@endif</div>
        </div>
        @if ($inv->status === 'void')<div class="flash err" style="margin-top:12px">VOID - {{ $inv->void_reason }}</div>@endif
        <hr style="border:0;border-top:1px solid #e4e7ee;margin:16px 0">
        <div style="display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap">
            <div><b>Bill to</b><br>{{ $inv->bill_to_name }}<br>{{ $inv->bill_to_address }}@if($inv->bill_to_gstin)<br>GSTIN: {{ $inv->bill_to_gstin }}@endif</div>
            @if ($res)<div class="right"><b>Stay</b><br>{{ $res->check_in->format('d M Y') }} to {{ $res->check_out->format('d M Y') }}<br>{{ $res->nights() }} night(s) &middot; Place of supply: {{ $h->state }}</div>@endif
        </div>
        <table style="margin-top:16px"><thead><tr><th>Description</th><th>SAC</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Taxable</th><th class="num">GST %</th><th class="num">GST</th></tr></thead><tbody>
        @foreach ($inv->lines as $l)
            <tr><td>{{ $l['desc'] }}</td><td>{{ $l['sac'] ?? '' }}</td><td class="num">{{ $l['qty'] }}</td><td class="num">{{ number_format($l['unit'], 2) }}</td><td class="num">{{ number_format($l['taxable'], 2) }}</td><td class="num">{{ rtrim(rtrim(number_format($l['gst_rate'], 2), '0'), '.') }}</td><td class="num">{{ number_format($l['tax'], 2) }}</td></tr>
        @endforeach
        </tbody></table>
        <div class="grid g2" style="margin-top:16px;align-items:start">
            <table><thead><tr><th>GST %</th><th class="num">Taxable</th><th class="num">CGST</th><th class="num">SGST</th></tr></thead><tbody>
            @foreach ($inv->tax_breakup as $b)<tr><td>{{ rtrim(rtrim(number_format($b['rate'], 2), '0'), '.') }}%</td><td class="num">{{ number_format($b['taxable'], 2) }}</td><td class="num">{{ number_format($b['cgst'], 2) }}</td><td class="num">{{ number_format($b['sgst'], 2) }}</td></tr>@endforeach
            </tbody></table>
            <table>
                <tr><td>Taxable value</td><td class="num">{{ number_format($inv->taxable_total, 2) }}</td></tr>
                <tr><td>Total GST</td><td class="num">{{ number_format($inv->tax_total, 2) }}</td></tr>
                <tr><th>Grand total</th><th class="num">{{ \App\Support\Money::inr($inv->grand_total) }}</th></tr>
                @if ($res)@php $paid = $res->paid(); @endphp<tr><td>Received</td><td class="num">{{ number_format($paid, 2) }}</td></tr><tr><td>Balance</td><td class="num">{{ number_format($inv->grand_total - $paid, 2) }}</td></tr>@endif
            </table>
        </div>
        <p style="margin-top:12px"><b>Amount in words:</b> {{ \App\Support\Money::inWords((float) $inv->grand_total) }}</p>
        <p class="muted small">Room SAC 9963 (accommodation). Intra-state supply: CGST + SGST. Subject to {{ $h->city }} jurisdiction. This is a computer generated invoice.</p>
    </div>
    @if ($inv->status === 'issued' && $layout === 'layouts.admin')
    <form class="card no-print" style="margin-top:14px" method="post" action="{{ route('admin.invoices.void', $inv) }}" data-confirm="Void this invoice? The number cannot be reused.">@csrf
        <div class="toolbar"><div class="field"><label>Void reason</label><input name="reason" required placeholder="e.g. Wrong GSTIN"></div><button class="btn danger sm" type="submit">Void invoice</button></div>
    </form>
    @endif
</div>
@endsection
