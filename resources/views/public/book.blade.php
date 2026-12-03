@extends('layouts.public')
@section('title', 'Book '.$type->name)
@section('content')
<div class="wrap" style="padding-top:24px">
    <h1>Book: {{ $type->name }}</h1>
    @if ($left < 1)<div class="flash err">This room type is sold out for those dates. <a href="{{ route('rooms', request()->only('check_in','check_out','adults')) }}">Try other dates or rooms</a>.</div>@endif
    <form method="post" action="{{ route('book.store') }}" id="bf">@csrf
    <input type="hidden" name="room_type_id" value="{{ $type->id }}">
    <div class="grid" style="grid-template-columns:2fr 1fr;align-items:start">
        <div class="card">
            <div class="grid g2">
                <div class="field"><label>Check-in</label><input type="date" name="check_in" value="{{ old('check_in', $from->toDateString()) }}" min="{{ today()->toDateString() }}" required></div>
                <div class="field"><label>Check-out</label><input type="date" name="check_out" value="{{ old('check_out', $to->toDateString()) }}" required></div>
                <div class="field"><label>Adults</label><input type="number" name="adults" min="1" max="{{ $type->max_adults + 1 }}" value="{{ old('adults', $adults) }}"></div>
                <div class="field"><label>Children</label><input type="number" name="children" min="0" max="{{ $type->max_children + 1 }}" value="{{ old('children', $children) }}"></div>
            </div>
            @if ($plans->count() || $packages->count())
            <div class="grid g2">
                @if ($plans->count())<div class="field"><label>Rate</label><select name="rate_plan_id"><option value="">Standard rate</option>@foreach ($plans as $p)<option value="{{ $p->id }}" @selected(old('rate_plan_id')==$p->id)>{{ $p->name }}@if($p->meal_plan) ({{ $p->meal_plan }})@endif{{ $p->refundable ? '' : ' - non-refundable' }}</option>@endforeach</select></div>@endif
                @if ($packages->count())<div class="field"><label>Package</label><select name="package_id" id="pkg"><option value="">No package</option>@foreach ($packages as $pk)<option value="{{ $pk->id }}" data-nights="{{ $pk->nights }}" @selected(old('package_id', $package?->id)==$pk->id)>{{ $pk->name }} - {{ $pk->nights }} night(s), ₹{{ number_format($pk->price) }} + GST</option>@endforeach</select></div>@endif
            </div>
            @endif
            <h3>Your details</h3>
            <div class="grid g2">
                <div class="field"><label>Full name</label><input name="name" value="{{ old('name') }}" required></div>
                <div class="field"><label>Mobile number</label><input name="phone" value="{{ old('phone') }}" required></div>
                <div class="field"><label>Email (optional)</label><input type="email" name="email" value="{{ old('email') }}"></div>
                <div class="field"><label>Coupon code</label><input name="coupon" id="coupon" value="{{ old('coupon') }}"><div class="small" id="cmsg"></div></div>
            </div>
            @if ($addons->count())
                <h3>Extras</h3>
                @foreach ($addons as $a)
                    <label style="font-weight:400"><input type="checkbox" class="addon" name="addons[{{ $a->id }}]" value="1"> {{ $a->name }} &mdash; &#8377;{{ number_format($a->price) }} {{ str_replace('_',' ',$a->charge_type) }}</label>
                @endforeach
            @endif
            <div class="field" style="margin-top:12px"><label>Special requests</label><textarea name="special_requests">{{ old('special_requests') }}</textarea></div>
            <div class="field"><label>Payment</label>
                <select name="payment_mode">
                    <option value="pay_at_hotel">Pay at the hotel</option>
                    @if (\App\Services\PaymentGateway::available())
                        <option value="advance_online">Pay {{ $currentHotel->advance_percent }}% advance online</option>
                        <option value="online">Pay full amount online</option>
                    @endif
                </select>
            </div>
            <button class="btn alt" type="submit" @disabled($left < 1)>Confirm booking</button>
            <p class="muted small">{{ $currentHotel->cancellation_policy }}</p>
        </div>
        <div class="summary" id="sum"><b>Price summary</b><div class="muted small">Loading...</div></div>
    </div>
    </form>
</div>
@push('scripts')
<script>
(function(){
  var f=document.getElementById('bf'),sum=document.getElementById('sum'),t;
  function money(n){return '₹'+Number(n).toLocaleString('en-IN',{maximumFractionDigits:2});}
  function q(){
    var fd=new FormData(f),p=new URLSearchParams();
    ['room_type_id','check_in','check_out','adults','children','coupon','rate_plan_id','package_id'].forEach(function(k){p.append(k,fd.get(k)||'');});
    document.querySelectorAll('.addon:checked').forEach(function(c){p.append(c.name,1);});
    fetch('{{ route('quote') }}?'+p.toString(),{headers:{Accept:'application/json'}}).then(function(r){return r.json();}).then(function(d){
      var h='<b>Price summary</b><div class="row"><span>'+d.nights+' night(s) room</span><span>'+money(d.room_total)+'</span></div>';
      if(d.discount>0)h+='<div class="row"><span>Coupon discount</span><span>-'+money(d.discount)+'</span></div>';
      d.addons.forEach(function(a){h+='<div class="row"><span>'+a.name+'</span><span>'+money(a.total)+'</span></div>';});
      h+='<div class="row"><span>GST</span><span>'+money(d.tax_total)+'</span></div><div class="row tot"><span>Total</span><span>'+money(d.grand_total)+'</span></div>';
      if(d.plan_error)h+='<div class="flash err" style="margin-top:8px">'+d.plan_error+'</div>';
      if(d.left<1)h+='<div class="flash err" style="margin-top:8px">Sold out for these dates</div>';
      else if(d.left<=3)h+='<div class="small" style="color:var(--gold);margin-top:6px">Only '+d.left+' left</div>';
      sum.innerHTML=h;
      var m=document.getElementById('cmsg');
      m.textContent=d.coupon_error?d.coupon_error:(d.coupon_ok?'Coupon applied':'');m.style.color=d.coupon_error?'#c0392b':'#1b8a5a';
    });
  }
  var pk=document.getElementById('pkg');
  if(pk)pk.addEventListener('change',function(){var o=pk.options[pk.selectedIndex],n=parseInt(o.getAttribute('data-nights')||0,10),ci=f.elements['check_in'].value;
    if(n&&ci){var d=new Date(ci+'T00:00:00');d.setDate(d.getDate()+n);f.elements['check_out'].value=d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2);}});
  f.addEventListener('input',function(){clearTimeout(t);t=setTimeout(q,300);});q();
})();
</script>
@endpush
@endsection
