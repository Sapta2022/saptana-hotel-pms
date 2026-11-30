@extends('layouts.public')
@section('title', 'Booking '.$res->reference)
@section('content')
<div class="wrap" style="padding-top:24px;max-width:720px">
    <div class="flash">Thank you, {{ $res->guest?->name }}. Your booking is {{ $res->status === 'confirmed' ? 'confirmed' : 'received' }}.</div>
    <div class="card">
        <h1>Booking {{ $res->reference }}</h1>
        <p><b>{{ $res->roomType->name }}</b><br>{{ $res->check_in->format('D d M Y') }} to {{ $res->check_out->format('D d M Y') }} ({{ $res->nights() }} night{{ $res->nights() > 1 ? 's' : '' }})<br>{{ $res->adults }} adult(s), {{ $res->children }} child(ren)</p>
        <table><tr><td>Room</td><td class="num">&#8377;{{ number_format($res->room_total, 2) }}</td></tr>
        @if($res->discount > 0)<tr><td>Discount ({{ $res->coupon_code }})</td><td class="num">-&#8377;{{ number_format($res->discount, 2) }}</td></tr>@endif
        @foreach($res->addons as $a)<tr><td>{{ $a->name }}</td><td class="num">&#8377;{{ number_format($a->total, 2) }}</td></tr>@endforeach
        <tr><th>Total incl. GST</th><th class="num">&#8377;{{ number_format($res->total_amount, 2) }}</th></tr></table>
        <p class="muted small">Keep this reference. To view or cancel your booking, use <a href="{{ route('manage') }}">My booking</a> with your mobile number.</p>
        <button class="btn ghost no-print" onclick="window.print()">Print</button>
    </div>
</div>
@endsection
