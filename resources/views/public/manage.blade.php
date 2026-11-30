@extends('layouts.public')
@section('title', 'My booking')
@section('content')
<div class="wrap" style="padding-top:24px;max-width:620px">
    <h1>My booking</h1>
    @if ($notfound)<div class="flash err">We could not find a booking with that reference and mobile number.</div>@endif
    @if (! $res)
    <form class="card" method="get" action="{{ route('manage') }}">
        <div class="field"><label>Booking reference</label><input name="reference" placeholder="BKXXXXXX" required></div>
        <div class="field"><label>Mobile number used for booking</label><input name="phone" required></div>
        <button class="btn" type="submit">Find booking</button>
    </form>
    @else
    <div class="card">
        <h2>{{ $res->reference }} <span class="badge b-{{ $res->status }}">{{ str_replace('_',' ',$res->status) }}</span></h2>
        <p><b>{{ $res->roomType->name }}</b><br>{{ $res->check_in->format('D d M Y') }} to {{ $res->check_out->format('D d M Y') }}<br>Total &#8377;{{ number_format($res->total_amount, 2) }}</p>
        @if (in_array($res->status, ['pending','confirmed']))
        <form method="post" action="{{ route('cancel', $res->reference) }}" data-confirm="Cancel this booking?">@csrf
            <input type="hidden" name="phone" value="{{ request('phone') }}">
            <button class="btn danger" type="submit">Cancel booking</button>
        </form>
        <p class="muted small">{{ $currentHotel->cancellation_policy }}</p>
        @endif
    </div>
    @endif
</div>
@endsection
