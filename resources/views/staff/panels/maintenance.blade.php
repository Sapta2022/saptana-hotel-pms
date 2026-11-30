@if ($show)
<div class="card">
    <h3>Repairs</h3>
    @forelse ($tickets as $t)
    <div class="kcard">
        <b>{{ $t->title }}</b> <span class="badge b-{{ $t->status }}">{{ str_replace('_',' ',$t->status) }}</span>
        <div class="small muted">{{ $t->room ? 'Room '.$t->room->number : $t->area }} &middot; <span class="{{ in_array($t->priority, ['high','urgent']) ? 'pri-high' : '' }}">{{ $t->priority }}</span> {{ $t->description }}</div>
        @if ($t->status === 'open')<form method="post" action="{{ route('admin.maintenance.start', $t) }}" style="margin-top:6px">@csrf<button class="btn sm" type="submit">I'm on it</button></form>@endif
        <form method="post" action="{{ route('admin.maintenance.resolve', $t) }}" style="margin-top:6px;display:flex;gap:4px">@csrf<input name="resolution" placeholder="What did you do?" required style="flex:1"><button class="btn sm alt" type="submit">Fixed</button></form>
    </div>
    @empty<p class="muted">No open repairs.</p>@endforelse
</div>
@endif
@if ($canReport)
<div class="card">
    <h3>Report a problem</h3>
    <form method="post" action="{{ route('admin.maintenance.store') }}" enctype="multipart/form-data">@csrf
        <div class="field"><label>What is wrong</label><input name="title" required></div>
        <div class="field"><label>Room</label><select name="room_id"><option value="">Not a room</option>@foreach($rooms as $rm)<option value="{{ $rm->id }}">{{ $rm->number }}</option>@endforeach</select></div>
        <div class="field"><label>Urgency</label><select name="priority"><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option><option value="low">Low</option></select></div>
        <div class="field"><label>Photo</label><input type="file" name="photo" accept="image/*" capture="environment"></div>
        <button class="btn big" type="submit" style="width:100%">Send to maintenance</button>
    </form>
</div>
@endif
