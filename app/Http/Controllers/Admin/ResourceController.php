<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Access;
use App\Support\Activity;
use App\Support\Resources;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** One controller for every simple list/create/edit/delete screen described in Resources. */
class ResourceController extends Controller
{
    private function def(string $key): array
    {
        $def = Resources::get($key);
        abort_unless($def, 404);
        abort_if($key === 'subscription-plans' && ! \App\Support\AppSettings::sellPlans(), 404);
        abort_unless(Access::allows(auth()->user(), $def['module']), 403);
        $def['key'] = $key;

        return $def;
    }

    private function query(array $def)
    {
        $q = $def['model']::query();
        if (isset($def['scope'])) {
            $q = ($def['scope'])($q);
        }

        return $q;
    }

    public function index(Request $r, string $resource)
    {
        $def = $this->def($resource);
        $q = $this->query($def)->with($def['with'] ?? []);
        if ($s = trim((string) $r->input('q'))) {
            $q->where(function ($w) use ($def, $s) {
                foreach ($def['search'] ?? [] as $col) {
                    $w->orWhere($col, 'like', '%'.$s.'%');
                }
            });
        }
        $order = $def['order'] ?? 'id';
        str_starts_with($order, '-') ? $q->orderByDesc(ltrim($order, '-')) : $q->orderBy($order);

        $rows = $q->paginate(25)->withQueryString();
        $maps = $this->optionMaps($def);

        return view('admin.resource.index', compact('def', 'rows', 'maps'));
    }

    public function create(string $resource)
    {
        $def = $this->def($resource);
        $model = new $def['model'];

        return view('admin.resource.form', ['def' => $def, 'model' => $model, 'opts' => $this->optionMaps($def)]);
    }

    public function store(Request $r, string $resource)
    {
        $def = $this->def($resource);
        if ($resource === 'rooms' && ($limit = \App\Services\Subscriptions::roomLimitMessage())) {
            return back()->withInput()->with('err', $limit);
        }
        $data = $this->collect($r, $def, null);
        if (isset($def['defaults'])) {
            $data += ($def['defaults'])();
        }
        try {
            $m = $def['model']::create($data);
        } catch (QueryException $e) {
            return back()->withInput()->with('err', $this->friendly($e));
        }
        Activity::log($resource.'.created', $m, 'Added '.$def['single']);

        return redirect()->route('admin.resource.index', $resource)->with('ok', ucfirst($def['single']).' added.');
    }

    public function edit(string $resource, int $id)
    {
        $def = $this->def($resource);
        $model = $this->query($def)->findOrFail($id);

        return view('admin.resource.form', ['def' => $def, 'model' => $model, 'opts' => $this->optionMaps($def)]);
    }

    public function update(Request $r, string $resource, int $id)
    {
        $def = $this->def($resource);
        $model = $this->query($def)->findOrFail($id);
        try {
            $model->update($this->collect($r, $def, $model));
        } catch (QueryException $e) {
            return back()->withInput()->with('err', $this->friendly($e));
        }
        Activity::log($resource.'.updated', $model, 'Changed '.$def['single']);

        return redirect()->route('admin.resource.index', $resource)->with('ok', ucfirst($def['single']).' saved.');
    }

    public function destroy(string $resource, int $id)
    {
        $def = $this->def($resource);
        $model = $this->query($def)->findOrFail($id);
        if ($resource === 'users' && $model->id === auth()->id()) {
            return back()->with('err', 'You cannot delete your own login.');
        }
        try {
            $model->delete();
        } catch (QueryException $e) {
            return back()->with('err', 'This record is in use and cannot be deleted. Mark it inactive instead.');
        }
        Activity::log($resource.'.deleted', null, 'Deleted '.$def['single'].' #'.$id);

        return redirect()->route('admin.resource.index', $resource)->with('ok', ucfirst($def['single']).' deleted.');
    }

    private function collect(Request $r, array $def, $existing): array
    {
        $data = [];
        $rules = [];
        foreach ($def['fields'] as $f) {
            [$name, $type] = $f;
            $rule = [];
            $required = ($f['required'] ?? false) && ! ($type === 'password' && $existing);
            $rule[] = $required ? 'required' : 'nullable';
            $rule[] = match ($type) {
                'number' => 'numeric', 'date' => 'date', 'email' => 'email', 'password' => 'min:8',
                'checkbox' => 'boolean', default => 'string',
            };
            $rules[$name] = $rule;
        }
        $v = $r->validate($rules);

        foreach ($def['fields'] as $f) {
            [$name, $type] = $f;
            $val = $v[$name] ?? null;
            switch ($type) {
                case 'checkbox':
                    $data[$name] = $r->boolean($name);
                    break;
                case 'tags':
                    $data[$name] = $val ? array_values(array_filter(array_map('trim', explode(',', $val)))) : [];
                    break;
                case 'password':
                    if ($val) {
                        $data[$name] = Hash::make($val);
                    }
                    break;
                default:
                    if ($val === '' || $val === null) {
                        $val = ($f['nullable'] ?? false) || in_array($type, ['date', 'select', 'number'], true) && ! ($f['required'] ?? false) ? null : $val;
                    }
                    if ($val === null && ! ($f['nullable'] ?? false) && array_key_exists('default', $f)) {
                        $val = $f['default'];
                    }
                    if (! empty($f['upper']) && $val) {
                        $val = strtoupper(trim($val));
                    }
                    $data[$name] = $val;
            }
        }

        return $data;
    }

    private function optionMaps(array $def): array
    {
        $maps = [];
        foreach ($def['fields'] as $f) {
            if ($f[1] === 'select' && isset($f['options'])) {
                $maps[$f[0]] = ($f['options'])();
            }
        }

        return $maps;
    }

    private function friendly(QueryException $e): string
    {
        return str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'Duplicate')
            ? 'That value already exists (code, number or slug must be unique).'
            : 'Could not save: '.class_basename($e);
    }
}
