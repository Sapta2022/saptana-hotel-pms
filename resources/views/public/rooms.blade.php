@extends('layouts.public')
@section('title', 'Rooms and rates - '.$currentHotel->name)
@section('content')
<div class="wrap" style="padding-top:24px">
    <h1>Rooms and rates</h1>
    @include('public._search')
    @if ($from)<p class="muted">Showing availability for {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }} ({{ $from->diffInDays($to) }} night{{ $from->diffInDays($to) > 1 ? 's' : '' }})</p>@endif
    <div class="rooms">
        @foreach ($types as $t) @include('public._room', ['t' => $t]) @endforeach
    </div>
</div>
@endsection
