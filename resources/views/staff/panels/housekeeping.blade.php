@if ($show)
<div class="card">
    <h3>My rooms to clean</h3>
    @forelse ($tasks as $t)
    @php $left = collect($t->checklist ?? [])->where('done', false)->count(); @endphp
    <div class="kcard">
        <b>Room {{ $t->room?->number }}</b> <span class="badge b-{{ $t->status }}">{{ str_replace('_', ' ', $t->status) }}</span>
        <span class="small {{ in_array($t->priority, ['high','urgent']) ? 'pri-high' : 'muted' }}">{{ $t->priority !== 'normal' ? strtoupper($t->priority) : '' }} {{ \App\Services\HousekeepingService::TYPES[$t->type] ?? $t->type }}</span>
        @if($t->notes)<div class="small muted">{{ $t->notes }}</div>@endif
        @if ($t->status === 'pending')
            <form method="post" action="{{ route('admin.housekeeping.start', $t) }}" style="margin-top:6px">@csrf<button class="btn sm big" type="submit" style="width:100%">Start cleaning</button></form>
        @else
            @foreach ($t->checklist ?? [] as $i => $c)
            <div class="ck"><form method="post" action="{{ route('admin.housekeeping.item', $t) }}">@csrf<input type="hidden" name="index" value="{{ $i }}"><input type="hidden" name="done" value="{{ $c['done'] ? 0 : 1 }}"><button type="submit">{{ $c['done'] ? '☑' : '☐' }}</button></form><span style="{{ $c['done'] ? 'text-decoration:line-through;opacity:.6' : '' }}">{{ $c['text'] }}</span></div>
            @endforeach
            <form method="post" action="{{ route('admin.housekeeping.complete', $t) }}" style="margin-top:8px">@csrf<button class="btn alt big" type="submit" style="width:100%" {{ $left ? 'disabled' : '' }}>{{ $left ? $left.' item(s) left' : 'Room is clean' }}</button></form>
        @endif
    </div>
    @empty<p class="muted">No rooms waiting for you.</p>@endforelse
</div>
@endif
