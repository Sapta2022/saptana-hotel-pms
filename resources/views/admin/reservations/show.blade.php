@extends('layouts.admin')
@section('title', 'Booking '.$r->reference)
@section('content')
<div class="topbar"><h1>{{ $r->reference }} <span class="badge b-{{ $r->status }}">{{ str_replace('_',' ',$r->status) }}</span></h1><a class="btn ghost" href="{{ route('admin.reservations.index') }}">Back</a></div>
<div class="grid g2">
<div class="card">
    <h3>Stay</h3>
    <p><b>{{ $r->guest?->name }}</b> <span class="muted">{{ $r->guest?->phone }} {{ $r->guest?->email }}</span><br>
    {{ $r->roomType->name }} @if($r->room)- room <b>{{ $r->room->number }}</b>@endif<br>
    {{ $r->check_in->format('D d M Y') }} &rarr; {{ $r->check_out->format('D d M Y') }} ({{ $r->nights() }} nights) &middot; {{ $r->adults }}A {{ $r->children }}C<br>
    Source: {{ str_replace('_',' ',$r->source) }} @if($r->ota_name)({{ $r->ota_name }} {{ $r->ota_reference }})@endif @if($r->company)&middot; {{ $r->company->name }}@endif
    @if($r->ratePlan || $r->package || $r->groupBlock || $r->meal_plan)<br>@if($r->ratePlan)Rate: {{ $r->ratePlan->name }}{{ $r->ratePlan->refundable ? '' : ' (non-refundable)' }} @endif @if($r->package)&middot; Package: {{ $r->package->name }} @endif @if($r->groupBlock)&middot; Group: <a href="{{ route('admin.groups.show', $r->groupBlock) }}">{{ $r->groupBlock->name }}</a> @endif @if($r->meal_plan)&middot; Meals: {{ $r->meal_plan }}@endif @endif</p>
    @if ($r->special_requests)<p><b>Requests:</b> {{ $r->special_requests }}</p>@endif
    @stack('stay-actions')
    @include('admin.reservations._actions')
</div>
<div class="card">
    <h3>Charges</h3>
    <table>
        @foreach ($r->nightly_rates ?? [] as $n)<tr><td>{{ \Carbon\Carbon::parse($n['date'])->format('d M') }}</td><td class="num">&#8377;{{ number_format($n['rate'], 2) }}</td><td class="num muted">GST {{ rtrim(rtrim(number_format($n['gst_rate'] ?? 0, 2), '0'), '.') }}%</td></tr>@endforeach
        @if($r->discount > 0)<tr><td>Discount {{ $r->coupon_code }}</td><td class="num">-&#8377;{{ number_format($r->discount, 2) }}</td><td></td></tr>@endif
        @foreach ($r->addons as $a)<tr><td>{{ $a->name }}</td><td class="num">&#8377;{{ number_format($a->total, 2) }}</td><td></td></tr>@endforeach
        <tr><th>Total incl. GST</th><th class="num">&#8377;{{ number_format($r->total_amount, 2) }}</th><th></th></tr>
    </table>
    @include('admin.reservations._money')
</div>
</div>
<div class="card" style="margin-top:14px">
    <form method="post" action="{{ route('admin.reservations.update', $r) }}">@csrf @method('PUT')
        <div class="grid g3">
            <div class="field"><label>Assign room</label><select name="room_id"><option value="">Not assigned</option>
                @if($r->room)<option value="{{ $r->room_id }}" selected>{{ $r->room->number }} (current)</option>@endif
                @foreach ($free as $rm)@if($rm->id !== $r->room_id)<option value="{{ $rm->id }}">{{ $rm->number }} ({{ $rm->status }})</option>@endif @endforeach</select></div>
            <div class="field"><label>Special requests</label><textarea name="special_requests">{{ $r->special_requests }}</textarea></div>
            <div class="field"><label>Internal notes</label><textarea name="notes">{{ $r->notes }}</textarea></div>
        </div>
        <button class="btn sm" type="submit">Save</button>
    </form>
</div>
@endsection
