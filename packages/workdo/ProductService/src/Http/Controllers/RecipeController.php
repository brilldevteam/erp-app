<?php

namespace Workdo\ProductService\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\RecipeItem;
use Workdo\ProductService\Services\BomImportService;
use Workdo\ProductService\Services\RecipeStockService;
use Workdo\ProductService\Services\UnitConverter;

class RecipeController extends Controller
{
    public function __construct(private RecipeStockService $recipes)
    {
    }

    /** Menu items with the cost and margin of their recipe. */
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-products')) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:name,sale_price,updated_at',
            'direction' => 'nullable|in:asc,desc',
            'view' => 'nullable|in:all,with,without',
            'category_id' => 'nullable|integer',
        ]);

        $sort = $validated['sort'] ?? 'name';
        $direction = $validated['direction'] ?? ($sort === 'updated_at' ? 'desc' : 'asc');
        $view = $validated['view'] ?? 'all';

        $menuItems = fn () => ProductServiceItem::where('created_by', creatorId())
            ->where('is_active', true)
            ->where('type', '!=', 'service')
            ->where('sale_price', '>', 0)
            // Raw materials used in another item's recipe are not menu items, unless they have a recipe of their own.
            ->where(fn ($q) => $q->whereNotIn('id', RecipeItem::select('ingredient_id'))
                ->orWhereHas('recipe', fn ($r) => $r->has('items')));
        $hasRecipe = fn ($q) => $q->whereHas('recipe', fn ($r) => $r->has('items'));

        $summary = [
            'total' => $menuItems()->count(),
            'with_recipe' => $hasRecipe($menuItems())->count(),
        ];
        $summary['without_recipe'] = $summary['total'] - $summary['with_recipe'];

        $items = $menuItems()
            ->when($validated['search'] ?? null, fn ($q, $term) => $q->where(fn ($x) => $x->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%")))
            ->when($validated['category_id'] ?? null, fn ($q, $category) => $q->where('category_id', $category))
            ->when($view === 'with', fn ($q) => $hasRecipe($q))
            ->when($view === 'without', fn ($q) => $q->whereDoesntHave('recipe', fn ($r) => $r->has('items')))
            ->with(['category:id,name', 'recipe.items.ingredient.unitRelation'])
            ->orderBy($sort, $direction)
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $items->getCollection()->transform(function ($item) {
            $recipe = $item->recipe;
            $hasRecipe = $recipe && $recipe->items->isNotEmpty();
            $cost = $hasRecipe ? $this->recipes->costPerPortion($recipe) : null;

            return [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'category' => $item->category?->name,
                'sale_price' => (float) $item->sale_price,
                'has_recipe' => $hasRecipe,
                'recipe_active' => $hasRecipe ? (bool) $recipe->is_active : null,
                'ingredients' => $hasRecipe ? $recipe->items->count() : 0,
                'cost' => $cost,
                'margin' => $cost !== null ? round((float) $item->sale_price - $cost, 2) : null,
                'margin_percent' => $cost !== null && $item->sale_price > 0
                    ? round(((float) $item->sale_price - $cost) / (float) $item->sale_price * 100, 1) : null,
            ];
        });

        return Inertia::render('ProductService/Recipes/Index', [
            'items' => $items,
            'summary' => $summary,
            'filters' => [
                'search' => $validated['search'] ?? '',
                'sort' => $sort,
                'direction' => $direction,
                'view' => $view,
                'category_id' => $validated['category_id'] ?? '',
            ],
            'categories' => \Workdo\ProductService\Models\ProductServiceCategory::where('created_by', creatorId())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(ProductServiceItem $item)
    {
        if (!Auth::user()->can('manage-products') || $item->created_by != creatorId()) {
            return redirect()->route('product-service.recipes.index')->with('error', __('Permission denied'));
        }

        $recipe = Recipe::with('items.ingredient.unitRelation')->where('product_id', $item->id)->first();

        $lines = $recipe ? $recipe->items->map(fn ($line) => [
            'ingredient_id' => $line->ingredient_id,
            'quantity' => (float) $line->quantity,
            'unit' => $line->unit,
            'waste_percent' => (float) $line->waste_percent,
        ])->values() : [];

        // Ingredients are stocked items; services cannot be used up. Lines already saved stay selectable.
        $usedIds = $recipe ? $recipe->items->pluck('ingredient_id')->all() : [];
        $ingredients = ProductServiceItem::where('created_by', creatorId())
            ->where('is_active', true)
            ->where('id', '!=', $item->id)
            ->where(fn ($q) => $q->where('type', '!=', 'service')->orWhereIn('id', $usedIds))
            ->with('unitRelation:id,unit_name')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'unit', 'purchase_price'])
            ->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->name,
                'sku' => $i->sku,
                'unit_name' => $i->unitRelation?->unit_name,
                'cost' => (float) $i->purchase_price,
            ]);

        return Inertia::render('ProductService/Recipes/Edit', [
            'item' => ['id' => $item->id, 'name' => $item->name, 'sale_price' => (float) $item->sale_price],
            'recipe' => ['lines' => $lines, 'notes' => $recipe?->notes, 'is_active' => $recipe?->is_active ?? true],
            'ingredients' => $ingredients,
            'units' => UnitConverter::recipeUnits(),
        ]);
    }

    public function update(Request $request, ProductServiceItem $item)
    {
        if (!Auth::user()->can('edit-products') || $item->created_by != creatorId()) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validate([
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
            'lines' => 'array',
            'lines.*.ingredient_id' => 'required|integer|distinct',
            'lines.*.quantity' => 'required|numeric|gt:0',
            'lines.*.unit' => 'required|string|max:20',
            'lines.*.waste_percent' => 'nullable|numeric|min:0|max:100',
            'costs' => 'nullable|array',
            'costs.*' => 'nullable|numeric|min:0|max:99999999',
        ]);

        $lines = $validated['lines'] ?? [];
        $ids = collect($lines)->pluck('ingredient_id');

        if ($ids->contains($item->id)) {
            return back()->withErrors(['lines' => __('A menu item cannot be an ingredient of itself.')]);
        }
        if ($ids->isNotEmpty() && ProductServiceItem::where('created_by', creatorId())->whereIn('id', $ids)->count() !== $ids->count()) {
            return back()->withErrors(['lines' => __('Choose ingredients from your own items.')]);
        }
        $savedIds = RecipeItem::whereHas('recipe', fn ($q) => $q->where('product_id', $item->id))->pluck('ingredient_id');
        if (ProductServiceItem::whereIn('id', $ids->diff($savedIds))->where('type', 'service')->exists()) {
            return back()->withErrors(['lines' => __('Services cannot be used as ingredients.')]);
        }

        // Every line must be convertible to the unit its ingredient is stocked in.
        $stockUnits = ProductServiceItem::with('unitRelation')->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($lines as $i => $line) {
            try {
                UnitConverter::factor($line['unit'], $stockUnits[$line['ingredient_id']]->unitRelation?->unit_name);
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(["lines.$i.unit" => $e->getMessage()]);
            }
        }

        DB::transaction(function () use ($item, $validated, $lines) {
            $audit = app(AuditTrail::class);
            if (!$lines) {
                Recipe::where('product_id', $item->id)->get()->each(fn (Recipe $recipe) => $audit->record($recipe, 'deleted', fn () => $recipe->delete()));
                return;
            }

            // Ingredient costs typed on the recipe page are the ingredients' purchase price (per stock unit).
            foreach ($lines as $line) {
                $cost = $validated['costs'][$line['ingredient_id']] ?? null;
                if ($cost !== null && $cost !== '') {
                    $ingredient = ProductServiceItem::where('created_by', creatorId())->findOrFail($line['ingredient_id']);
                    $audit->record($ingredient, 'changed', fn () => $ingredient->update(['purchase_price' => round((float) $cost, 2)]));
                }
            }

            $recipe = Recipe::firstOrNew(['product_id' => $item->id, 'created_by' => creatorId()]);
            $save = function () use ($recipe, $validated, $lines) {
                $recipe->fill([
                    'is_active' => $validated['is_active'] ?? true,
                    'notes' => $validated['notes'] ?? null,
                    'creator_id' => $recipe->creator_id ?? Auth::id(),
                ])->save();

                $recipe->items()->delete();
                foreach ($lines as $line) {
                    $recipe->items()->create([
                        'ingredient_id' => $line['ingredient_id'],
                        'quantity' => $line['quantity'],
                        'unit' => $line['unit'],
                        'waste_percent' => $line['waste_percent'] ?? 0,
                    ]);
                }

                return $recipe;
            };
            $recipe->exists ? $audit->record($recipe, 'changed', $save) : $audit->created($save);
        });

        return redirect()->route('product-service.recipes.index')->with('success', __('The recipe has been saved.'));
    }

    /** Import the product master and recipes from the client's Excel workbook. */
    public function import(Request $request, BomImportService $importer)
    {
        if (!Auth::user()->can('create-products')) {
            return back()->with('error', __('Permission denied'));
        }

        $request->validate(['file' => 'required|file|mimes:xlsx,xls|max:10240']);

        $result = $importer->import($request->file('file')->getRealPath(), creatorId(), Auth::id());

        if ($result['errors']) {
            return back()->with('error', __('Nothing was imported: ') . implode(' ', array_slice($result['errors'], 0, 5)));
        }

        return back()->with('success', __('Imported :items items and :recipes recipes.', [
            'items' => $result['items_created'] + $result['items_updated'],
            'recipes' => $result['recipes'],
        ]));
    }
}
