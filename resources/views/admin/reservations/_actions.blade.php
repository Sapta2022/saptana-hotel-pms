<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
    @if ($r->status === 'pending')
        <form method="post" action="{{ route('admin.reservations.confirm', $r) }}">@csrf<button class="btn sm" type="submit">Confirm</button></form>
    @endif
    @if (in_array($r->status, ['pending','confirmed']))
        <a class="btn sm alt" href="{{ route('admin.checkin.form', $r) }}">Check in</a>
        <form method="post" action="{{ route('admin.reservations.noshow', $r) }}" data-confirm="Mark as no-show?">@csrf<button class="btn sm ghost" type="submit">No-show</button></form>
        <form method="post" action="{{ route('admin.reservations.cancel', $r) }}" data-confirm="Cancel this booking?">@csrf<button class="btn sm danger" type="submit">Cancel</button></form>
    @endif
    @if ($r->status === 'checked_in')
        <a class="btn sm alt" href="{{ route('admin.checkout.form', $r) }}">Check out</a>
    @endif
    @if ($r->form_c_status)
        <a class="btn sm ghost" href="{{ route('admin.formc.sheet', $r) }}" target="_blank">Form C sheet</a>
        <span class="badge {{ $r->form_c_status === 'filed' ? 'b-confirmed' : 'b-pending' }}">Form C {{ $r->form_c_status }}</span>
    @endif
</div>
@if (in_array($r->status, ['pending','confirmed','checked_in']))
<div class="grid g2" style="margin-top:12px">
    <form method="post" action="{{ route('admin.reservations.dates', $r) }}" class="toolbar">@csrf
        <div class="field"><label>Arrival</label><input type="date" name="check_in" value="{{ $r->check_in->toDateString() }}" @readonly($r->status==='checked_in')></div>
        <div class="field"><label>Departure</label><input type="date" name="check_out" value="{{ $r->check_out->toDateString() }}"></div>
        <button class="btn sm ghost" type="submit">Change dates</button>
    </form>
    @if ($r->status === 'checked_in')
    <form method="post" action="{{ route('admin.reservations.room', $r) }}" class="toolbar">@csrf
        <div class="field"><label>Move to room</label><select name="room_id">@foreach(\App\Services\Availability::freeRoomsAll(today(), $r->check_out, $r->id)->where('id', '!=', $r->room_id) as $x)<option value="{{ $x->id }}">{{ $x->number }} ({{ $x->roomType->name }})</option>@endforeach</select></div>
        <div class="field"><label>Reason</label><input name="reason" style="width:140px"></div>
        <button class="btn sm ghost" type="submit">Move</button>
        <div class="small muted" style="width:100%">Charges stay as booked. The old room is marked dirty.</div>
    </form>
    @endif
</div>
@endif
