<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SchoolList;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Référencement : titre serveur, URL canonique, noindex des pages privées,
 * données structurées (livre, librairie), robots.txt et plan du site.
 */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    private Product $book;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('site_name', 'Librairie du Commerce');
        Setting::set('site_description', 'Librairie et papeterie à Daloa.');
        Setting::set('book_mode', '1');
        Setting::clearCache();

        $category = Category::create(['name' => 'Romans', 'slug' => 'romans', 'is_active' => true]);
        $this->book = Product::create([
            'name' => 'Les Soleils des indépendances', 'sku' => 'LIV-001', 'barcode' => '9782070368228',
            'author' => 'Ahmadou Kourouma', 'publisher' => 'Seuil', 'sale_price' => 5000,
            'status' => 'active', 'category_id' => $category->id, 'stock_quantity' => 3,
        ]);
    }

    public function test_home_has_title_description_canonical_and_bookstore_schema(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title inertia>Librairie du Commerce</title>', false)
            ->assertSee('<meta name="description"        content="Librairie et papeterie à Daloa." />', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'" />', false)
            ->assertSee('"@type":"BookStore"', false)
            ->assertDontSee('noindex');
    }

    public function test_book_page_exposes_author_isbn_and_publisher(): void
    {
        $this->get('/produit/'.$this->book->slug)
            ->assertOk()
            ->assertSee('"isbn":"9782070368228"', false)
            ->assertSee('"author":{"@type":"Person","name":"Ahmadou Kourouma"}', false)
            ->assertSee('Les Soleils des indépendances — Ahmadou Kourouma | Librairie du Commerce', false);
    }

    public function test_canonical_drops_sorting_parameters(): void
    {
        $this->get('/boutique?sort=newest')
            ->assertSee('<link rel="canonical" href="'.url('/boutique').'" />', false);
    }

    public function test_cart_is_not_indexed(): void
    {
        $this->get('/panier')->assertSee('<meta name="robots" content="noindex, follow" />', false);
    }

    public function test_robots_txt_blocks_private_areas_and_points_to_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /admin')
            ->assertSee('Sitemap: '.route('sitemap'));
    }

    public function test_sitemap_lists_published_school_lists_only(): void
    {
        $visible = SchoolList::create(['school' => 'Collège Moderne', 'class_name' => '6e', 'is_active' => true]);
        $hidden = SchoolList::create(['school' => 'Lycée', 'class_name' => '2nde', 'is_active' => false]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee(e(route('school-lists.index', ['liste' => $visible->id])), false)
            ->assertDontSee(e(route('school-lists.index', ['liste' => $hidden->id])), false);
    }
}
