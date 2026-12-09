<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Librairie : ISBN normalisé, auteur / éditeur, écrans de stock
 * (mouvement, réception, inventaire, scanner) et alerte de stock bas.
 */
class BookStockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $book;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Romans', 'slug' => 'romans', 'is_active' => true]);
        $this->book = Product::create([
            'name' => 'Les Soleils des indépendances', 'sku' => 'LIV-001',
            'barcode' => '978-2-07-036822-8', 'author' => 'Ahmadou Kourouma', 'publisher' => 'Seuil',
            'sale_price' => 5000, 'status' => 'active', 'category_id' => $category->id,
            'stock_quantity' => 10, 'stock_alert_threshold' => 3, 'track_stock' => true,
        ]);
    }

    public function test_barcode_is_stored_without_hyphens(): void
    {
        $this->assertSame('9782070368228', $this->book->fresh()->barcode);
    }

    public function test_scanning_an_isbn_typed_with_hyphens_finds_the_book(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.scanner.scan'), ['code' => '978-2-07-036822-8'])
            ->assertOk()
            ->assertJsonPath('found', true);
    }

    public function test_invalid_isbn_is_rejected_on_product_creation(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Livre', 'sku' => 'LIV-002', 'barcode' => '9782070368229',
            'purchase_price' => 0, 'sale_price' => 1000, 'tax_rate' => 0,
            'stock_quantity' => 1, 'stock_alert_threshold' => 0, 'status' => 'draft',
        ])->assertSessionHasErrors('barcode');
    }

    public function test_manual_movement_records_stock_before_and_after(): void
    {
        $this->actingAs($this->admin)->post(route('admin.stock.store-movement'), [
            'product_id' => $this->book->id, 'type' => 'out', 'quantity' => 2, 'reason' => 'Abîmé',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(8, $this->book->fresh()->stock_quantity);
        $movement = StockMovement::latest('id')->first();
        $this->assertSame(StockMovement::TYPE_ADJUSTMENT_OUT, $movement->type);
        $this->assertSame(10, $movement->stock_before);
        $this->assertSame(8, $movement->stock_after);
    }

    public function test_supplier_reception_increases_stock(): void
    {
        $supplier = Supplier::create(['name' => 'Diffuseur Abidjan']);

        $this->actingAs($this->admin)->post(route('admin.stock.store-reception'), [
            'supplier_id' => $supplier->id, 'reference' => 'BL-42',
            'items' => [['product_id' => $this->book->id, 'quantity' => 5, 'unit_cost' => 3000]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(15, $this->book->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->book->id, 'type' => 'purchase', 'quantity' => 5,
            'reference_type' => Supplier::class, 'reference_id' => $supplier->id,
        ]);
    }

    public function test_inventory_sets_the_counted_quantity(): void
    {
        $this->actingAs($this->admin)->post(route('admin.stock.adjust-inventory'), [
            'reason' => 'Inventaire annuel',
            'adjustments' => [['product_id' => $this->book->id, 'new_quantity' => 7]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(7, $this->book->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['type' => 'inventory', 'quantity' => -3, 'stock_after' => 7]);
    }

    public function test_scanner_stock_movement_is_saved(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.scanner.stock-movement'), [
            'product_id' => $this->book->id, 'type' => 'in', 'quantity' => 4,
        ])->assertOk();

        $this->assertSame(14, $this->book->fresh()->stock_quantity);
    }

    public function test_low_stock_alert_fires_once_when_crossing_the_threshold(): void
    {
        $this->actingAs($this->admin);

        // 10 → 4 : au-dessus du seuil (3), pas d'alerte
        StockMovement::createMovement($this->book, StockMovement::TYPE_SALE, -6);
        // 4 → 3 : franchissement, une alerte
        StockMovement::createMovement($this->book->fresh(), StockMovement::TYPE_SALE, -1);
        // 3 → 2 : déjà sous le seuil, pas de nouvelle alerte
        StockMovement::createMovement($this->book->fresh(), StockMovement::TYPE_SALE, -1);
        // 2 → 0 : rupture, une alerte rupture
        StockMovement::createMovement($this->book->fresh(), StockMovement::TYPE_SALE, -2);
        // réassort 0 → 10 : aucune alerte
        StockMovement::createMovement($this->book->fresh(), StockMovement::TYPE_PURCHASE, 10);

        $this->assertSame(1, ActivityLog::where('action', 'low_stock_alert')->count());
        $this->assertSame(1, ActivityLog::where('action', 'out_of_stock_alert')->count());
    }

    public function test_shop_search_finds_books_by_author_and_isbn(): void
    {
        foreach (['Kourouma', '978-2-07-036822-8', 'Seuil'] as $term) {
            $this->get(route('shop.index', ['search' => $term]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('products.data.0.id', $this->book->id));
        }
    }
}
