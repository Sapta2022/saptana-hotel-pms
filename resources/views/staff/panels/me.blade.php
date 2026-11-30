@if ($show)
<div class="card">
    <h3>My day</h3>
    @if($shiftToday)<p>Today: <b>{{ config('hotel.shifts.'.$shiftToday->shift.'.0') }}</b> {{ $shiftToday->starts_at ? $shiftToday->starts_at.' - '.$shiftToday->ends_at : '' }}</p>@else<p class="muted">No shift rostered today.</p>@endif
    @if($open)
        <p>Clocked in at <b>{{ $open->clock_in->format('H:i') }}</b>.</p>
        <form method="post" action="{{ route('admin.me.clock-out') }}" class="geo">@csrf<input type="hidden" name="lat"><input type="hidden" name="lng"><button class="btn alt big" style="width:100%" type="submit">Clock out</button></form>
    @elseif($done)
        <p>Done for today: {{ $done->clock_in->format('H:i') }} to {{ $done->clock_out->format('H:i') }}.</p>
    @else
        <form method="post" action="{{ route('admin.me.clock-in') }}" class="geo">@csrf<input type="hidden" name="lat"><input type="hidden" name="lng"><button class="btn big" style="width:100%" type="submit">Clock in</button></form>
        <p class="small muted">Your phone will ask to share its location so we can confirm you are at the hotel.</p>
    @endif
    @if($week->count())
    <h4 style="margin:14px 0 4px">My shifts this week</h4>
    @foreach($week as $s)<div class="small">{{ $s->shift_date->format('D d M') }}: {{ config('hotel.shifts.'.$s->shift.'.0') }} {{ $s->starts_at ? $s->starts_at.'-'.$s->ends_at : '' }}</div>@endforeach
    @endif
</div>
<div class="card">
    <h3>My leave</h3>
    @foreach($balance as $t => $b)<span class="badge b-pending" style="margin-right:4px">{{ ucfirst($t) }}: {{ $b['left'] }} left</span>@endforeach
    @foreach($leaves as $l)<div class="small" style="margin-top:6px">{{ $l->from_date->format('d M') }} - {{ $l->to_date->format('d M') }} {{ $l->type }} <span class="badge b-{{ $l->status }}">{{ $l->status }}</span>
        @if($l->status==='pending')<form method="post" action="{{ route('admin.me.leave.cancel', $l) }}" style="display:inline">@csrf<button class="btn sm ghost" type="submit">withdraw</button></form>@endif</div>@endforeach
    <form method="post" action="{{ route('admin.me.leave') }}" style="margin-top:10px">@csrf
        <div class="field"><label>From</label><input type="date" name="from_date" required></div>
        <div class="field"><label>To</label><input type="date" name="to_date" required></div>
        <div class="field"><label>Type</label><select name="type">@foreach(\App\Services\LeaveService::TYPES as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label>Reason</label><input name="reason"></div>
        <button class="btn" type="submit" style="width:100%">Ask for leave</button></form>
</div>
<script>
document.querySelectorAll('form.geo').forEach(function(f){
  f.addEventListener('submit',function(e){
    if(f.dataset.done){return;}
    e.preventDefault();
    var go=function(){f.dataset.done=1;f.submit();};
    if(!navigator.geolocation){go();return;}
    navigator.geolocation.getCurrentPosition(function(p){f.lat.value=p.coords.latitude;f.lng.value=p.coords.longitude;go();},go,{enableHighAccuracy:true,timeout:10000,maximumAge:30000});
  });
});
</script>
@endif
