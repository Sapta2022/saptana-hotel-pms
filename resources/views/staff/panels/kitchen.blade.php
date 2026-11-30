@if ($show)
<div class="card">
    <h3>Orders to cook</h3>
    @forelse ($orders as $o)
    <div class="kcard">
        <b>{{ $o->room ? 'Room '.$o->room->number : ($o->table_label ?: \App\Services\OrderService::TYPES[$o->type]) }}</b> <span class="small muted">{{ $o->number }} &middot; {{ $o->updated_at->diffForHumans() }}</span>
        @foreach ($o->items->whereNotNull('sent_at') as $l)<div>{{ $l->quantity }} &times; {{ $l->name }}@if($l->note) <span class="small muted">({{ $l->note }})</span>@endif</div>@endforeach
        @if ($o->notes)<div class="small" style="color:#c0392b">{{ $o->notes }}</div>@endif
        @if ($o->status === 'sent')<form method="post" action="{{ route('admin.pos.advance', [$o, 'ready']) }}" style="margin-top:6px">@csrf<button class="btn alt big" style="width:100%" type="submit">Ready</button></form>
        @else<span class="badge b-confirmed">ready for pickup</span>@endif
    </div>
    @empty<p class="muted">Nothing waiting.</p>@endforelse
</div>
@endif
