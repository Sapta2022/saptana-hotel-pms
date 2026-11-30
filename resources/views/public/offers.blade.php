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
        <p class="muted">No offers right now. Book direct for our best standard rate.</p>
    @endforelse
</div>
@endsection
