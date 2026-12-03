<div class="room">
    <div class="pic"><span>{{ $t->name }}</span></div>
    <div class="body">
        <h3>{{ $t->name }}</h3>
        <div class="muted small">{{ $t->description }}</div>
        <div>@foreach ((array) $t->amenities as $a)<span class="tag">{{ $a }}</span>@endforeach</div>
        <div class="small muted">Up to {{ $t->max_adults }} adults, {{ $t->max_children }} child</div>
        <div style="margin-top:auto"><span class="price">&#8377;{{ number_format($t->from_price ?? $t->base_rate) }}</span> <span class="muted small">per night + tax</span></div>
        @if (isset($t->left) && $t->left !== null)
            @if ($t->left < 1)<span class="badge b-cancelled">Sold out</span>
            @else
                @if ($t->left <= 3)<span class="badge b-pending">Only {{ $t->left }} left</span>@endif
                <a class="btn alt" href="{{ route('book', ['slug' => $t->slug, 'check_in' => optional($from)->toDateString(), 'check_out' => optional($to)->toDateString(), 'adults' => $adults ?? 2, 'children' => request('children', 0)]) }}">Book this room</a>
            @endif
        @else
            <a class="btn" href="{{ route('book', ['slug' => $t->slug]) }}">Book this room</a>
        @endif
    </div>
</div>
