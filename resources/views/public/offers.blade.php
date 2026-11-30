@extends('layouts.public')
@section('title', 'Offers - '.$currentHotel->name)
@section('content')
<div class="wrap" style="padding-top:24px">
    <h1>Offers</h1>
    @forelse ($offers as $o)
        <div class="offer"><b>{{ $o->title }}</b> @if($o->badge)<span class="badge">{{ $o->badge }}</span>@endif<br>{{ $o->description }}
        @if($o->coupon_code)<br>Use code <b>{{ $o->coupon_code }}</b> when you book.@endif
        @if($o->valid_to)<br><span class="muted small">Valid till {{ $o->valid_to->format('d M Y') }}</span>@endif</div>
    @empty
        @if (! $packages->count())<p class="muted">No offers right now. Book direct for our best standard rate.</p>@endif
    @endforelse
    @if ($packages->count())
        <h2 style="margin-top:24px">Packages</h2>
        @foreach ($packages as $pk)
        <div class="offer"><b>{{ $pk->name }}</b> <span class="badge">{{ $pk->nights }} night(s)</span><br>{{ $pk->description }}
            @if ($pk->inclusions)<br>Includes: {{ implode(', ', $pk->inclusions) }}.@endif
            <br><b>₹{{ number_format($pk->price) }}</b> for the stay, plus GST{{ $pk->roomType ? ' ('.$pk->roomType->name.')' : '' }}.
            @php $slug = ($pk->roomType ?? \App\Models\RoomType::query()->where('active', true)->orderBy('sort')->first())?->slug; @endphp
            @if ($slug)<a class="btn alt" style="margin-left:8px" href="{{ route('book', ['slug' => $slug, 'package' => $pk->id, 'check_in' => today()->addDay()->toDateString()]) }}">Book this package</a>@endif</div>
        @endforeach
    @endif
</div>
@endsection
