<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Recipe;
use App\Models\RecipeLine;
use App\Models\StockItem;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** What a dish costs to make (from the store's latest cost per unit) and what is left of the selling price. */
class RecipeService
{
    /** Cost of one portion. Waste adds to the quantity used. */
    public static function costPerPortion(Recipe $r): float
    {
        $total = 0.0;
        foreach ($r->lines()->with('item')->get() as $l) {
            $total += (float) $l->quantity * (1 + (float) $l->waste_percent / 100) * (float) ($l->item?->last_cost ?? 0);
        }

        return round($total / max(0.01, (float) $r->portions), 2);
    }

    /** One row per menu item with its cost, price, margin and food-cost %. Dishes without a recipe have cost null. */
    public static function report(): array
    {
        $recipes = Recipe::query()->with('lines.item')->get()->keyBy('menu_item_id');
        $rows = [];
        foreach (MenuItem::query()->with('category')->orderBy('name')->get() as $m) {
            $r = $recipes[$m->id] ?? null;
            $cost = $r ? self::costPerPortion($r) : null;
            $price = (float) $m->price;
            $rows[] = ['item' => $m, 'recipe' => $r, 'cost' => $cost, 'price' => $price, 'margin' => $cost === null ? null : round($price - $cost, 2),
                'pct' => $cost !== null && $price > 0 ? round($cost / $price * 100, 1) : null];
        }

        return $rows;
    }

    /** @param array $lines each: stock_item_id, quantity, waste_percent */
    public static function save(MenuItem $m, float $portions, array $lines, ?string $notes = null): Recipe
    {
        $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['stock_item_id']) && (float) ($l['quantity'] ?? 0) > 0));
        if (! $lines) {
            throw new RuntimeException('Add at least one ingredient with a quantity.');
        }
        if ($portions <= 0) {
            throw new RuntimeException('Portions must be more than zero.');
        }

        return DB::transaction(function () use ($m, $portions, $lines, $notes) {
            $r = Recipe::query()->where('menu_item_id', $m->id)->first() ?? Recipe::create(['menu_item_id' => $m->id, 'portions' => $portions]);
            $r->update(['portions' => $portions, 'notes' => $notes]);
            $r->lines()->delete();
            foreach ($lines as $l) {
                $item = StockItem::query()->findOrFail($l['stock_item_id']);
                RecipeLine::create(['recipe_id' => $r->id, 'stock_item_id' => $item->id, 'quantity' => (float) $l['quantity'], 'waste_percent' => min(90, max(0, (float) ($l['waste_percent'] ?? 0)))]);
            }
            Activity::log('recipe.saved', $r, 'Recipe for '.$m->name.' saved');

            return $r;
        });
    }

    /** Take the ingredients for N portions out of stock and charge them to the kitchen. All or nothing. */
    public static function produce(Recipe $r, float $portions): void
    {
        if ($portions <= 0) {
            throw new RuntimeException('Enter how many portions.');
        }
        $factor = $portions / max(0.01, (float) $r->portions);
        $dept = \App\Models\Department::query()->where('profile', 'kitchen')->value('id');
        DB::transaction(function () use ($r, $factor, $portions, $dept) {
            foreach ($r->lines()->with('item')->get() as $l) {
                $use = round((float) $l->quantity * (1 + (float) $l->waste_percent / 100) * $factor, 3);
                StockService::move($l->item, -$use, 'out', ['department_id' => $dept, 'reference' => 'RECIPE-'.$r->id, 'note' => 'Cooked '.rtrim(rtrim((string) $portions, '0'), '.').' x '.$r->menuItem?->name]);
            }
            Activity::log('recipe.produced', $r, rtrim(rtrim((string) $portions, '0'), '.').' portions of '.$r->menuItem?->name.' taken from stock');
        });
    }
}
