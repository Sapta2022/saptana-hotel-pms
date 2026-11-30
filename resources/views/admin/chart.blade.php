@extends('layouts.admin')
@section('title', 'Room chart')
@section('content')
<div class="topbar"><h1>Room chart</h1>
<div>
    <a class="btn ghost" href="{{ route('admin.chart', ['from' => $start->copy()->subDays(7)->toDateString()]) }}">&laquo; Week</a>
    <a class="btn ghost" href="{{ route('admin.chart') }}">Today</a>
    <a class="btn ghost" href="{{ route('admin.chart', ['from' => $start->copy()->addDays(7)->toDateString()]) }}">Week &raquo;</a>
</div></div>
@if ($unassigned->count())
<div class="card" style="margin-bottom:14px"><b>Bookings without a room</b> <span class="muted small">(open the booking to assign one)</span><br>
@foreach ($unassigned as $u)<a class="tag" href="{{ route('admin.reservations.show', $u) }}">{{ $u->reference }} {{ $u->guest?->name }} {{ $u->check_in->format('d M') }}</a>@endforeach</div>
@endif
<p class="muted small no-print">Drag a booking bar onto another room or date to move it. Green = in house, blue = confirmed, amber = pending, grey = checked out.</p>
<div class="chart"><table id="chartTable">
<thead><tr><th class="rn">Room</th>@foreach ($dates as $d)<th class="{{ $d->isToday() ? 'on' : '' }}" style="{{ $d->isWeekend() ? 'background:#e7eaf2' : '' }}">{{ $d->format('d') }}<br>{{ $d->format('D') }}</th>@endforeach</tr></thead>
<tbody>
@php $lastType = null; @endphp
@foreach ($rows as $row)
    @if ($lastType !== $row['type']->id)<tr><td colspan="{{ $days + 1 }}" style="background:#f0f2f7;text-align:left;padding:4px 8px;font-weight:700">{{ $row['type']->name }}</td></tr>@php $lastType = $row['type']->id; @endphp@endif
    <tr><th class="rn">{{ $row['room']->number }} <span class="badge b-{{ $row['room']->status }}" style="font-size:.65rem">{{ str_replace('_',' ',$row['room']->status) }}</span></th>
    @foreach ($row['cells'] as $c)
        @if ($c['res'])
            <td colspan="{{ $c['span'] }}" class="cell" data-room="{{ $row['room']->id }}" data-date="{{ $c['date'] }}">
                <a class="res s-{{ $c['res']->status }}" draggable="{{ in_array($c['res']->status, ['pending','confirmed']) ? 'true' : 'false' }}" data-res="{{ $c['res']->id }}" data-nights="{{ $c['res']->nights() }}" href="{{ route('admin.reservations.show', $c['res']) }}" title="{{ $c['res']->reference }}">{{ $c['res']->guest?->name ?? $c['res']->reference }}</a></td>
        @else
            <td class="cell" data-room="{{ $row['room']->id }}" data-date="{{ $c['date'] }}" style="{{ ($c['blocked'] ?? false) ? 'background:repeating-linear-gradient(45deg,#eee,#eee 4px,#ddd 4px,#ddd 8px)' : '' }}"></td>
        @endif
    @endforeach</tr>
@endforeach
</tbody></table></div>
@push('scripts')
<script>
(function(){
  var drag=null;
  document.querySelectorAll('.res[draggable=true]').forEach(function(a){
    a.addEventListener('dragstart',function(e){drag={id:a.dataset.res,nights:parseInt(a.dataset.nights,10)};e.dataTransfer.effectAllowed='move';});
  });
  document.querySelectorAll('td.cell').forEach(function(td){
    td.addEventListener('dragover',function(e){if(drag){e.preventDefault();td.classList.add('drop');}});
    td.addEventListener('dragleave',function(){td.classList.remove('drop');});
    td.addEventListener('drop',function(e){
      e.preventDefault();td.classList.remove('drop');if(!drag)return;
      var d=drag;drag=null;
      postJson('{{ route('admin.chart.move') }}',{reservation_id:d.id,room_id:td.dataset.room,check_in:td.dataset.date}).then(function(j){
        if(j._ok){toast('Moved');location.reload();}else{toast(j.message||'Could not move');}
      });
    });
  });
})();
</script>
@endpush
@endsection
