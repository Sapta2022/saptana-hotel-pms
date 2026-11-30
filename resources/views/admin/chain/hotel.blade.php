@extends('layouts.admin')
@section('title', $hotel->name)
@section('content')
<div class="topbar"><h1>{{ $hotel->name }}</h1><a class="btn ghost" href="{{ route('admin.chain.index') }}">All hotels</a></div>
<p class="muted">{{ $hotel->city }}{{ $hotel->state ? ', '.$hotel->state : '' }} &middot; {{ $rooms }} room(s) &middot; {{ $users }} login(s) &middot; {{ $hotel->domain ?: 'default domain' }} &middot; go-live {{ $progress['percent'] }}% ({{ $progress['done'] }} of {{ $progress['total'] }})</p>
<div class="grid g2">
<div class="card">
<h3>Subscription</h3>
<form method="post" action="{{ route('admin.chain.subscription', $hotel) }}">@csrf
<div class="grid g2">
    <div class="field"><label>Plan</label><select name="subscription_plan_id">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($sub?->subscription_plan_id == $p->id)>{{ $p->name }} - &#8377;{{ number_format($p->monthly_price) }}</option>@endforeach</select></div>
    <div class="field"><label>Status</label><select name="status">@foreach (['trial','active','paused','ended'] as $s)<option @selected(($sub->status ?? 'trial') === $s)>{{ $s }}</option>@endforeach</select></div>
    <div class="field"><label>Starts on</label><input type="date" name="starts_on" value="{{ $sub?->starts_on?->toDateString() ?? today()->toDateString() }}"></div>
    <div class="field"><label>Renews on</label><input type="date" name="renews_on" value="{{ $sub?->renews_on?->toDateString() }}"></div>
    <div class="field"><label>Contract (months)</label><input type="number" name="contract_months" min="1" value="{{ $sub->contract_months ?? 9 }}"></div>
    <div class="field"><label>Advance billed (months)</label><input type="number" name="advance_months" min="1" value="{{ $sub->advance_months ?? 3 }}"></div>
    <div class="field"><label>Special price per month (blank = plan price)</label><input type="number" step="0.01" name="custom_price" value="{{ $sub?->custom_price }}"></div>
</div>
<div class="field"><label>Extra modules on top of the plan</label>
@foreach (\App\Services\Subscriptions::OPTIONAL as $m)<label style="font-weight:400;display:inline-block;margin-right:12px"><input type="checkbox" name="extra_modules[]" value="{{ $m }}" @checked(in_array($m, $sub?->extra_modules ?? []))> {{ $m }}</label>@endforeach</div>
<div class="field"><label>Notes</label><textarea name="notes">{{ $sub?->notes }}</textarea></div>
<button class="btn" type="submit">Save subscription</button>
</form>
<form method="post" action="{{ route('admin.chain.toggle', $hotel) }}" style="margin-top:10px" onsubmit="return confirm('{{ $hotel->active ? 'Switch this hotel off? Its website and logins stop.' : 'Switch this hotel on?' }}')">@csrf<button class="btn ghost" type="submit">{{ $hotel->active ? 'Switch hotel off' : 'Switch hotel on' }}</button></form>
</div>
<div class="card">
<h3>Invoices</h3>
@if ($sub)
<form method="post" action="{{ route('admin.chain.invoice', $hotel) }}" style="display:flex;gap:8px;align-items:end;margin-bottom:10px">@csrf
    <div class="field"><label>Months to bill</label><input type="number" name="months" min="1" max="24" value="{{ $sub->advance_months }}" style="width:90px"></div>
    <button class="btn" type="submit">Raise invoice</button></form>
@else<p class="muted">Save a subscription first.</p>@endif
<div class="tablewrap"><table><thead><tr><th>No.</th><th>Period</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
@forelse ($invoices as $i)
<tr><td><a href="{{ route('admin.chain.invoices.show', $i) }}">{{ $i->number }}</a></td><td class="small">{{ $i->period_from->format('d M y') }} to {{ $i->period_to->format('d M y') }}</td><td>&#8377;{{ number_format(\App\Services\Subscriptions::total($i), 2) }}</td>
<td>{{ $i->status }}{{ $i->paid_on ? ' '.$i->paid_on->format('d M') : '' }}</td>
<td>@if($i->status === 'due')<form method="post" action="{{ route('admin.chain.invoices.pay', $i) }}" style="display:flex;gap:4px">@csrf<input name="payment_ref" placeholder="UTR / ref" style="width:110px"><button class="btn ghost" type="submit">Mark paid</button></form>@endif</td></tr>
@empty<tr><td colspan="5" class="muted">No invoices yet.</td></tr>@endforelse
</tbody></table></div>
<p class="muted small">GST of {{ config('hotel.saas_gst') }}% is added (confirm with your CA). Payment is taken outside the system; mark it paid here.</p>
</div></div>
<h3>Go-live checklist</h3>
<div class="card">@foreach ($tasks as $t)<div>{{ $t->done ? '☑' : '☐' }} {{ $t->title }}</div>@endforeach</div>
@endsection
