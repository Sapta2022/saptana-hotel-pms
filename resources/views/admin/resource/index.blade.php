@extends('layouts.admin')
@section('title', $def['label'])
@section('content')
<div class="topbar"><h1>{{ $def['label'] }}</h1>
    <a class="btn" href="{{ route('admin.resource.create', $def['key']) }}">+ Add {{ $def['single'] }}</a></div>
<form class="toolbar" method="get">
    <div class="field"><input name="q" value="{{ request('q') }}" placeholder="Search..."></div>
    <button class="btn ghost" type="submit">Search</button>
</form>
<div class="tablewrap"><table>
    <thead><tr>@foreach ($def['columns'] as $label)<th>{{ $label }}</th>@endforeach<th></th></tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
        @foreach ($def['columns'] as $col => $label)
            @php $v = $row->{$col}; @endphp
            <td>
                @if (isset($maps[$col])) {{ $maps[$col][$v] ?? '-' }}
                @elseif (is_bool($v) || in_array($col, ['active','vip'], true)) <span class="badge {{ $v ? 'b-confirmed' : '' }}">{{ $v ? 'Yes' : 'No' }}</span>
                @elseif ($v instanceof \Carbon\CarbonInterface) {{ $v->format('d M Y') }}
                @elseif (in_array($col, ['status'], true)) <span class="badge b-{{ $v }}">{{ str_replace('_',' ',$v) }}</span>
                @elseif (is_array($v)) {{ implode(', ', $v) }}
                @else {{ $v }} @endif
            </td>
        @endforeach
        <td class="right" style="white-space:nowrap">
            <a class="btn sm ghost" href="{{ route('admin.resource.edit', [$def['key'], $row->id]) }}">Edit</a>
            <form method="post" action="{{ route('admin.resource.destroy', [$def['key'], $row->id]) }}" style="display:inline" data-confirm="Delete this {{ $def['single'] }}?">@csrf @method('DELETE')<button class="btn sm danger" type="submit">Delete</button></form>
        </td></tr>
    @empty
        <tr><td colspan="{{ count($def['columns']) + 1 }}" class="muted center">Nothing here yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $rows->links() }}
@endsection
