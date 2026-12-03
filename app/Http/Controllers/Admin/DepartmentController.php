<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Hotel;
use App\Models\User;
use App\Support\Activity;
use App\Support\Departments;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Departments and the people in them. A department decides what its users can open, so "add a waiter"
 * is: open Restaurant & Bar, press Add user. Owners, managers and HR manage every department; a department head manages their own.
 */
class DepartmentController extends Controller
{
    private function me(): User
    {
        return auth()->user();
    }

    private function broad(): bool
    {
        return $this->me()->hasRole('manager', 'hr');
    }

    private function mayManage(Department $d): bool
    {
        $u = $this->me();
        if (! $u->active) {
            return false;
        }
        if ($d->profile === 'manager') {
            return $u->hasRole('manager'); // only the owner and managers add managers
        }

        return $this->broad() || ($u->is_head && $u->department_id === $d->id);
    }

    public function index()
    {
        $u = $this->me();
        abort_unless($this->broad() || $u->is_head, 403);
        $depts = Department::query()->with('users')->orderBy('sort')->orderBy('name')->get();
        if (! $this->broad()) {
            $depts = $depts->where('id', $u->department_id)->values();
        }

        return view('admin.departments.index', [
            'depts' => $depts, 'broad' => $this->broad(), 'profiles' => collect(Departments::profiles())->when(! $u->hasRole('manager'), fn ($c) => $c->except('manager')),
            'unassigned' => $this->broad() ? User::query()->where('hotel_id', Tenant::id())->whereNull('department_id')->where('role', '!=', 'owner')->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $r)
    {
        abort_unless($this->broad(), 403);
        $profiles = array_keys(Departments::profiles());
        if (! $this->me()->hasRole('manager')) {
            $profiles = array_diff($profiles, ['manager']);
        }
        $d = $r->validate(['name' => ['required', 'string', 'max:60', Rule::unique('departments')->where('hotel_id', Tenant::id())], 'profile' => ['required', Rule::in($profiles)], 'description' => 'nullable|string|max:160']);
        $dep = Department::create($d + ['sort' => (int) Department::query()->max('sort') + 1]);
        Activity::log('department.created', $dep, 'Department "'.$dep->name.'" added');

        return redirect()->route('admin.departments.index')->with('ok', $dep->name.' department added. Add its users below.');
    }

    public function update(Request $r, Department $department)
    {
        abort_unless($this->broad(), 403);
        $d = $r->validate(['name' => ['required', 'string', 'max:60', Rule::unique('departments')->where('hotel_id', Tenant::id())->ignore($department->id)], 'description' => 'nullable|string|max:160']);
        $department->update($d + ['active' => $r->boolean('active', true)]);

        return back()->with('ok', 'Department saved.');
    }

    public function destroy(Department $department)
    {
        abort_unless($this->broad(), 403);
        if ($department->users()->exists()) {
            return back()->with('err', 'Move or remove its users first.');
        }
        $department->delete();

        return back()->with('ok', 'Department removed.');
    }

    public function addUser(Request $r, Department $department)
    {
        abort_unless($this->mayManage($department), 403);
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:120|unique:users,email', 'phone' => 'nullable|string|max:30', 'designation' => 'nullable|string|max:80', 'password' => 'nullable|string|min:8|max:60']);
        $password = $d['password'] ?? Str::password(10, symbols: false);
        $user = User::create([
            'name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?? null, 'designation' => $d['designation'] ?? null, 'password' => $password,
            'role' => $department->profile, 'department_id' => $department->id, 'hotel_id' => Tenant::id(), 'is_head' => $r->boolean('is_head') && $this->broad(), 'joined_on' => today(),
        ]);
        Activity::log('user.created', $user, $user->name.' added to '.$department->name);

        return redirect()->route('admin.departments.index')->with('ok', $user->name.' added to '.$department->name.'. Login: '.$user->email.' / '.$password.' (shown once, ask them to change it).');
    }

    private function find(int $id): User
    {
        return User::query()->where('hotel_id', Tenant::id())->where('role', '!=', 'owner')->findOrFail($id);
    }

    public function editUser(int $id)
    {
        $user = $this->find($id);
        abort_unless($user->department && $this->mayManage($user->department) || ($this->broad() && ! $user->department), 403);

        return view('admin.departments.user', [
            'u' => $user, 'depts' => Department::query()->where('active', true)->orderBy('sort')->get()->filter(fn ($d) => $this->mayManage($d)),
            'hotels' => $this->me()->isOwner() ? Hotel::query()->orderBy('name')->get() : collect(), 'mine' => $user->hotels()->pluck('hotels.id')->all(),
        ]);
    }

    public function updateUser(Request $r, int $id)
    {
        $user = $this->find($id);
        abort_unless($user->department && $this->mayManage($user->department) || ($this->broad() && ! $user->department), 403);
        $d = $r->validate([
            'name' => 'required|string|max:120', 'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($user->id)], 'phone' => 'nullable|string|max:30',
            'designation' => 'nullable|string|max:80', 'department_id' => 'required|integer', 'password' => 'nullable|string|min:8|max:60',
            'hotel_ids' => 'nullable|array', 'hotel_ids.*' => 'integer',
        ]);
        $dep = Department::query()->findOrFail($d['department_id']);
        abort_unless($this->mayManage($dep), 403);
        if ($user->id === $this->me()->id && ! $r->boolean('active')) {
            return back()->with('err', 'You cannot switch off your own login.');
        }
        $user->fill([
            'name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?? null, 'designation' => $d['designation'] ?? null,
            'department_id' => $dep->id, 'role' => $dep->profile, 'active' => $r->boolean('active'),
        ]);
        if ($this->broad()) {
            $user->is_head = $r->boolean('is_head');
        }
        if (! empty($d['password'])) {
            $user->password = $d['password'];
        }
        $user->save();
        if ($this->me()->isOwner()) {
            // Extra hotels this person may open (their own hotel is always allowed).
            $user->hotels()->sync(array_values(array_diff($d['hotel_ids'] ?? [], [$user->hotel_id])));
        }
        Activity::log('user.updated', $user, $user->name.' updated ('.$dep->name.')');

        return redirect()->route('admin.departments.index')->with('ok', $user->name.' saved.');
    }
}
