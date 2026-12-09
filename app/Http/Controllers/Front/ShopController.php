<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Services\BundlePricingService;
use App\Services\FlashSalePricing;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ShopController extends Controller
{
    /**
     * Page catalogue / boutique
     */
    public function index(Request $request)
    {
        $query = Product::active()
            ->with(['images', 'category', 'variants']);

        // Filtres
        if ($request->filled('category')) {
            $category = Category::where('slug', $request->category)->first();
            if ($category) {
                $categoryIds = $category->getAllChildrenIds();
                $query->whereIn('category_id', $categoryIds);
            }
        }

        if ($request->filled('min_price')) {
            $query->where('sale_price', '>=', $request->min_price);
        }

        if ($request->filled('max_price')) {
            $query->where('sale_price', '<=', $request->max_price);
        }

        if ($request->filled('color')) {
            $query->whereHas('variants.attributeValues', function ($q) use ($request) {
                $q->where('slug', $request->color);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('publisher', 'like', "%{$search}%");

                // Recherche par ISBN, saisi avec ou sans tirets
                $isbn = \App\Support\Isbn::normalize($search);
                if ($isbn !== null && preg_match('/^[0-9]{8,13}$/', $isbn)) {
                    $q->orWhere('barcode', $isbn);
                }
            });
        }

        // Recherche par photo : mots-clés (au moins un doit correspondre), triés par pertinence
        $terms = collect(explode(',', (string) $request->input('terms', '')))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => mb_strlen($t) >= 2)
            ->take(6)->values();
        $termsFallback = false;

        if ($terms->isNotEmpty()) {
            $withoutTerms = clone $query;

            $query->where(function ($q) use ($terms) {
                foreach ($terms as $t) {
                    $q->orWhere('name', 'like', "%{$t}%")
                        ->orWhere('short_description', 'like', "%{$t}%")
                        ->orWhere('description', 'like', "%{$t}%");
                }
            });

            // Aucun résultat avec les mots-clés : on montre la catégorie reconnue
            if ($request->filled('category') && ! (clone $query)->exists()) {
                $query = $withoutTerms;
                $termsFallback = true;
            } elseif (! $request->filled('sort')) {
                $score = [];
                $bindings = [];
                foreach ($terms as $i => $t) {
                    $w = count($terms) - $i; // le premier mot-clé (type d'article) compte le plus
                    $score[] = '(CASE WHEN name LIKE ? THEN '.($w * 3).' ELSE 0 END)';
                    $score[] = "(CASE WHEN short_description LIKE ? THEN {$w} ELSE 0 END)";
                    $bindings[] = "%{$t}%";
                    $bindings[] = "%{$t}%";
                }
                $query->orderByRaw('('.implode(' + ', $score).') DESC', $bindings);
            }
        }

        // Filtre promotions
        if ($request->filled('on_sale')) {
            $query->onSale();
        }

        // Filtre produits en vedette
        if ($request->filled('featured')) {
            $query->featured();
        }

        // Tri
        switch ($request->get('sort', 'newest')) {
            case 'price_asc':
                $query->orderBy('sale_price', 'asc');
                break;
            case 'price_desc':
                $query->orderBy('sale_price', 'desc');
                break;
            case 'name':
                $query->orderBy('name', 'asc');
                break;
            case 'popular':
                $query->orderBy('sales_count', 'desc');
                break;
            default:
                $query->latest();
        }

        $products = $query->paginate(12)->withQueryString();

        // Données pour les filtres — 3 niveaux de catégories pour la sidebar
        $categories = Category::active()->roots()->with('children.children')->ordered()->get();

        // Une seule instance pour toute la page : labelForProduct relit les
        // promotions à chaque appel, inutile de le faire 12 fois.
        $pricing = app(BundlePricingService::class);

        // Format data for Inertia
        $productsData = [
            // Prix flash en cours : le même que celui facturé au panier
            'data' => app(FlashSalePricing::class)->applyToCards($products->map(function ($product) use ($pricing) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'price' => $product->sale_price,
                    'compare_price' => $product->compare_price,
                    'author' => $product->author,
                    'stock' => $product->has_variants ? $product->variants->sum('stock_quantity') : $product->stock_quantity,
                    'allow_backorder' => (bool) $product->allow_backorder,
                    'has_variants' => $product->variants->isNotEmpty(),
                    'promotion_label' => $pricing->labelForProduct($product),
                    'primary_image' => $product->images->where('is_primary', true)->first()?->path ?? $product->images->first()?->path,
                ];
            })),
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'per_page' => $products->perPage(),
            'total' => $products->total(),
            'prev_page_url' => $products->previousPageUrl(),
            'next_page_url' => $products->nextPageUrl(),
        ];

        $categoriesData = $categories->map(function ($cat) {
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'children' => $cat->children->map(fn ($child) => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'slug' => $child->slug,
                    'children' => $child->children->map(fn ($gc) => [
                        'id' => $gc->id,
                        'name' => $gc->name,
                        'slug' => $gc->slug,
                    ])->values()->toArray(),
                ])->values()->toArray(),
            ];
        });

        return Inertia::render('Shop/Index', [
            'products' => $productsData,
            'categories' => $categoriesData,
            'filters' => $request->only(['category', 'search', 'min_price', 'max_price', 'sort', 'on_sale', 'featured', 'terms', 'image_search']),
            'termsFallback' => $termsFallback,
            'currentCategory' => isset($category) ? ['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug] : null,
        ]);
    }

    /**
     * Page catégorie
     */
    public function category(string $slug, Request $request)
    {
        $category = Category::where('slug', $slug)->active()->firstOrFail();

        // Eager loading pour éviter N+1 dans getAllChildrenIds() et pour le fil d'ariane
        $category->load('children.children.children', 'parent.parent.parent');

        $categoryIds = $category->getAllChildrenIds();

        // Construire la chaîne d'ancêtres pour le fil d'ariane
        $ancestors = [];
        $p = $category->parent;
        $visited = [$category->id];
        while ($p && ! in_array($p->id, $visited)) {
            $visited[] = $p->id;
            array_unshift($ancestors, ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug]);
            $p = $p->parent ?? null;
        }

        $query = Product::active()
            ->whereIn('category_id', $categoryIds)
            ->with(['images', 'category', 'variants.attributeValues.attribute']);

        // Filtres du rayon : prix, en stock, en promotion
        $query->when($request->filled('min_price'), fn ($q) => $q->where('sale_price', '>=', (int) $request->min_price))
            ->when($request->filled('max_price'), fn ($q) => $q->where('sale_price', '<=', (int) $request->max_price))
            ->when($request->boolean('in_stock'), fn ($q) => $q->where(fn ($q) => $q
                ->where('stock_quantity', '>', 0)->orWhere('allow_backorder', true)
                ->orWhereHas('variants', fn ($v) => $v->where('stock_quantity', '>', 0))))
            ->when($request->boolean('on_sale'), fn ($q) => $q->whereColumn('compare_price', '>', 'sale_price'));

        // Tri
        switch ($request->get('sort', 'newest')) {
            case 'price_asc':
                $query->orderBy('sale_price', 'asc');
                break;
            case 'price_desc':
                $query->orderBy('sale_price', 'desc');
                break;
            case 'name':
                $query->orderBy('name', 'asc');
                break;
            case 'popular':
                $query->orderBy('sales_count', 'desc');
                break;
            default:
                $query->latest();
        }

        $products = $query->paginate(24)->withQueryString();

        $subcategories = $category->children()->active()->ordered()->get();
        // Photo de sous-catégorie : la sienne, sinon celle d'un de ses produits (comme l'accueil)
        $subImages = $subcategories->mapWithKeys(fn ($s) => [$s->id => $s->image ?: \App\Models\ProductImage::query()
            ->whereHas('product', fn ($q) => $q->active()->whereIn('category_id', $s->getAllChildrenIds()))
            ->orderByDesc('is_primary')->value('path')]);

        $pricing = app(BundlePricingService::class);

        $formatProduct = fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'price' => $p->sale_price,
            'compare_price' => $p->compare_price,
            'author' => $p->author,
            'stock' => $p->has_variants ? $p->variants->sum('stock_quantity') : $p->stock_quantity,
            'allow_backorder' => (bool) $p->allow_backorder,
            'has_variants' => $p->variants->isNotEmpty(),
            'promotion_label' => $pricing->labelForProduct($p),
            'category_name' => $p->category?->name,
            'primary_image' => $p->images->where('is_primary', true)->first()?->path ?? $p->images->first()?->path,
        ];

        return Inertia::render('Shop/Category', [
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'icon' => $category->icon ?: $category->parent?->icon,
                'image' => $category->image,
                'ancestors' => $ancestors,
            ],
            'subcategories' => $subcategories->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
                'image' => $subImages[$s->id] ?? null,
            ])->toArray(),
            'products' => [
                'data' => app(FlashSalePricing::class)->applyToCards($products->map($formatProduct)),
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'total' => $products->total(),
                'prev_page_url' => $products->previousPageUrl(),
                'next_page_url' => $products->nextPageUrl(),
            ],
            'filters' => (object) $request->only(['sort', 'min_price', 'max_price', 'in_stock', 'on_sale']),
        ]);
    }

    /**
     * Page produit avec sélecteur de couleurs
     */
    public function product(string $slug)
    {
        $product = Product::where('slug', $slug)
            ->active()
            ->with([
                'images' => fn ($q) => $q->orderBy('position'),
                'category.parent.parent',
                'variants' => fn ($q) => $q->active()->with('attributeValues.attribute'),
                'reviews' => fn ($q) => $q->approved()->latest()->take(5),
            ])
            ->firstOrFail();

        // Incrémenter les vues
        $product->increment('views_count');

        // Attribut visuel (vignettes) : "couleur" ou tout attribut de type color (ex: "Design")
        $visualAttribute = $product->variants
            ->pluck('attributeValues')
            ->flatten()
            ->filter(fn ($av) => $av->attribute && ($av->attribute->slug === 'couleur' || $av->attribute->type === 'color'))
            ->groupBy('attribute_id')
            ->sortByDesc(fn ($avs) => $avs->unique('id')->count())
            ->map(fn ($avs) => $avs->first()->attribute)
            ->first();
        $visualAttributeId = $visualAttribute?->id;

        // Organiser les variantes par couleur
        $variantsByColor = $product->variants->groupBy(function ($variant) use ($visualAttributeId) {
            $colorAttr = $visualAttributeId ? $variant->attributeValues->first(fn ($av) => (int) $av->attribute_id === (int) $visualAttributeId) : null;

            return $colorAttr?->id ?? 'default';
        });

        // Récupérer les couleurs disponibles
        $availableColors = $product->variants
            ->pluck('attributeValues')
            ->flatten()
            ->filter(fn ($av) => $visualAttributeId && (int) $av->attribute_id === (int) $visualAttributeId)
            ->unique('id');

        // Détecter l'attribut secondaire : parmi les attributs non visuels,
        // prendre celui qui a le plus de valeurs distinctes sur ce produit.
        // Ex: coloring book → design(17 valeurs) > âge(1 valeur) → design est retenu.
        $secondaryAttribute = $product->variants
            ->pluck('attributeValues')
            ->flatten()
            ->filter(fn ($av) => $av->attribute && (int) $av->attribute_id !== (int) $visualAttributeId)
            ->groupBy('attribute_id')
            ->sortByDesc(fn ($avs) => $avs->unique('id')->count())
            ->map(fn ($avs) => $avs->first()->attribute)
            ->first();
        $secondaryAttributeSlug = $secondaryAttribute?->slug;
        $secondaryAttributeName = $secondaryAttribute?->name ?? 'Taille';

        // Cross-sell : produits de la même catégorie (prix similaire ±30%)
        // inRandomOrder() remplacé par shuffle PHP pour éviter ORDER BY RAND() (full table scan)
        $relatedProducts = Product::active()
            ->where('id', '!=', $product->id)
            ->where('category_id', $product->category_id)
            ->where('sale_price', '>=', $product->sale_price * 0.7)
            ->where('sale_price', '<=', $product->sale_price * 1.3)
            ->with(['images', 'variants'])
            ->take(12)
            ->get()
            ->shuffle()
            ->take(4);

        // Upsell : produit plus premium (même catégorie, prix 20-100% plus élevé)
        $upsellProducts = Product::active()
            ->where('id', '!=', $product->id)
            ->where('category_id', $product->category_id)
            ->where('sale_price', '>', $product->sale_price * 1.2)
            ->where('sale_price', '<=', $product->sale_price * 2)
            ->with(['images', 'variants'])
            ->orderBy('sale_price')
            ->take(2)
            ->get();

        // Format colors
        $colorsData = $availableColors->map(function ($attrValue) {
            return [
                'id' => $attrValue->id,
                'name' => $attrValue->value,
                'hex' => $attrValue->color_code ?? null,
                'image' => $attrValue->image_url,
            ];
        })->values()->toArray();

        // Format secondary attribute values (uniquement l'attribut secondaire retenu)
        $secondaryValues = $secondaryAttribute
            ? $product->variants
                ->pluck('attributeValues')
                ->flatten()
                ->filter(fn ($av) => $av->attribute && $av->attribute->id === $secondaryAttribute->id)
                ->unique('id')
                ->map(fn ($attrValue) => [
                    'id' => $attrValue->id,
                    'value' => $attrValue->value,
                ])
                ->values()
                ->toArray()
            : [];

        // Vente flash en cours : price est le prix facturé au panier, regular_price
        // le prix normal à barrer. Même règle que le panier (FlashSalePricing).
        $flashPricing = app(FlashSalePricing::class);
        $flashSale = $flashPricing->saleFor($product);
        $chargedPrice = fn (float $regular) => $flashSale ? $flashSale->priceFor($regular) : $regular;

        // Format variants
        $variantsData = $product->variants->map(function ($variant) use ($secondaryAttribute, $visualAttributeId, $flashPricing, $product, $chargedPrice) {
            $colorAttr = $visualAttributeId ? $variant->attributeValues->first(fn ($av) => (int) $av->attribute_id === (int) $visualAttributeId) : null;
            $secondaryAttr = $secondaryAttribute
                ? $variant->attributeValues->firstWhere(fn ($av) => $av->attribute?->id === $secondaryAttribute->id)
                : null;
            $regular = $flashPricing->regularPrice($product, $variant);

            return [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'price' => $chargedPrice($regular),
                'regular_price' => $regular,
                'stock' => $variant->stock_quantity,
                'color_id' => $colorAttr?->id,
                'secondary_id' => $secondaryAttr?->id,
                'image' => $variant->image ? asset('storage/'.$variant->image) : null,
            ];
        })->toArray();

        $formatSmallProduct = fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'price' => $p->sale_price,
            'compare_price' => $p->compare_price,
            'author' => $p->author,
            'stock' => $p->has_variants ? $p->variants->sum('stock_quantity') : $p->stock_quantity,
            'allow_backorder' => (bool) $p->allow_backorder,
            'has_variants' => $p->variants->isNotEmpty(),
            'primary_image' => $p->images->where('is_primary', true)->first()?->path ?? $p->images->first()?->path,
        ];

        $reviewsData = $product->reviews->map(function ($r) {
            return [
                'id' => $r->id,
                'rating' => $r->rating,
                'body' => $r->body,
                'author' => $r->customer
                    ? $r->customer->first_name.' '.mb_substr($r->customer->last_name ?? '', 0, 1).'.'
                    : 'Client',
                'created_at' => $r->created_at->format('d/m/Y'),
            ];
        })->toArray();

        $reviewAvg = $product->reviews->avg('rating');
        $reviewCount = $product->reviews->count();

        $whatsapp = \App\Models\Setting::get('social_whatsapp');
        $whatsappNumber = $whatsapp ? preg_replace('/\D/', '', $whatsapp) : null;

        // Format data for Inertia
        $productData = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'price' => $chargedPrice($flashPricing->regularPrice($product)),
            'regular_price' => $flashPricing->regularPrice($product),
            'compare_price' => $product->compare_price,
            'flash_sale' => $flashSale ? [
                'name' => $flashSale->name,
                'discount_percent' => $flashSale->discount_percent,
                'ends_at' => $flashSale->ends_at->toIso8601String(),
            ] : null,
            'stock' => $product->has_variants ? $product->variants->sum('stock_quantity') : $product->stock_quantity,
            'allow_backorder' => (bool) $product->allow_backorder,
            'short_description' => $product->short_description,
            'author' => $product->author,
            'publisher' => $product->publisher,
            'isbn' => $product->barcode && \App\Support\Isbn::looksLikeIsbn13($product->barcode) ? $product->barcode : null,
            'description' => $product->description,
            'weight' => $product->weight,
            'images' => $product->images->pluck('path')->toArray(),
            'category' => $product->category ? (function () use ($product) {
                $ancestors = [];
                $p = $product->category->parent;
                $visited = [$product->category->id];
                while ($p && ! in_array($p->id, $visited)) {
                    $visited[] = $p->id;
                    array_unshift($ancestors, ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug]);
                    $p = $p->parent ?? null;
                }

                return [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                    'ancestors' => $ancestors,
                ];
            })() : null,
            'has_variants' => $product->variants->isNotEmpty(),
            'variants' => $variantsData,
            'colors' => $colorsData,
            'visual_attribute_name' => $visualAttribute?->name ?? 'Couleur',
            'secondary_attribute' => $secondaryAttribute ? [
                'slug' => $secondaryAttribute->slug,
                'name' => $secondaryAttribute->name,
                'values' => $secondaryValues,
            ] : null,
            'reviews' => $reviewsData,
            'review_avg' => $reviewAvg ? round($reviewAvg, 1) : null,
            'review_count' => $reviewCount,
        ];

        return Inertia::render('Shop/Product', [
            'product' => $productData,
            // Au premier niveau : c'est là que la fiche produit les lit. En vente
            // flash, le produit n'entre dans aucun lot : rien à annoncer.
            'promotions' => $flashSale ? [] : app(BundlePricingService::class)->forProduct($product),
            'related_products' => $flashPricing->applyToCards($relatedProducts->map($formatSmallProduct)),
            'upsell_products' => $flashPricing->applyToCards($upsellProducts->map($formatSmallProduct)),
            'whatsapp_number' => $whatsappNumber,
        ]);
    }

    /**
     * API : Récupérer les données d'une variante (pour AJAX)
     */
    public function getVariant(Product $product, Request $request)
    {
        $colorId = $request->get('color_id');
        $sizeId = $request->get('size_id');

        $variant = $product->variants()
            ->whereHas('attributeValues', function ($q) use ($colorId) {
                $q->where('attribute_values.id', $colorId);
            })
            ->when($sizeId, function ($q) use ($sizeId) {
                $q->whereHas('attributeValues', function ($q2) use ($sizeId) {
                    $q2->where('attribute_values.id', $sizeId);
                });
            })
            ->with('attributeValues')
            ->first();

        if (! $variant) {
            return response()->json(['error' => 'Variante non trouvée'], 404);
        }

        return response()->json([
            'id' => $variant->id,
            'sku' => $variant->sku,
            'price' => $variant->sale_price ?? $product->sale_price,
            'price_formatted' => number_format($variant->sale_price ?? $product->sale_price, 2, ',', ' ').' €',
            'stock' => $variant->stock_quantity,
            'in_stock' => $variant->stock_quantity > 0 || $product->allow_backorder,
            'image' => $variant->image ? asset('storage/'.$variant->image) : null,
        ]);
    }
}
