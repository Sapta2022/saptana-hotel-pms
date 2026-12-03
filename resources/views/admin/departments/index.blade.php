@extends('layouts.admin')
@section('title', 'Departments')
@section('content')
<div class="topbar"><h1>Departments &amp; staff logins</h1>
    @if (auth()->user()->hasRole('manager', 'hr'))<a class="btn ghost" href="{{ route('admin.hr.index') }}">Staff records &amp; payroll</a>@endif</div>
<p class="muted">Each department has its own workspace. Anyone you add to a department signs in with their own email and password and sees only that department's screens. The owner and managers see everything. Add as many users to a department as you need.</p>

<div class="grid g2">
@foreach ($depts as $d)
    <div class="card" @if(! $d->active) style="opacity:.6" @endif>
        <div style="display:flex;justify-content:space-between;gap:8px;align-items:start">
            <div><h3 style="margin:0">{{ $d->name }}</h3><span class="muted small">{{ $d->description }}</span></div>
            <div class="right"><span class="badge">{{ config('hotel.roles.'.$d->profile, $d->profile) }}</span><br>
            <a class="small" href="{{ route('admin.portal', $d->profile) }}">Open its workspace</a></div>
        </div>
        <div class="tablewrap" style="margin:10px 0"><table>
            <thead><tr><th>Name</th><th>Login email</th><th>Title</th><th></th></tr></thead><tbody>
            @forelse ($d->users as $u)
                <tr @if(! $u->active) style="opacity:.55" @endif><td><b>{{ $u->name }}</b>@if($u->is_head) <span class="badge b-confirmed">head</span>@endif</td><td class="small">{{ $u->email }}</td><td class="small">{{ $u->designation }}</td>
                <td class="right"><a class="btn sm ghost" href="{{ route('admin.departments.user', $u->id) }}">Edit</a></td></tr>
            @empty<tr><td colspan="4" class="muted">No users yet.</td></tr>@endforelse
            </tbody></table></div>
        <details><summary class="btn sm">+ Add user to {{ $d->name }}</summary>
            <form method="post" action="{{ route('admin.departments.users.add', $d) }}" class="grid g2" style="margin-top:10px">@csrf
                <div class="field"><label>Name *</label><input name="name" required></div>
                <div class="field"><label>Login email *</label><input type="email" name="email" required></div>
                <div class="field"><label>Phone</label><input name="phone"></div>
                <div class="field"><label>Title (e.g. Captain, Cook)</label><input name="designation"></div>
                <div class="field"><label>Password (blank = we make one)</label><input name="password" minlength="8"></div>
                @if ($broad)<div class="field"><label style="font-weight:400;margin-top:26px"><input type="checkbox" name="is_head" value="1"> Department head (can add this team's users)</label></div>@endif
                <div><button class="btn" type="submit">Add user</button></div>
            </form>
        </details>
        @if ($broad)
        <details style="margin-top:8px"><summary class="small muted">Rename or switch off this department</summary>
            <form method="post" action="{{ route('admin.departments.update', $d) }}" class="grid g2" style="margin-top:8px">@csrf @method('PUT')
                <div class="field"><label>Name</label><input name="name" value="{{ $d->name }}" required></div>
                <div class="field"><label>Description</label><input name="description" value="{{ $d->description }}"></div>
                <div class="field"><label style="font-weight:400"><input type="checkbox" name="active" value="1" @checked($d->active)> Active</label></div>
                <div><button class="btn sm" type="submit">Save</button></div>
            </form>
            @if ($d->users->isEmpty())<form method="post" action="{{ route('admin.departments.destroy', $d) }}" onsubmit="return confirm('Remove this department?')">@csrf @method('DELETE')<button class="btn sm danger" type="submit">Remove department</button></form>@endif
        </details>
        @endif
    </div>
@endforeach
</div>

@if ($broad)
@if ($unassigned->count())
<div class="card" style="margin-top:16px"><h3>Not in any department</h3>
@foreach ($unassigned as $u)<div>{{ $u->name }} <span class="muted small">{{ $u->email }} &middot; {{ $u->roleLabel() }}</span> <a class="small" href="{{ route('admin.departments.user', $u->id) }}">Place in a department</a></div>@endforeach</div>
@endif
<div class="card" style="margin-top:16px"><h3>Add a department</h3>
<p class="muted small">For example Spa, Banquets, Security or Garden. Pick the access profile its users should get.</p>
<form method="post" action="{{ route('admin.departments.store') }}" class="grid g3">@csrf
    <div class="field"><label>Name *</label><input name="name" required></div>
    <div class="field"><label>Users get this access *</label><select name="profile" required>@foreach ($profiles as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
    <div class="field"><label>Description</label><input name="description"></div>
    <div><button class="btn" type="submit">Add department</button></div>
</form></div>
@endif
@endsection
