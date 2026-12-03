@extends('layouts.admin')
@section('title', $title)
@section('content')
<div class="card" style="border-left:6px solid {{ $colour }};margin-bottom:16px">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center">
        <div><h1 style="margin:0">{{ $title }}</h1><span class="muted">{{ $about }} &middot; {{ $currentHotel?->name }} &middot; {{ now()->format('D d M Y') }}</span>
            @if ($viewer->role !== $profile)<br><span class="badge">You are viewing this department as {{ $viewer->roleLabel() }}</span>@endif</div>
        <div>
        @foreach ($actions as $a)
            @if (\App\Support\Access::allows($viewer, $a[2]) && \Illuminate\Support\Facades\Route::has($a[1]))
                <a class="btn {{ $loop->first ? '' : 'ghost' }}" href="{{ route($a[1], $a[3] ?? []) }}">{{ $a[0] }}</a>
            @endif
        @endforeach
        </div>
    </div>
</div>

@if ($stats)<div class="stats">@foreach ($stats as $k => $v)<div class="stat"><b>{{ $v }}</b><span>{{ $k }}</span></div>@endforeach</div>@endif

<div class="grid g2">
@foreach ($lists as [$heading, $rows, $empty])
    <div class="card"><h3>{{ $heading }}</h3>
    @forelse ($rows as $r)
        <div class="kcard"><a href="{{ $r['url'] }}"><b>{{ $r['title'] }}</b></a> @if(!empty($r['badge']))<span class="badge b-{{ str_replace(' ', '_', $r['badge']) }}">{{ $r['badge'] }}</span>@endif<br><span class="small muted">{{ $r['sub'] }}</span></div>
    @empty<p class="muted">{{ $empty }}</p>@endforelse
    </div>
@endforeach
    <div class="card"><h3>Alerts for this department</h3>
    @forelse ($alerts as $a)
        <div class="kcard"><b>{{ $a->title }}</b><br><span class="small muted">{{ $a->body }} &middot; {{ $a->created_at->diffForHumans() }}</span></div>
    @empty<p class="muted">No alerts.</p>@endforelse
    </div>
</div>
@endsection
