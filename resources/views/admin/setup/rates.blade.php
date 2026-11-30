@extends('layouts.admin')
@section('title', 'Rates & plans')
@section('content')
<h1>Rates, offers and accounts</h1>
<div class="grid g3">
@foreach ([
  ['rates.calendar', null, 'Rate calendar', 'Price and rooms left, day by day'],
  [null, 'seasonal-rates', 'Seasonal rates', 'Festival and weekend pricing'],
  [null, 'rate-plans', 'Rate plans', 'Member, corporate, non-refundable, breakfast'],
  [null, 'packages', 'Packages', 'Room + meals + extras for a fixed stay'],
  ['groups.index', null, 'Group blocks', 'Hold rooms for weddings and tours'],
  [null, 'coupons', 'Coupons', 'Discount codes'],
  [null, 'offers', 'Website offers', 'Banners shown on the site'],
  [null, 'addons', 'Add-ons', 'Breakfast, airport pickup, extra bed'],
  [null, 'blocked-dates', 'Blocked dates', 'Close rooms for repairs or events'],
  [null, 'companies', 'Corporate & agents', 'Credit accounts and commission'],
] as [$route, $res, $t, $d])
    @php $href = $route ? (\Illuminate\Support\Facades\Route::has('admin.'.$route) ? route('admin.'.$route) : null) : (\App\Support\Resources::get($res) ? route('admin.resource.index', $res) : null); @endphp
    @if ($href)
    <a class="card" href="{{ $href }}" style="text-decoration:none"><b>{{ $t }}</b><br><span class="muted small">{{ $d }}</span></a>
    @endif
@endforeach
</div>
@endsection
