@extends('layouts.admin')
@section('title', 'Company accounts')
@section('content')
<div class="topbar"><h1>Company accounts</h1><a class="btn ghost" href="{{ route('admin.resource.index', 'companies') }}">Manage companies</a></div>
<p class="muted">Corporate guests whose stay is billed to a company. What they owe, against their credit limit.</p>
<div class="tablewrap"><table>
<thead><tr><th>Company</th><th class="num">Credit limit</th><th class="num">Billed</th><th class="num">Paid</th><th class="num">Owes</th><th></th></tr></thead>
<tbody>
@forelse($rows as $c)<tr><td><b>{{ $c->name }}</b><div class="muted small">{{ $c->gstin }}</div></td><td class="num">{{ number_format($c->credit_limit,2) }}</td>
<td class="num">{{ number_format($c->charged,2) }}</td><td class="num">{{ number_format($c->settled,2) }}</td><td class="num"><b>{{ number_format($c->owing,2) }}</b></td>
<td><a href="{{ route('admin.company-accounts.show', $c) }}">Statement</a></td></tr>
@empty<tr><td colspan="6" class="muted center">No companies yet.</td></tr>@endforelse
</tbody></table></div>
@endsection
