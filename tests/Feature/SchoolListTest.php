<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SchoolList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Listes scolaires : saisie dans l'admin, consultation et ajout groupé au panier.
 */
class SchoolListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $cahier;

    private Product $manuel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Fournitures', 'slug' => 'fournitures', 'is_active' => true]);
        $base = ['status' => 'active', 'category_id' => $category->id, 'track_stock' => true, 'stock_alert_threshold' => 0];
        $this->cahier = Product::create($base + ['name' => 'Cahier 200 pages', 'sku' => 'CAH-200', 'sale_price' => 500, 'stock_quantity' => 50]);
        $this->manuel = Product::create($base + ['name' => 'Mathématiques 6e', 'sku' => 'MAN-6', 'sale_price' => 4500, 'stock_quantity' => 0]);
    }

    private function makeList(array $attrs = []): SchoolList
    {
        $list = SchoolList::create($attrs + ['school' => 'Collège Moderne', 'class_name' => '6e', 'is_active' => true]);
        $list->items()->create(['product_id' => $this->cahier->id, 'quantity' => 4, 'position' => 0]);
        $list->items()->create(['product_id' => $this->manuel->id, 'quantity' => 1, 'position' => 1]);

        return $list;
    }

    public function test_admin_creates_a_list_with_its_items(): void
    {
        $this->actingAs($this->admin)->post(route('admin.school-lists.store'), [
            'school' => 'Collège Moderne', 'class_name' => '6e', 'is_active' => true,
            'items' => [['id' => $this->cahier->id, 'quantity' => 4], ['id' => $this->manuel->id, 'quantity' => 1]],
        ])->assertRedirect();

        $list = SchoolList::firstOrFail();
        $this->assertSame([4, 1], $list->items->pluck('quantity')->all());
    }

    public function test_updating_a_list_replaces_its_items(): void
    {
        $list = $this->makeList();

        $this->actingAs($this->admin)->put(route('admin.school-lists.update', $list), [
            'school' => 'Collège Moderne', 'class_name' => '6e', 'is_active' => true,
            'items' => [['id' => $this->manuel->id, 'quantity' => 2]],
        ])->assertRedirect();

        $this->assertSame([[$this->manuel->id, 2]], $list->fresh()->items->map(fn ($i) => [$i->product_id, $i->quantity])->all());
    }

    public function test_shop_page_shows_directory_and_selected_list(): void
    {
        $list = $this->makeList();
        SchoolList::create(['school' => 'Lycée Masqué', 'class_name' => '2nde', 'is_active' => false]);

        $this->get(route('school-lists.index', ['liste' => $list->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SchoolLists/Index')
                ->has('directory', 1)
                ->where('list.class_name', '6e')
                ->where('list.items.0.available', true)
                ->where('list.items.1.available', false));
    }

    public function test_parent_adds_checked_items_to_cart_and_out_of_stock_ones_are_skipped(): void
    {
        $list = $this->makeList();

        $this->post(route('cart.add-list', $list), ['items' => [
            ['product_id' => $this->cahier->id, 'quantity' => 4],
            ['product_id' => $this->manuel->id, 'quantity' => 1],
        ]])->assertRedirect(route('cart.index'))->assertSessionHas('warning');

        $this->assertDatabaseHas('cart_items', ['product_id' => $this->cahier->id, 'quantity' => 4]);
        $this->assertDatabaseMissing('cart_items', ['product_id' => $this->manuel->id]);
    }

    public function test_cart_ignores_products_outside_the_list_and_caps_quantities(): void
    {
        $list = $this->makeList();
        $other = Product::create(['name' => 'Autre', 'sku' => 'AUT', 'sale_price' => 100, 'stock_quantity' => 9, 'status' => 'active', 'category_id' => $this->cahier->category_id]);

        $this->post(route('cart.add-list', $list), ['items' => [
            ['product_id' => $this->cahier->id, 'quantity' => 40],
            ['product_id' => $other->id, 'quantity' => 1],
        ]])->assertRedirect(route('cart.index'));

        $this->assertDatabaseHas('cart_items', ['product_id' => $this->cahier->id, 'quantity' => 4]);
        $this->assertDatabaseMissing('cart_items', ['product_id' => $other->id]);
    }

    public function test_shared_link_of_a_list_shows_school_and_class(): void
    {
        $list = $this->makeList();

        $this->get(route('school-lists.index', ['liste' => $list->id]))
            ->assertSee('<meta property="og:title"     content="Liste scolaire 6e — Collège Moderne" />', false);
    }

    public function test_inactive_list_cannot_be_added_to_cart(): void
    {
        $list = $this->makeList(['is_active' => false]);

        $this->post(route('cart.add-list', $list), ['items' => [['product_id' => $this->cahier->id, 'quantity' => 1]]])
            ->assertNotFound();
    }
}
