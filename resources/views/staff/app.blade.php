<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><meta name="theme-color" content="#14202b">
<link rel="manifest" href="{{ route('manifest') }}">
<title>Staff app - {{ $currentHotel?->name }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css').'?v='.@filemtime(public_path('css/app.css')) }}">
<style>body{background:#14202b}.sa{max-width:560px;margin:0 auto;padding:14px}.sa .card{margin-bottom:12px}.sa h1{color:#fff}.sa .sub{color:#9fb0c8;margin-bottom:12px}.big{display:block;text-align:center;padding:14px;font-size:1.05rem}</style>
</head><body>
<div class="sa">
    <h1>{{ $currentHotel?->name }}</h1>
    <div class="sub">{{ auth()->user()->name }} &middot; {{ auth()->user()->roleLabel() }}</div>
    @if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
    @if (session('err'))<div class="flash err">{{ session('err') }}</div>@endif
    @foreach ($extra as $view => $data)@include($view, $data())@endforeach
    <div class="card">
        <h3>Alerts</h3>
        @forelse ($alerts as $a)
            <div class="kcard" style="{{ $a->read_at ? 'opacity:.55' : '' }}">
                <b>{{ $a->title }}</b><br><span class="small muted">{{ $a->body }} &middot; {{ $a->created_at->diffForHumans() }}</span>
                @unless ($a->read_at)<form method="post" action="{{ route('staff.read', $a) }}" style="margin-top:6px">@csrf<button class="btn sm ghost" type="submit">Mark read</button></form>@endunless
            </div>
        @empty<p class="muted">No alerts.</p>@endforelse
        <button class="btn sm ghost" id="pushBtn" type="button">Turn on phone alerts</button>
        <span class="muted small" id="pushMsg"></span>
    </div>
    <div class="card">
        @if (\App\Support\Access::allows(auth()->user(), 'dashboard'))<a class="btn ghost big" href="{{ route('admin.dashboard') }}">Open full back office</a>@endif
        <form method="post" action="{{ route('logout') }}" style="margin-top:8px">@csrf<button class="btn ghost big" style="width:100%" type="submit">Sign out</button></form>
    </div>
</div>
<script src="{{ asset('js/app.js') }}"></script>
<script>
document.getElementById('pushBtn').addEventListener('click',function(){
  var m=document.getElementById('pushMsg');
  if(!('Notification' in window)||!('serviceWorker' in navigator)){m.textContent='This browser cannot receive alerts. On iPhone, add this app to the Home Screen first.';return;}
  Notification.requestPermission().then(function(p){
    if(p!=='granted'){m.textContent='Alerts were not allowed.';return;}
    m.textContent='Alerts allowed on this phone. In-app alerts appear below; phone push needs the hotel\'s push keys.';
    navigator.serviceWorker.ready.then(function(reg){
      var key=document.querySelector('meta[name=vapid]');if(!key)return;
    });
  });
});
// Check for new alerts every 30 seconds while the app is open.
var seen={};setInterval(function(){fetch('{{ route('staff.alerts') }}',{headers:{Accept:'application/json'}}).then(function(r){return r.json();}).then(function(list){
  list.forEach(function(a){if(seen[a.id])return;seen[a.id]=1;
    if(window.Notification&&Notification.permission==='granted'){new Notification(a.title,{body:a.body||''});}else{toast(a.title);}});
});},30000);
</script>
<div class="toast" id="toast"></div>
</body></html>
