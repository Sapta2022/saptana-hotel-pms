@extends('layouts.admin')
@section('title', ($model->exists ? 'Edit ' : 'Add ').$def['single'])
@section('content')
<div class="topbar"><h1>{{ $model->exists ? 'Edit' : 'Add' }} {{ $def['single'] }}</h1>
    <a class="btn ghost" href="{{ route('admin.resource.index', $def['key']) }}">Back</a></div>
<form class="card" style="max-width:760px" method="post"
      action="{{ $model->exists ? route('admin.resource.update', [$def['key'], $model->id]) : route('admin.resource.store', $def['key']) }}">
    @csrf @if ($model->exists) @method('PUT') @endif
    <div class="grid g2">
    @foreach ($def['fields'] as $f)
        @php
            [$name, $type, $label] = $f;
            $cur = old($name, $model->exists ? $model->{$name} : ($f['default'] ?? null));
            if (is_array($cur)) $cur = implode(', ', $cur);
            if ($cur instanceof \Carbon\CarbonInterface) $cur = $cur->toDateString();
            $wide = in_array($type, ['textarea','tags']);
        @endphp
        <div class="field" @if($wide) style="grid-column:1/-1" @endif>
            @if ($type === 'checkbox')
                <label style="font-weight:600"><input type="checkbox" name="{{ $name }}" value="1" @checked($cur)> {{ $label }}</label>
            @else
                <label>{{ $label }}@if($f['required'] ?? false) *@endif</label>
                @if ($type === 'textarea')<textarea name="{{ $name }}">{{ $cur }}</textarea>
                @elseif ($type === 'select')
                    <select name="{{ $name }}">
                        @if (! ($f['required'] ?? false))<option value="">-</option>@endif
                        @foreach ($opts[$name] ?? [] as $val => $text)<option value="{{ $val }}" @selected((string) $cur === (string) $val)>{{ $text }}</option>@endforeach
                    </select>
                @elseif ($type === 'password')<input type="password" name="{{ $name }}" autocomplete="new-password">
                @else<input type="{{ in_array($type,['number','date','email']) ? $type : 'text' }}" @if($type==='number') step="any" @endif name="{{ $name }}" value="{{ $cur }}">@endif
            @endif
            @if ($f['help'] ?? false)<div class="muted small">{{ $f['help'] }}</div>@endif
        </div>
    @endforeach
    </div>
    <button class="btn" type="submit">Save</button>
</form>
@endsection
