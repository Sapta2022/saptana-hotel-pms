@extends('layouts.admin')
@section('title', $walkin ? 'Walk-in' : 'New booking')
@section('content')
<div class="topbar"><h1>{{ $walkin ? 'Walk-in guest' : 'New booking' }}</h1><a class="btn ghost" href="{{ route('admin.reservations.index') }}">Back</a></div>
<form method="post" action="{{ route('admin.reservations.store') }}" id="bf" class="grid" style="grid-template-columns:2fr 1fr;align-items:start">@csrf
@if ($walkin)<input type="hidden" name="walkin" value="1">@endif
<div class="card">
    <div class="grid g2">
        <div class="field"><label>Room type *</label><select name="room_type_id" required>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('room_type_id')==$t->id)>{{ $t->name }} - &#8377;{{ number_format($t->base_rate) }}</option>@endforeach</select></div>
        <div class="field"><label>Source</label><select name="source">@foreach (['phone'=>'Phone','walk_in'=>'Walk-in','direct'=>'Direct','corporate'=>'Corporate','agent'=>'Travel agent','ota'=>'OTA (manual entry)'] as $k=>$v)<option value="{{ $k }}" @selected(old('source', $walkin ? 'walk_in' : 'phone')===$k)>{{ $v }}</option>@endforeach</select></div>
        <div class="field"><label>Check-in *</label><input type="date" name="check_in" value="{{ old('check_in', today()->toDateString()) }}" required></div>
        <div class="field"><label>Check-out *</label><input type="date" name="check_out" value="{{ old('check_out', today()->addDay()->toDateString()) }}" required></div>
        <div class="field"><label>Adults</label><input type="number" name="adults" min="1" value="{{ old('adults', 2) }}"></div>
        <div class="field"><label>Children</label><input type="number" name="children" min="0" value="{{ old('children', 0) }}"></div>
        <div class="field"><label>Guest name *</label><input name="name" value="{{ old('name') }}" required></div>
        <div class="field"><label>Phone</label><input name="phone" value="{{ old('phone') }}"></div>
        <div class="field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}"></div>
        <div class="field"><label>Coupon</label><input name="coupon" value="{{ old('coupon') }}"><div class="small" id="cmsg"></div></div>
        <div class="field"><label>Corporate / agent account</label><select name="company_id"><option value="">-</option>@foreach ($companies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="field"><label>Rate plan</label><select name="rate_plan_id"><option value="">Standard rate</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->company_id ? ' (corporate)' : '' }}</option>@endforeach</select></div>
        <div class="field"><label>Package</label><select name="package_id"><option value="">No package</option>@foreach ($packages as $pk)<option value="{{ $pk->id }}">{{ $pk->name }} - {{ $pk->nights }} night(s), &#8377;{{ number_format($pk->price) }}</option>@endforeach</select></div>
        <div class="field"><label>Booking status</label><select name="status"><option value="confirmed">Confirmed</option><option value="pending">Pending (hold)</option></select></div>
        <div class="field"><label>OTA name (if OTA)</label><input name="ota_name" value="{{ old('ota_name') }}"></div>
        <div class="field"><label>OTA reference</label><input name="ota_reference" value="{{ old('ota_reference') }}"></div>
    </div>
    @if ($addons->count())<h3>Extras</h3>@foreach ($addons as $a)<label style="font-weight:400"><input type="checkbox" class="addon" name="addons[{{ $a->id }}]" value="1"> {{ $a->name }} - &#8377;{{ number_format($a->price) }} {{ str_replace('_',' ',$a->charge_type) }}</label>@endforeach @endif
    <div class="field" style="margin-top:10px"><label>Special requests</label><textarea name="special_requests">{{ old('special_requests') }}</textarea></div>
    <div class="field"><label>Internal notes</label><textarea name="notes">{{ old('notes') }}</textarea></div>
    <button class="btn" type="submit">Create booking</button>
</div>
<div class="summary" id="sum"><b>Price summary</b></div>
</form>
@push('scripts')
<script>
(function(){
  var f=document.getElementById('bf'),sum=document.getElementById('sum'),t;
  function money(n){return '₹'+Number(n).toLocaleString('en-IN',{maximumFractionDigits:2});}
  function q(){
    var fd=new FormData(f),p=new URLSearchParams();
    ['room_type_id','check_in','check_out','adults','children','coupon','rate_plan_id','package_id'].forEach(function(k){p.append(k,fd.get(k)||'');});
    document.querySelectorAll('.addon:checked').forEach(function(c){p.append(c.name,1);});
    fetch('{{ route('admin.quote') }}?'+p.toString(),{headers:{Accept:'application/json'}}).then(function(r){return r.json();}).then(function(d){
      var h='<b>Price summary</b><div class="row"><span>'+d.nights+' night(s)</span><span>'+money(d.room_total)+'</span></div>';
      if(d.discount>0)h+='<div class="row"><span>Discount</span><span>-'+money(d.discount)+'</span></div>';
      d.addons.forEach(function(a){h+='<div class="row"><span>'+a.name+'</span><span>'+money(a.total)+'</span></div>';});
      if(d.plan_error)h+='<div class="flash err">'+d.plan_error+'</div>';
      h+='<div class="row"><span>GST</span><span>'+money(d.tax_total)+'</span></div><div class="row tot"><span>Total</span><span>'+money(d.grand_total)+'</span></div><div class="small muted">Rooms left: '+d.left+'</div>';
      sum.innerHTML=h;var m=document.getElementById('cmsg');m.textContent=d.coupon_error||(d.coupon_ok?'Coupon applied':'');
    });
  }
  f.addEventListener('input',function(){clearTimeout(t);t=setTimeout(q,300);});q();
})();
</script>
@endpush
@endsection
