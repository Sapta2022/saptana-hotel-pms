@extends('layouts.public')
@section('title', ($currentHotel->name ?? 'Hotel').' - Book direct')
@section('content')
<section class="hero"><div class="wrap">
    <h1>{{ $currentHotel->name }}</h1>
    <p>{{ $currentHotel->tagline ?: 'Comfortable rooms, honest prices. Book direct with us.' }}</p>
    @include('public._search')
</div></section>
<div class="wrap">
    @if ($offers->count())
        <h2 style="margin-top:30px">Offers</h2>
        @foreach ($offers as $o)
            <div class="offer"><b>{{ $o->title }}</b> @if($o->badge)<span class="badge">{{ $o->badge }}</span>@endif<br><span class="muted">{{ $o->description }}</span>
            @if($o->coupon_code)<br>Use code <b>{{ $o->coupon_code }}</b>@endif</div>
        @endforeach
    @endif
    <h2 style="margin-top:30px">Our rooms</h2>
    <div class="rooms">
        @foreach ($types as $t)
            @include('public._room', ['t' => $t, 'from' => null, 'to' => null])
        @endforeach
    </div>
    <p><a class="btn ghost" href="{{ route('rooms') }}">See all rooms</a></p>
    @if ($currentHotel->about)<div class="card" style="margin-top:20px"><h2>About us</h2><p>{{ $currentHotel->about }}</p></div>@endif
</div>
@endsection
