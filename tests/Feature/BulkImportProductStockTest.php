<?php

namespace Tests\Feature;

use App\Models\BulkImport;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;

/**
 * The product Bulk Import with an Odoo-style export (default_code, list_price, standard_price, uom_id, categ_id) and opening stock.
 * Uses the same endpoints as the screen and is rolled back after each test.
 */
class BulkImportProductStockTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private Warehouse $store;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Gate::before(fn () => true);

        $this->company = User::factory()->create(['type' => 'company', 'created_by' => null]);
        foreach (['kg', 'ltr', 'pcs'] as $unit) {
            ProductServiceUnit::create(['unit_name' => $unit, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        }
        ProductServiceCategory::create(['name' => 'Goods / Ingredient', 'color' => '#3b82f6', 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $this->store = Warehouse::create(['name' => 'Central Store', 'address' => 'x', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
    }

    /** Uploads, accepts the automatic mapping, confirms; returns [validation payload, confirmed payload|null]. */
    private function import(array $rows, string $strategy = 'update'): array
    {
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'bi') . '.xlsx';
        (new Xlsx($sheet))->save($path);

        $this->actingAs($this->company); // the import job signs the user out when it finishes
        $upload = $this->postJson(route('bulk-imports.store', 'product-service-items'), ['file' => new UploadedFile($path, 'products.xlsx', null, null, true)])->assertCreated();
        $id = $upload->json('id');
        $this->postJson(route('bulk-imports.mapping', $id), ['mapping' => $upload->json('mapping.mapping')])->assertStatus(202);
        $validated = $this->getJson(route('bulk-imports.show', $id))->json();
        $confirmed = $validated['status'] === 'ready'
            ? $this->postJson(route('bulk-imports.confirm', $id), ['strategy' => $strategy])->json()
            : null;
        @unlink($path);

        return [$validated, $confirmed, $upload->json('mapping.mapping')];
    }

    private function header(bool $withStock = true): array
    {
        return array_merge(['name', 'default_code', 'list_price', 'standard_price', 'pos_categ_ids', 'categ_id', 'uom_id'], $withStock ? ['Warehouse', 'Opening stock'] : []);
    }

    private function stock(string $sku): ?float
    {
        $item = ProductServiceItem::where('created_by', $this->company->id)->where('sku', $sku)->firstOrFail();
        $value = WarehouseStock::where('product_id', $item->id)->where('warehouse_id', $this->store->id)->value('quantity');

        return $value === null ? null : (float) $value;
    }

    public function test_odoo_style_headers_are_mapped_automatically(): void
    {
        [, , $mapping] = $this->import([$this->header(false), ['Beans', 'CHR-1', 0, 63, null, 'Goods / Ingredient', 'kg']], 'skip');

        $this->assertNotNull($mapping['sku']);
        $this->assertNotNull($mapping['sale_price']);
        $this->assertNotNull($mapping['purchase_price']);
        $this->assertNotNull($mapping['unit']);
        $this->assertNotNull($mapping['category']);
    }

    public function test_units_written_differently_are_matched_to_the_companys_units(): void
    {
        $this->import([
            $this->header(false),
            ['Milk', 'CHR-2', 0, 7.1, null, 'Goods / Ingredient', 'L'],
            ['Cup', 'CHR-3', 0, 0.6, null, 'Goods / Ingredient', 'Units'],
            ['Beans', 'CHR-4', 0, 63, null, 'Goods / Ingredient', 'kg'],
        ], 'skip');

        $unit = fn (string $sku) => ProductServiceItem::where('created_by', $this->company->id)->where('sku', $sku)->firstOrFail()->unitRelation->unit_name;
        $this->assertSame('ltr', $unit('CHR-2'));
        $this->assertSame('pcs', $unit('CHR-3'));
        $this->assertSame('kg', $unit('CHR-4'));
    }

    public function test_a_unit_of_a_different_size_is_not_guessed(): void
    {
        [$validated] = $this->import([$this->header(false), ['Flour', 'CHR-5', 0, 3, null, 'Goods / Ingredient', 'g']], 'skip');

        $this->assertSame(1, $validated['invalid_rows'], 'g is not kg, so it must be rejected rather than matched.');
    }

    public function test_opening_stock_keeps_its_decimals_and_is_recorded_as_a_movement(): void
    {
        $this->import([$this->header(), ['Beans', 'CHR-6', 0, 63, null, 'Goods / Ingredient', 'kg', 'Central Store', 19.736]]);

        $this->assertEqualsWithDelta(19.736, $this->stock('CHR-6'), 1e-9);
        $movement = StockMovement::where('created_by', $this->company->id)->where('reason', 'Opening stock (import)')->firstOrFail();
        $this->assertEqualsWithDelta(19.736, (float) $movement->quantity, 1e-9);
        $this->assertEqualsWithDelta(19.736 * 63, (float) $movement->total_cost, 0.001);
    }

    public function test_reimporting_records_only_the_change_and_unchanged_rows_leave_no_movement(): void
    {
        $first = [$this->header(), ['Beans', 'CHR-7', 0, 63, null, 'Goods / Ingredient', 'kg', 'Central Store', 5], ['Milk', 'CHR-8', 0, 7, null, 'Goods / Ingredient', 'L', 'Central Store', 2]];
        $this->import($first);
        $second = [$this->header(), ['Beans', 'CHR-7', 0, 63, null, 'Goods / Ingredient', 'kg', 'Central Store', 5], ['Milk', 'CHR-8', 0, 7, null, 'Goods / Ingredient', 'L', 'Central Store', 1.5]];
        $this->import($second);

        $this->assertEqualsWithDelta(1.5, $this->stock('CHR-8'), 1e-9);
        $milk = ProductServiceItem::where('created_by', $this->company->id)->where('sku', 'CHR-8')->value('id');
        $this->assertEqualsWithDelta(-0.5, (float) StockMovement::where('product_id', $milk)->orderByDesc('id')->value('quantity'), 1e-9);
        $beans = ProductServiceItem::where('created_by', $this->company->id)->where('sku', 'CHR-7')->value('id');
        $this->assertSame(1, StockMovement::where('product_id', $beans)->count(), 'The unchanged quantity must not log a second movement.');
    }

    public function test_the_skip_strategy_leaves_existing_stock_alone(): void
    {
        $this->import([$this->header(), ['Beans', 'CHR-9', 0, 63, null, 'Goods / Ingredient', 'kg', 'Central Store', 5]]);
        $this->import([$this->header(), ['Beans', 'CHR-9', 0, 63, null, 'Goods / Ingredient', 'kg', 'Central Store', 99]], 'skip');

        $this->assertEqualsWithDelta(5.0, $this->stock('CHR-9'), 1e-9);
    }

    public function test_negative_or_text_quantities_are_rejected_but_good_rows_still_import(): void
    {
        [$validated, $confirmed] = $this->import([
            $this->header(),
            ['Beans', 'CHR-10', 0, 63, null, 'Goods / Ingredient', 'kg', 'Central Store', -3],
            ['Milk', 'CHR-11', 0, 7, null, 'Goods / Ingredient', 'L', 'Central Store', 'abc'],
            ['Cup', 'CHR-12', 0, 0.5, null, 'Goods / Ingredient', 'Units', 'Central Store', 40],
        ]);

        $this->assertSame(2, $validated['invalid_rows']);
        $this->assertSame(1, $confirmed['imported_rows']);
        $this->assertEqualsWithDelta(40.0, $this->stock('CHR-12'), 1e-9);
        $errors = collect($validated['preview'])->flatMap(fn ($row) => $row['errors'])->unique()->all();
        $this->assertContains('Quantity must be zero or a positive number.', $errors);
        $this->assertNull(BulkImport::where('tenant_id', $this->company->id)->first()?->failure_message);
    }

    public function test_an_item_without_a_code_is_rejected_because_the_code_is_the_duplicate_key(): void
    {
        [$validated] = $this->import([$this->header(false), ['Add On : Oat Milk', null, 3, 0, 'Add Ons', 'Goods / Ingredient', 'Units']], 'skip');

        $this->assertSame(1, $validated['invalid_rows']);
        $this->assertContains('Sku is required.', $validated['preview'][0]['errors']);
    }
}
