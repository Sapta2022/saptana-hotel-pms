@extends('layouts.admin')
@section('title', $i->number)
@section('content')
<div class="topbar"><h1>Invoice {{ $i->number }}</h1><div><button class="btn" onclick="window.print()">Print</button> <a class="btn ghost" href="{{ route('admin.chain.hotel', $i->hotel) }}">Back</a></div></div>
<div class="card" style="max-width:720px">
<p><b>{{ config('hotel.seller.name', 'Saptana') }}</b><br><span class="muted small">{{ config('hotel.seller.address', '') }} {{ config('hotel.seller.gstin') ? 'GSTIN '.config('hotel.seller.gstin') : '' }}</span></p>
<p>Bill to: <b>{{ $i->hotel->name }}</b><br>{{ $i->hotel->address }} {{ $i->hotel->city }}<br>{{ $i->hotel->gstin ? 'GSTIN '.$i->hotel->gstin : '' }}</p>
<p>Date: {{ $i->created_at->format('d M Y') }} &middot; Status: <b>{{ $i->status }}</b>{{ $i->paid_on ? ' on '.$i->paid_on->format('d M Y') : '' }}</p>
<table>
<tr><td>{{ $i->description }}</td><td class="num">&#8377;{{ number_format($i->amount, 2) }}</td></tr>
<tr><td>GST ({{ config('hotel.saas_gst') }}%)</td><td class="num">&#8377;{{ number_format($i->gst, 2) }}</td></tr>
<tr><th>Total</th><th class="num">&#8377;{{ number_format($total, 2) }}</th></tr>
</table>
<p class="muted small">Draft layout. Add your legal name, address, GSTIN, SAC code and bank details under config/hotel.php before sending this to a customer, and check the format with your CA.</p>
</div>
@endsection
