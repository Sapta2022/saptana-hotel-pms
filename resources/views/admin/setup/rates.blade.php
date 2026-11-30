@extends('layouts.admin')
@section('title', 'Rates & plans')
@section('content')
<h1>Rates, offers and accounts</h1>
<div class="grid g3">
@foreach ([
  'seasonal-rates' => ['Seasonal rates', 'Festival and weekend pricing'],
  'coupons' => ['Coupons', 'Discount codes'],
  'offers' => ['Website offers', 'Banners shown on the site'],
  'addons' => ['Add-ons', 'Breakfast, airport pickup, extra bed'],
  'blocked-dates' => ['Blocked dates', 'Close rooms for repairs or events'],
  'companies' => ['Corporate & agents', 'Credit accounts and commission'],
  'rate-plans' => ['Rate plans', 'Member, corporate, non-refundable'],
  'packages' => ['Packages', 'Room + meals + extras'],
  'group-blocks' => ['Group blocks', 'Hold rooms for weddings, tours'],
] as $k => [$t, $d])
    @if (\App\Support\Resources::get($k))
    <a class="card" href="{{ route('admin.resource.index', $k) }}" style="text-decoration:none"><b>{{ $t }}</b><br><span class="muted small">{{ $d }}</span></a>
    @endif
@endforeach
</div>
@endsection
