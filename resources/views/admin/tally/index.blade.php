@extends('layouts.admin')
@section('title', 'Tally export')
@section('content')
<div class="topbar"><h1>Tally export</h1></div>
<p class="muted">Gives your accountant the hotel's sales and receipts as an XML file that Tally can import, or a plain CSV. <b>Not yet tried on a live Tally.</b> Import into a test company first, and let your CA confirm the ledger names below.</p>
<form method="get" class="card" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
    <div class="field"><label>From</label><input type="date" name="from" value="{{ $from->toDateString() }}"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="{{ $to->toDateString() }}"></div>
    <button class="btn" type="submit">Preview</button>
</form>
<div class="stats">
    <div class="stat"><b>{{ $sales }}</b><span>Sales vouchers (GST invoices)</span></div>
    <div class="stat"><b>{{ $money }}</b><span>Receipt / payment vouchers</span></div>
    <div class="stat"><b>{{ count($v['parties']) }}</b><span>Party ledgers</span></div>
</div>
<form method="get" action="{{ route('admin.tally.download') }}" class="card">
    <input type="hidden" name="from" value="{{ $from->toDateString() }}"><input type="hidden" name="to" value="{{ $to->toDateString() }}">
    <label style="font-weight:400"><input type="checkbox" name="sales" value="1" checked> Sales vouchers</label>
    <label style="font-weight:400"><input type="checkbox" name="receipts" value="1" checked> Receipts and refunds</label>
    <label style="font-weight:400"><input type="checkbox" name="masters" value="1" checked> Create missing ledgers</label><br><br>
    <button class="btn" name="format" value="xml" type="submit">Download Tally XML</button>
    <button class="btn ghost" name="format" value="csv" type="submit">Download CSV day book</button>
</form>
<div class="card"><h3>Ledger names</h3>
<form method="post" action="{{ route('admin.tally.settings') }}" class="grid g3">@csrf
@foreach ([['company','Company name in Tally'],['sales_room','Room sales ledger'],['sales_restaurant','Restaurant sales ledger'],['sales_other','Other income ledger'],['cgst','CGST ledger'],['sgst','SGST ledger'],['roundoff','Round-off ledger'],['cash','Cash ledger'],['bank','Bank ledger (card, UPI, online)'],['walkin','Party for guests with no name']] as [$k, $l])
    <div class="field"><label>{{ $l }}</label><input name="{{ $k }}" value="{{ $s[$k] }}"></div>
@endforeach
    <div><button class="btn" type="submit">Save names</button></div>
</form>
<p class="muted small">Credit-account bills to companies show as sales to the company's name; money taken from guests shows as receipts against the guest's name. Names must match your books, or tick "Create missing ledgers". IGST (out-of-state corporate bills) is not handled yet: every invoice is split into CGST and SGST.</p></div>
@endsection
