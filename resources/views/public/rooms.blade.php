@extends('layouts.public')
@section('title', 'Rooms and rates - '.$currentHotel->name)
@section('content')
<section class="hero" style="padding:52px 0 60px"><div class="wrap"><span class="eyebrow">Stay with us</span><h1 style="font-size:clamp(2.2rem,4.5vw,3.4rem)">Rooms &amp; <em style="display:inline">rates</em></h1>
    @include('public._search')
</div></section>
<div class="wrap" style="padding-top:26px">
    @if ($from)<p class="muted">Showing availability for {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }} ({{ $from->diffInDays($to) }} night{{ $from->diffInDays($to) > 1 ? 's' : '' }})</p>@endif
    <div class="roomgrid">
        @foreach ($types as $t) @include('public._room', ['t' => $t]) @endforeach
    </div>
</div>
@endsection
