@extends('layouts.public')
@section('title', ($currentHotel->name ?? 'Hotel').' - Book direct')
@section('content')
<section class="hero"><div class="wrap">
    <span class="eyebrow">{{ $currentHotel->city ?: 'Welcome' }} &middot; Book direct</span>
    <h1>{{ $currentHotel->name }}</h1>
    <span class="rule"></span>
    <p>{{ $currentHotel->tagline ?: 'Comfortable rooms, honest prices. Book direct with us.' }}</p>
    @include('public._search')
</div></section>
@if ($offers->count())
<section class="section"><div class="wrap">
    <span class="eyebrow">Offers</span>
    <h2>Reasons to book <em>direct</em></h2>
    <div class="numlist">
    @foreach ($offers as $o)
        <div class="numitem"><i>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</i>
            <h3>{{ $o->title }} @if($o->badge)<span class="badge" style="vertical-align:middle">{{ $o->badge }}</span>@endif</h3>
            <div class="muted">{{ $o->description }}</div>
            @if($o->coupon_code)<div style="margin-top:10px" class="small">Use code <span class="code">{{ $o->coupon_code }}</span></div>@endif</div>
    @endforeach
    </div>
</div></section>
@endif
<section class="section"><div class="wrap">
    <span class="eyebrow">Our rooms</span>
    <h2>Rest, <em>properly</em></h2>
    <div class="roomgrid">
        @foreach ($types as $t)
            @include('public._room', ['t' => $t, 'from' => null, 'to' => null])
        @endforeach
    </div>
    <p><a class="btn ghost" href="{{ route('rooms') }}">See all rooms and rates</a></p>
</div></section>
<section class="section"><div class="wrap">
    <div class="numlist">
        <div class="numitem"><i>01</i><h3>Best direct rate</h3><div class="muted">No middleman, no booking fee. The price you see is the price you pay, plus GST.</div></div>
        <div class="numitem"><i>02</i><h3>Pay at the hotel</h3><div class="muted">Book now and settle the bill when you arrive. Online payment is there too if you prefer it.</div></div>
        <div class="numitem"><i>03</i><h3>Your booking, online</h3><div class="muted">Look up or change your reservation any time with your reference number and phone.</div></div>
    </div>
    @if ($currentHotel->about)<div style="max-width:720px;margin-top:40px"><span class="eyebrow">About us</span><h2 style="margin-top:10px">{{ $currentHotel->name }}</h2><p class="muted" style="font-size:1.05rem">{{ $currentHotel->about }}</p></div>@endif
</div></section>
@endsection
