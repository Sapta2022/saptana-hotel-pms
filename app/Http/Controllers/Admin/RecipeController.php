<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Recipe;
use App\Models\StockItem;
use App\Services\RecipeService;
use Illuminate\Http\Request;
use RuntimeException;

class RecipeController extends Controller
{
    public function index()
    {
        $rows = RecipeService::report();
        $with = collect($rows)->whereNotNull('cost');

        return view('admin.recipes.index', ['rows' => $rows, 'avg' => $with->count() ? round($with->whereNotNull('pct')->avg('pct'), 1) : null]);
    }

    public function edit(MenuItem $item)
    {
        $recipe = Recipe::query()->with('lines')->where('menu_item_id', $item->id)->first();

        return view('admin.recipes.edit', ['item' => $item, 'recipe' => $recipe, 'cost' => $recipe ? RecipeService::costPerPortion($recipe) : null,
            'stock' => StockItem::query()->where('active', true)->orderBy('name')->get()]);
    }

    public function save(Request $r, MenuItem $item)
    {
        $d = $r->validate(['portions' => 'required|numeric|min:0.01', 'notes' => 'nullable|string|max:400', 'lines' => 'required|array', 'lines.*.stock_item_id' => 'nullable|integer',
            'lines.*.quantity' => 'nullable|numeric|min:0', 'lines.*.waste_percent' => 'nullable|numeric|min:0|max:90']);
        try {
            RecipeService::save($item, (float) $d['portions'], $d['lines'], $d['notes'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.recipes.edit', $item)->with('ok', 'Recipe saved.');
    }

    public function produce(Request $r, MenuItem $item)
    {
        $d = $r->validate(['portions' => 'required|numeric|min:0.01']);
        $recipe = Recipe::query()->where('menu_item_id', $item->id)->firstOrFail();
        try {
            RecipeService::produce($recipe, (float) $d['portions']);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Ingredients for '.$d['portions'].' portion(s) taken from stock.');
    }
}
