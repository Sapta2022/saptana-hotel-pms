@extends('layouts.public')
@section('title', 'Pay for booking '.$res->reference)
@section('content')
<div class="wrap" style="padding-top:24px;max-width:620px">
    <h1>Pay for booking {{ $res->reference }}</h1>
    <div class="card">
        <p><b>{{ $res->roomType->name }}</b><br>{{ $res->check_in->format('D d M') }} &rarr; {{ $res->check_out->format('D d M Y') }}<br>
        Booking total {{ \App\Support\Money::inr($res->total_amount) }}</p>
        <h2>Pay now: {{ \App\Support\Money::inr($amount) }}</h2>
        @if (! $available)
            <div class="flash err">Online payment is not available. Please pay at the hotel.</div>
        @else
            @unless ($live)<div class="flash" style="background:#fff1d6;color:#8a5b00">Demo mode: no real money is taken.</div>@endunless
            <button class="btn alt" id="payBtn" type="button">{{ $live ? 'Pay securely' : 'Pay now (demo)' }}</button>
            <div class="small" id="payMsg" style="margin-top:8px"></div>
        @endif
        <form method="post" action="{{ route('pay.hotel', $res->reference) }}" style="margin-top:14px">@csrf
            <button class="btn ghost" type="submit">I will pay at the hotel instead</button>
        </form>
    </div>
</div>
@if ($available)
@push('scripts')
@if ($live)<script src="https://checkout.razorpay.com/v1/checkout.js"></script>@endif
<script>
(function(){
  var csrf='{{ csrf_token() }}',msg=document.getElementById('payMsg');
  function post(url,data){return fetch(url,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,Accept:'application/json'},body:JSON.stringify(data||{})}).then(function(r){return r.json().then(function(j){j._ok=r.ok;return j;});});}
  document.getElementById('payBtn').addEventListener('click',function(){
    msg.textContent='Starting payment...';
    post('{{ route('pay.start', $res->reference) }}').then(function(o){
      if(!o._ok){msg.textContent=o.message||'Could not start payment.';return;}
      if(!o.live){post('{{ route('pay.demo', $res->reference) }}').then(function(d){if(d.ok)location=d.redirect;else msg.textContent='Demo payment failed.';});return;}
      var rz=new Razorpay({key:o.key,amount:o.amount,currency:'INR',name:o.name,description:o.description,order_id:o.order_id,prefill:o.prefill,
        handler:function(resp){post('{{ route('pay.verify', $res->reference) }}',{payment_id:o.payment_id,razorpay_payment_id:resp.razorpay_payment_id,razorpay_signature:resp.razorpay_signature}).then(function(v){if(v.ok)location=v.redirect;else msg.textContent='We could not confirm the payment. If money was deducted it will be matched automatically.';});}});
      rz.open();
    });
  });
})();
</script>
@endpush
@endif
@endsection
