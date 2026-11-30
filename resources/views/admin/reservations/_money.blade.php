@php $paid = $r->paid(); $bal = $r->balance(); $inv = $r->invoices()->where('status','issued')->first(); @endphp
<hr style="border:0;border-top:1px solid #e4e7ee;margin:14px 0">
<div class="stats" style="margin-bottom:10px">
    <div class="stat"><b>{{ \App\Support\Money::inr($paid) }}</b><span>Received</span></div>
    <div class="stat"><b style="color:{{ $bal > 0 ? '#c0392b' : '#1b8a5a' }}">{{ \App\Support\Money::inr($bal) }}</b><span>Balance</span></div>
</div>
@foreach ($r->payments()->where('status','paid')->latest('id')->get() as $p)
    <div class="small muted">{{ optional($p->paid_at)->format('d M H:i') }} &middot; {{ $p->type }} {{ $p->method }} {{ $p->type === 'refund' ? '-' : '' }}{{ number_format($p->amount, 2) }}@if($p->demo) (demo)@endif</div>
@endforeach
@if (\App\Support\Access::allows(auth()->user(), 'billing'))
<form method="post" action="{{ route('admin.payments.record', $r) }}" class="toolbar" style="margin-top:10px">@csrf
    <div class="field"><label>Amount</label><input type="number" step="0.01" name="amount" value="{{ $bal > 0 ? $bal : '' }}" required style="width:110px"></div>
    <div class="field"><label>Method</label><select name="method">@foreach(['cash','upi','card','bank','cheque','other'] as $m)<option>{{ $m }}</option>@endforeach</select></div>
    <div class="field"><label>Type</label><select name="type"><option value="payment">Payment</option><option value="advance">Advance</option><option value="refund">Refund</option></select></div>
    <div class="field"><label>Ref</label><input name="reference" style="width:110px" placeholder="UPI ref / slip"></div>
    <button class="btn sm" type="submit">Record</button>
</form>
@if (in_array($r->status, ['checked_in','checked_out']))
    <p><a class="btn sm ghost" href="{{ route('admin.folio.show', $r) }}">Folio &amp; split bills</a></p>
@endif
@if ($inv)
    <p><a class="btn sm" href="{{ route('admin.invoices.show', $inv) }}">View invoice {{ $inv->number }}</a></p>
@elseif (! in_array($r->status, ['cancelled','no_show']))
    <form method="post" action="{{ route('admin.invoices.issue', $r) }}" class="toolbar">@csrf
        <div class="field"><label>Bill to (if company)</label><input name="bill_to_name" placeholder="Leave blank for guest name"></div>
        <div class="field"><label>GSTIN</label><input name="bill_to_gstin" style="width:150px"></div>
        <button class="btn sm ghost" type="submit">Issue GST invoice</button>
    </form>
@endif
@endif
@if (\App\Support\Access::allows(auth()->user(), 'messages'))
<div style="margin-top:10px"><b class="small">Message the guest</b>
<form method="post" action="{{ route('admin.messages.send', $r) }}" class="toolbar">@csrf
    <div class="field"><select name="template">@foreach(\App\Services\Messenger::KEYS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <button class="btn sm ghost" type="submit">Send email + log</button>
    @if ($r->guest?->phone)<a class="btn sm" target="_blank" href="{{ route('admin.messages.whatsapp', [$r, 'booking_confirmation']) }}">WhatsApp confirmation</a>@endif
</form></div>
@endif
