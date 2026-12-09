<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Rules\ValidIsbn;
use App\Support\Isbn;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ProductController extends Controller
{
    /**
     * Liste des produits (Inertia)
     */
    public function index(Request $request)
    {
        Inertia::setRootView('layouts.admin-inertia');

        $products = Product::query()
            ->with(['images', 'category', 'variants'])
            ->when($request->search, fn ($q) => $q->where(fn ($q2) => $q2
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->when($request->category === 'none', fn ($q) => $q->whereNull('category_id'))
            ->when($request->category && $request->category !== 'none', fn ($q) => $q->where('category_id', $request->category))
            ->when($request->stock === 'out', fn ($q) => $q->where('stock_quantity', '<=', 0))
            ->when($request->stock === 'low', fn ($q) => $q->whereColumn('stock_quantity', '<=', 'stock_alert_threshold')->where('stock_quantity', '>', 0))
            ->when($request->fiche === 'incomplete', fn ($q) => $q->where(fn ($q2) => $q2
                ->whereNull('short_description')->orWhere('short_description', '')
                ->orWhereNull('description')->orWhere('description', '')))
            ->orderBy('created_at', 'desc')
            ->paginate(in_array((int) $request->per_page, [20, 50, 100]) ? (int) $request->per_page : 20)
            ->withQueryString();

        // Catégories avec chemin complet (ex: "Mode › Homme › T-shirts Homme")
        $categories = Category::with('parent.parent')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => str_replace(' > ', ' › ', $c->full_path)])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return Inertia::render('Admin/Products/Index', [
            'pageTitle' => 'Produits',
            'products' => $products,
            'categories' => $categories,
            'filters' => $request->only('search', 'status', 'category', 'stock', 'fiche', 'per_page'),
        ]);
    }

    /**
     * Changer la catégorie de plusieurs produits d'un coup
     */
    public function bulkUpdateCategory(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:products,id',
            'category_id' => 'required|integer|exists:categories,id',
        ]);

        $count = Product::whereIn('id', $validated['ids'])
            ->update(['category_id' => $validated['category_id']]);

        $category = Category::find($validated['category_id']);

        return back()->with('success', "{$count} produit(s) déplacé(s) dans « {$category->name} ».");
    }

    /**
     * Formulaire de création
     */
    public function create()
    {
        Inertia::setRootView('layouts.admin-inertia');

        $categories = Category::active()->ordered()->with('parent.parent.parent')->get()->map(fn ($c) => [
            'id' => $c->id,
            'full_path' => $c->full_path,
        ]);

        $attributes = $this->formatAttributesForFrontend();

        return Inertia::render('Admin/Products/Create', [
            'categories' => $categories,
            'attributes' => $attributes,
        ]);
    }

    /**
     * Enregistrer un nouveau produit
     */
    public function store(Request $request)
    {
        $request->merge(['barcode' => Isbn::normalize($request->input('barcode'))]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_description' => 'nullable|string|max:500',
            'description' => 'nullable|string',
            'sku' => 'required|string|unique:products',
            'barcode' => ['nullable', 'string', 'unique:products', new ValidIsbn],
            'author' => 'nullable|string|max:255',
            'publisher' => 'nullable|string|max:255',
            'purchase_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'compare_price' => 'nullable|numeric|min:0',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'stock_quantity' => 'required|integer|min:0',
            'stock_alert_threshold' => 'required|integer|min:0',
            'category_id' => 'nullable|exists:categories,id',
            'status' => 'required|in:draft,active,archived',
            'is_featured' => 'boolean',
            'is_new' => 'boolean',
            'weight' => 'nullable|numeric|min:0',
            'has_variants' => 'boolean',
            'track_stock' => 'boolean',
            'allow_backorder' => 'boolean',
            'is_dropshipping' => 'boolean',
            'images.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        // Nettoyer les descriptions (supprimer les espaces multiples et les répétitions)
        if (! empty($validated['description'])) {
            $validated['description'] = preg_replace('/\s+/', ' ', trim($validated['description']));
        }
        if (! empty($validated['short_description'])) {
            $validated['short_description'] = preg_replace('/\s+/', ' ', trim($validated['short_description']));
        }

        // Générer un slug unique
        $baseSlug = Str::slug($validated['name']);
        $slug = $baseSlug;
        $counter = 1;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }
        $validated['slug'] = $slug;

        $validated['is_featured'] = $request->boolean('is_featured');
        $validated['is_new'] = $request->boolean('is_new');
        $validated['has_variants'] = $request->boolean('has_variants');
        $validated['track_stock'] = $request->boolean('track_stock', true);
        $validated['allow_backorder'] = $request->boolean('allow_backorder');
        $validated['is_dropshipping'] = $request->boolean('is_dropshipping');

        DB::beginTransaction();

        try {
            $product = Product::create($validated);

            // Upload des images
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $index => $image) {
                    $path = $this->resizeAndStoreImage($image, 'products/'.$product->id);

                    ProductImage::create([
                        'product_id' => $product->id,
                        'path' => $path,
                        'is_primary' => $index === 0,
                        'position' => $index,
                    ]);
                }
            }

            DB::commit();

            ActivityLog::logCreated($product, "Produit {$product->name} créé");

            return redirect()
                ->route('admin.products.edit', $product)
                ->with('success', 'Produit créé avec succès. Vous pouvez maintenant ajouter les variantes.');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Erreur lors de la création : '.$e->getMessage());
        }
    }

    /**
     * Afficher un produit
     */
    public function show(Product $product)
    {
        Inertia::setRootView('layouts.admin-inertia');

        $product->load(['category', 'images', 'variants.attributeValues.attribute', 'stockMovements' => function ($q) {
            $q->latest()->take(10);
        }]);

        $totalSales = $product->orderItems()->sum('quantity');
        $totalRevenue = $product->orderItems()->sum(\DB::raw('quantity * unit_price'));

        $productData = [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'author' => $product->author,
            'publisher' => $product->publisher,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'purchase_price' => $product->purchase_price,
            'sale_price' => $product->sale_price,
            'compare_price' => $product->compare_price,
            'tax_rate' => $product->tax_rate,
            'weight' => $product->weight,
            'stock_quantity' => $product->stock_quantity,
            'stock_alert_threshold' => $product->stock_alert_threshold,
            'status' => $product->status,
            'is_featured' => $product->is_featured,
            'is_new' => $product->is_new,
            'has_variants' => $product->has_variants,
            'track_stock' => $product->track_stock,
            'sales_count' => $totalSales,
            'category' => $product->category ? ['id' => $product->category->id, 'name' => $product->category->name] : null,
            'images' => $product->images->map(fn ($i) => [
                'id' => $i->id,
                'path' => $i->path,
                'is_primary' => $i->is_primary,
            ]),
            'variants' => $product->variants->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->name,
                'stock_quantity' => $v->stock_quantity,
                'sale_price' => $v->sale_price,
                'image' => $v->image,
                'attribute_values' => $v->attributeValues->map(fn ($av) => [
                    'id' => $av->id,
                    'value' => $av->value,
                    'attribute' => $av->attribute ? ['name' => $av->attribute->name, 'slug' => $av->attribute->slug] : null,
                ]),
            ]),
        ];

        $movements = $product->stockMovements->map(fn ($m) => [
            'id' => $m->id,
            'type' => $m->type,
            'quantity' => $m->quantity,
            'note' => $m->note,
            'created_at_fmt' => $m->created_at->format('d/m/Y H:i'),
        ]);

        return Inertia::render('Admin/Products/Show', [
            'product' => $productData,
            'stockMovements' => $movements,
            'totalSales' => (int) $totalSales,
            'totalRevenue' => (float) $totalRevenue,
        ]);
    }

    /**
     * Formulaire d'édition
     */
    public function edit(Product $product)
    {
        Inertia::setRootView('layouts.admin-inertia');

        $product->load(['images' => fn ($q) => $q->orderBy('position'), 'variants.attributeValues.attribute']);

        $categories = Category::active()->ordered()->with('parent.parent.parent')->get()->map(fn ($c) => [
            'id' => $c->id,
            'full_path' => $c->full_path,
        ]);

        $attributes = $this->formatAttributesForFrontend();

        $productData = [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'author' => $product->author,
            'publisher' => $product->publisher,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'purchase_price' => $product->purchase_price,
            'sale_price' => $product->sale_price,
            'compare_price' => $product->compare_price,
            'tax_rate' => $product->tax_rate,
            'weight' => $product->weight,
            'stock_quantity' => $product->stock_quantity,
            'stock_alert_threshold' => $product->stock_alert_threshold,
            'status' => $product->status,
            'category_id' => $product->category_id,
            'is_featured' => $product->is_featured,
            'is_new' => $product->is_new,
            'has_variants' => $product->has_variants,
            'track_stock' => $product->track_stock,
            'sales_count' => $product->orderItems()->sum('quantity'),
            'images' => $product->images->map(fn ($i) => [
                'id' => $i->id,
                'path' => $i->path,
                'is_primary' => $i->is_primary,
            ]),
            'variants' => $product->variants->map(fn ($v) => $this->formatVariantForFrontend($v)),
        ];

        return Inertia::render('Admin/Products/Edit', [
            'product' => $productData,
            'categories' => $categories,
            'attributes' => $attributes,
        ]);
    }

    /**
     * Mettre à jour un produit
     */
    public function update(Request $request, Product $product)
    {
        $request->merge(['barcode' => Isbn::normalize($request->input('barcode'))]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_description' => 'nullable|string|max:500',
            'description' => 'nullable|string',
            'sku' => 'required|string|unique:products,sku,'.$product->id,
            'barcode' => ['nullable', 'string', 'unique:products,barcode,'.$product->id, new ValidIsbn],
            'author' => 'nullable|string|max:255',
            'publisher' => 'nullable|string|max:255',
            'purchase_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'compare_price' => 'nullable|numeric|min:0',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'stock_quantity' => 'required|integer|min:0',
            'stock_alert_threshold' => 'required|integer|min:0',
            'category_id' => 'nullable|exists:categories,id',
            'status' => 'required|in:draft,active,archived',
            'is_featured' => 'boolean',
            'is_new' => 'boolean',
            'weight' => 'nullable|numeric|min:0',
            'has_variants' => 'boolean',
            'track_stock' => 'boolean',
            'allow_backorder' => 'boolean',
            'is_dropshipping' => 'boolean',
            'images.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        // Nettoyer les descriptions (supprimer les espaces multiples et les répétitions)
        if (! empty($validated['description'])) {
            $validated['description'] = preg_replace('/\s+/', ' ', trim($validated['description']));
        }
        if (! empty($validated['short_description'])) {
            $validated['short_description'] = preg_replace('/\s+/', ' ', trim($validated['short_description']));
        }

        $validated['is_featured'] = $request->boolean('is_featured');
        $validated['is_new'] = $request->boolean('is_new');
        $validated['has_variants'] = $request->boolean('has_variants');
        $validated['track_stock'] = $request->boolean('track_stock', true);
        $validated['allow_backorder'] = $request->boolean('allow_backorder');
        $validated['is_dropshipping'] = $request->boolean('is_dropshipping');

        // Mettre à jour le slug si le nom a changé
        if ($validated['name'] !== $product->name) {
            $baseSlug = Str::slug($validated['name']);
            $slug = $baseSlug;
            $counter = 1;
            // Vérifier l'unicité en excluant le produit actuel
            while (Product::where('slug', $slug)->where('id', '!=', $product->id)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
            $validated['slug'] = $slug;
        }

        $oldValues = $product->toArray();

        DB::beginTransaction();

        try {
            $product->update($validated);

            // Upload des nouvelles images
            if ($request->hasFile('images')) {
                $lastPosition = $product->images()->max('position') ?? -1;

                foreach ($request->file('images') as $index => $image) {
                    $path = $this->resizeAndStoreImage($image, 'products/'.$product->id);

                    ProductImage::create([
                        'product_id' => $product->id,
                        'path' => $path,
                        'is_primary' => ! $product->images()->exists() && $index === 0,
                        'position' => $lastPosition + $index + 1,
                    ]);
                }
            }

            DB::commit();

            ActivityLog::logUpdated($product, $oldValues, "Produit {$product->name} modifié");

            return redirect()
                ->route('admin.products.edit', $product)
                ->with('success', 'Produit mis à jour avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Erreur lors de la mise à jour : '.$e->getMessage());
        }
    }

    /**
     * Supprimer un produit (ou l'archiver s'il a des commandes)
     */
    public function destroy(Product $product)
    {
        // Si le produit a des commandes, archiver au lieu de supprimer
        $hasOrders = $product->orderItems()->exists();

        if ($hasOrders) {
            $product->update(['status' => 'archived']);

            return back()->with('success', 'Le produit a été archivé (impossible de le supprimer car il est associé à des commandes).');
        }

        DB::beginTransaction();

        try {
            // Supprimer les images des variantes
            foreach ($product->variants as $variant) {
                if ($variant->image) {
                    Storage::disk('public')->delete($variant->image);
                }
            }

            // Supprimer les images du produit
            foreach ($product->images as $image) {
                Storage::disk('public')->delete($image->path);
            }

            // Supprimer le produit (les variantes seront supprimées en cascade)
            $productName = $product->name;
            $productId = $product->id;

            ActivityLog::logDeleted($product, "Produit {$productName} supprimé");

            $product->delete();

            // Supprimer le dossier des images du produit s'il existe
            $productImagesDir = 'products/'.$productId;
            if (Storage::disk('public')->exists($productImagesDir)) {
                Storage::disk('public')->deleteDirectory($productImagesDir);
            }

            DB::commit();

            return redirect()
                ->route('admin.products.index')
                ->with('success', 'Produit supprimé avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur lors de la suppression du produit', [
                'product_id' => $product->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Erreur lors de la suppression : '.$e->getMessage());
        }
    }

    /**
     * Suppression en masse de produits
     */
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:products,id',
        ]);

        $deleted = 0;
        $archived = 0;
        $errors = 0;

        foreach ($validated['ids'] as $id) {
            $product = Product::with(['variants', 'images'])->find($id);
            if (! $product) {
                continue;
            }

            if ($product->orderItems()->exists()) {
                $product->update(['status' => 'archived']);
                $archived++;

                continue;
            }

            DB::beginTransaction();

            try {
                foreach ($product->variants as $variant) {
                    if ($variant->image) {
                        Storage::disk('public')->delete($variant->image);
                    }
                }

                foreach ($product->images as $image) {
                    Storage::disk('public')->delete($image->path);
                }

                $productId = $product->id;
                $productName = $product->name;

                ActivityLog::logDeleted($product, "Produit {$productName} supprimé (bulk)");

                $product->delete();

                $productImagesDir = 'products/'.$productId;
                if (Storage::disk('public')->exists($productImagesDir)) {
                    Storage::disk('public')->deleteDirectory($productImagesDir);
                }

                DB::commit();
                $deleted++;
            } catch (\Exception $e) {
                DB::rollBack();
                $errors++;
                \Log::error('Erreur bulk destroy produit', [
                    'product_id' => $id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $parts = [];
        if ($deleted > 0) {
            $parts[] = "{$deleted} supprimé(s)";
        }
        if ($archived > 0) {
            $parts[] = "{$archived} archivé(s) (commandes associées)";
        }
        if ($errors > 0) {
            $parts[] = "{$errors} en erreur";
        }

        $message = $parts ? implode(', ', $parts).'.' : 'Aucun produit traité.';

        return back()->with($errors > 0 && $deleted === 0 && $archived === 0 ? 'error' : 'success', $message);
    }

    /**
     * Ajouter une variante (générique : N attributs).
     *
     * Le formulaire envoie :
     *   attributes[<attribute_id>] = <attribute_value_id>
     * (plus les anciens champs color_id / size_id pour rétro-compatibilité)
     */
    public function storeVariant(Request $request, Product $product)
    {
        $validated = $request->validate([
            'attributes' => 'nullable|array',
            'attributes.*' => 'nullable|integer|exists:attribute_values,id',
            'color_id' => 'nullable|exists:attribute_values,id',
            'size_id' => 'nullable|exists:attribute_values,id',
            'sku' => 'required|string|unique:product_variants',
            'stock_quantity' => 'required|integer|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        // Construit la liste des paires (attribute_id → attribute_value_id)
        $pairs = $this->normalizeAttributePairs($request);

        if (empty($pairs)) {
            return back()->with('error', 'Vous devez sélectionner au moins une valeur d\'attribut pour la variante.');
        }

        DB::beginTransaction();

        try {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => $validated['sku'],
                'stock_quantity' => $validated['stock_quantity'],
                'sale_price' => $validated['sale_price'] ?? null,
                'is_active' => true,
            ]);

            foreach ($pairs as $attributeId => $attributeValueId) {
                DB::table('product_variant_values')->insert([
                    'product_variant_id' => $variant->id,
                    'attribute_id' => $attributeId,
                    'attribute_value_id' => $attributeValueId,
                ]);
            }

            $variant->generateName();

            if ($request->hasFile('image')) {
                $path = $this->resizeAndStoreImage($request->file('image'), 'products/'.$product->id.'/variants');
                $variant->update(['image' => $path]);
            } elseif (! $variant->image) {
                // Copier l'image de la valeur couleur si disponible
                $colorAttrIds = \App\Models\Attribute::where('type', 'color')->pluck('id')->all();
                foreach ($pairs as $attrId => $attrValId) {
                    if (in_array($attrId, $colorAttrIds)) {
                        $colorVal = \App\Models\AttributeValue::find($attrValId);
                        if ($colorVal?->image) {
                            $variant->update(['image' => $colorVal->image]);
                        }
                        break;
                    }
                }
            }

            if (! $product->has_variants) {
                $product->update(['has_variants' => true]);
            }

            DB::commit();

            $variant->load('attributeValues.attribute');

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'variant' => $this->formatVariantForFrontend($variant),
                    'message' => 'Variante ajoutée avec succès.',
                ]);
            }

            return back()->with('success', 'Variante ajoutée avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', 'Erreur : '.$e->getMessage());
        }
    }

    /**
     * Créer plusieurs variantes en une seule soumission (grille / produit cartésien).
     *
     * Chaque ligne envoie :
     *   rows[i][sku]
     *   rows[i][stock_quantity]
     *   rows[i][sale_price]
     *   rows[i][attributes][<attribute_id>] = <attribute_value_id>
     */
    public function bulkStoreVariants(Request $request, Product $product)
    {
        $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.sku' => 'required|string|max:100',
            'rows.*.stock_quantity' => 'required|integer|min:0',
            'rows.*.sale_price' => 'nullable|numeric|min:0',
            'rows.*.purchase_price' => 'nullable|numeric|min:0',
            'rows.*.compare_price' => 'nullable|numeric|min:0',
            'rows.*.barcode' => 'nullable|string|max:100',
            'rows.*.weight' => 'nullable|numeric|min:0',
            'rows.*.stock_alert_threshold' => 'nullable|integer|min:0',
            'rows.*.attributes' => 'nullable|array',
            'rows.*.attributes.*' => 'nullable|integer|exists:attribute_values,id',
            'rows.*.size_id' => 'nullable|exists:attribute_values,id',
            'rows.*.color_id' => 'nullable|exists:attribute_values,id',
        ]);

        // Vérifie que chaque clé d'attribut est bien un attribute_id valide
        $validAttributeIds = Attribute::pluck('id')->all();

        $created = 0;
        $skipped = 0;

        DB::beginTransaction();
        try {
            foreach ($request->rows as $row) {
                $sku = trim($row['sku'] ?? '');
                if ($sku === '') {
                    continue;
                }

                if (ProductVariant::where('sku', $sku)->exists()) {
                    $skipped++;

                    continue;
                }

                // Construire la liste des paires pour cette ligne
                $pairs = $this->buildPairsFromRow($row, $validAttributeIds);

                if (empty($pairs)) {
                    // Une variante sans aucun attribut n'a pas de sens → on ignore
                    $skipped++;

                    continue;
                }

                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'stock_quantity' => (int) ($row['stock_quantity'] ?? 0),
                    'sale_price' => ! empty($row['sale_price']) ? $row['sale_price'] : null,
                    'purchase_price' => ! empty($row['purchase_price']) ? $row['purchase_price'] : null,
                    'compare_price' => ! empty($row['compare_price']) ? $row['compare_price'] : null,
                    'barcode' => ! empty($row['barcode']) ? $row['barcode'] : null,
                    'weight' => ! empty($row['weight']) ? $row['weight'] : null,
                    'stock_alert_threshold' => isset($row['stock_alert_threshold']) && $row['stock_alert_threshold'] !== '' ? (int) $row['stock_alert_threshold'] : null,
                    'is_active' => true,
                ]);

                foreach ($pairs as $attributeId => $attributeValueId) {
                    DB::table('product_variant_values')->insert([
                        'product_variant_id' => $variant->id,
                        'attribute_id' => $attributeId,
                        'attribute_value_id' => $attributeValueId,
                    ]);
                }

                // Auto-assign color image to variant
                if (! $variant->image) {
                    $colorAttributeIds = Attribute::where('type', 'color')->pluck('id')->all();
                    foreach ($pairs as $attrId => $attrValId) {
                        if (in_array($attrId, $colorAttributeIds)) {
                            $colorValue = AttributeValue::find($attrValId);
                            if ($colorValue && $colorValue->image) {
                                $variant->update(['image' => $colorValue->image]);
                            }
                            break;
                        }
                    }
                }

                $variant->generateName();
                $created++;
            }

            if (! $product->has_variants && $created > 0) {
                $product->update(['has_variants' => true]);
            }

            DB::commit();

            $msg = "{$created} variante(s) créée(s)";
            if ($skipped > 0) {
                $msg .= ", {$skipped} ignorée(s) (SKU déjà existant ou ligne invalide)";
            }

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => $created > 0,
                    'message' => $msg,
                    'created' => $created,
                    'skipped' => $skipped,
                ], $created > 0 ? 200 : 422);
            }

            return back()->with($created > 0 ? 'success' : 'error', $msg.'.');

        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', 'Erreur : '.$e->getMessage());
        }
    }

    /**
     * Construit le tableau [attribute_id => attribute_value_id] pour la création
     * d'une variante unique, en agrégeant les nouveaux et anciens champs.
     */
    private function normalizeAttributePairs(Request $request): array
    {
        $pairs = [];

        // Nouveau format : tableau attributes[attribute_id] = value_id
        if (is_array($request->input('attributes'))) {
            foreach ($request->input('attributes') as $attributeId => $valueId) {
                if (! empty($valueId)) {
                    $pairs[(int) $attributeId] = (int) $valueId;
                }
            }
        }

        // Rétro-compat : color_id / size_id
        if ($request->filled('color_id')) {
            $colorAttr = Attribute::where('slug', 'couleur')->first();
            if ($colorAttr) {
                $pairs[(int) $colorAttr->id] = (int) $request->input('color_id');
            }
        }
        if ($request->filled('size_id')) {
            $sizeAttr = Attribute::where('slug', 'taille')->first();
            if ($sizeAttr) {
                $pairs[(int) $sizeAttr->id] = (int) $request->input('size_id');
            }
        }

        return $pairs;
    }

    /**
     * Idem mais pour une ligne de la grille bulk.
     *
     * @param  array<int>  $validAttributeIds
     */
    private function buildPairsFromRow(array $row, array $validAttributeIds): array
    {
        $pairs = [];

        if (! empty($row['attributes']) && is_array($row['attributes'])) {
            foreach ($row['attributes'] as $attributeId => $valueId) {
                $aid = (int) $attributeId;
                $vid = (int) $valueId;
                if ($vid > 0 && in_array($aid, $validAttributeIds, true)) {
                    $pairs[$aid] = $vid;
                }
            }
        }

        // Rétro-compat
        if (! empty($row['color_id'])) {
            $colorAttr = Attribute::where('slug', 'couleur')->first();
            if ($colorAttr) {
                $pairs[(int) $colorAttr->id] = (int) $row['color_id'];
            }
        }
        if (! empty($row['size_id'])) {
            $sizeAttr = Attribute::where('slug', 'taille')->first();
            if ($sizeAttr) {
                $pairs[(int) $sizeAttr->id] = (int) $row['size_id'];
            }
        }

        return $pairs;
    }

    /**
     * Modifier le stock / prix / état d'une variante (AJAX inline, updates partiels acceptés).
     */
    public function updateVariant(Request $request, Product $product, ProductVariant $variant)
    {
        if ($variant->product_id !== $product->id) {
            abort(404);
        }

        $validated = $request->validate([
            'stock_quantity' => 'sometimes|required|integer|min:0',
            'sale_price' => 'sometimes|nullable|numeric|min:0',
            'purchase_price' => 'sometimes|nullable|numeric|min:0',
            'compare_price' => 'sometimes|nullable|numeric|min:0',
            'barcode' => 'sometimes|nullable|string|max:100',
            'weight' => 'sometimes|nullable|numeric|min:0',
            'stock_alert_threshold' => 'sometimes|nullable|integer|min:0',
            'is_active' => 'sometimes|boolean',
            'image' => 'sometimes|nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'remove_image' => 'sometimes|boolean',
        ]);

        // Gérer l'image séparément
        unset($validated['image'], $validated['remove_image']);

        if ($request->hasFile('image')) {
            if ($variant->image) {
                Storage::disk('public')->delete($variant->image);
            }
            $validated['image'] = $this->resizeAndStoreImage(
                $request->file('image'),
                'products/'.$product->id.'/variants'
            );
        } elseif ($request->boolean('remove_image') && $variant->image) {
            Storage::disk('public')->delete($variant->image);
            $validated['image'] = null;
        }

        if (empty($validated)) {
            return $request->wantsJson() || $request->ajax()
                ? response()->json(['success' => false, 'message' => 'Aucun champ à mettre à jour.'], 422)
                : back()->with('error', 'Aucun champ à mettre à jour.');
        }

        $variant->update($validated);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'image' => $variant->image,
                'stock_quantity' => $variant->stock_quantity,
                'sale_price' => $variant->sale_price,
                'purchase_price' => $variant->purchase_price,
                'compare_price' => $variant->compare_price,
                'barcode' => $variant->barcode,
                'weight' => $variant->weight,
                'stock_alert_threshold' => $variant->stock_alert_threshold,
                'is_active' => (bool) $variant->is_active,
            ]);
        }

        return back()->with('success', 'Variante mise à jour.');
    }

    /**
     * Appliquer le même prix de vente à toutes les variantes du produit.
     */
    public function bulkUpdateVariantPrice(Request $request, Product $product)
    {
        $validated = $request->validate([
            'sale_price' => 'required|numeric|min:0',
        ]);

        $product->variants()->update(['sale_price' => $validated['sale_price']]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'sale_price' => $validated['sale_price'],
            ]);
        }

        return back()->with('success', 'Prix appliqué à toutes les variantes.');
    }

    /**
     * Supprimer une variante
     */
    public function destroyVariant(Product $product, ProductVariant $variant)
    {
        if ($variant->image) {
            Storage::disk('public')->delete($variant->image);
        }

        $variant->delete();

        // Vérifier s'il reste des variantes
        if ($product->variants()->count() === 0) {
            $product->update(['has_variants' => false]);
        }

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'has_variants' => (bool) $product->fresh()->has_variants,
                'message' => 'Variante supprimée.',
            ]);
        }

        return back()->with('success', 'Variante supprimée.');
    }

    /**
     * Uploader / remplacer l'image d'une variante (AJAX-friendly).
     */
    public function updateVariantImage(Request $request, Product $product, ProductVariant $variant)
    {
        if ($variant->product_id !== $product->id) {
            abort(404);
        }

        $request->validate([
            'image' => 'required|file|mimetypes:image/jpeg,image/png,image/webp|max:5120',
        ], [
            'image.required' => 'Aucune image n\'a été reçue.',
            'image.file' => 'Le fichier envoyé n\'est pas valide.',
            'image.mimetypes' => 'Format non supporté (JPEG, PNG ou WebP uniquement).',
            'image.max' => 'Image trop lourde (5 Mo maximum).',
        ]);

        try {
            if ($variant->image) {
                Storage::disk('public')->delete($variant->image);
            }

            $path = $this->resizeAndStoreImage($request->file('image'), 'products/'.$product->id.'/variants');
            $variant->update(['image' => $path]);
        } catch (\Throwable $e) {
            \Log::error('updateVariantImage failed', [
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'error' => $e->getMessage(),
            ]);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Erreur serveur : '.$e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Erreur lors de l\'upload : '.$e->getMessage());
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'image_url' => asset('storage/'.$path),
                'message' => 'Image de la variante mise à jour.',
            ]);
        }

        return back()->with('success', 'Image de la variante mise à jour.');
    }

    /**
     * Retirer l'image d'une variante sans supprimer la variante.
     */
    public function destroyVariantImage(Request $request, Product $product, ProductVariant $variant)
    {
        if ($variant->product_id !== $product->id) {
            abort(404);
        }

        if ($variant->image) {
            Storage::disk('public')->delete($variant->image);
            $variant->update(['image' => null]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Image retirée.',
            ]);
        }

        return back()->with('success', 'Image retirée.');
    }

    /**
     * Supprimer une image
     */
    public function destroyImage(Product $product, ProductImage $image)
    {
        Storage::disk('public')->delete($image->path);
        $wasPrimary = $image->is_primary;
        $image->delete();

        // Si c'était l'image principale, en définir une nouvelle
        if ($wasPrimary) {
            $newPrimary = $product->images()->orderBy('position')->first();
            if ($newPrimary) {
                $newPrimary->update(['is_primary' => true]);
            }
        }

        return back()->with('success', 'Image supprimée.');
    }

    /**
     * Définir l'image principale
     */
    public function setPrimaryImage(Product $product, ProductImage $image)
    {
        $image->setAsPrimary();

        return back()->with('success', 'Image principale mise à jour.');
    }

    /**
     * Redimensionner et stocker une image uploadée.
     *
     * Crée deux versions :
     *   - thumb/  : 400×400 (listings, miniatures)
     *   - medium/ : 800×800 (page produit)
     *
     * Retourne le chemin de la version medium (utilisé comme référence).
     * Si GD n'est pas disponible, stocke l'original sans modification.
     */
    private function resizeAndStoreImage(UploadedFile $file, string $directory): string
    {
        $filename = Str::uuid().'.webp';
        $diskPath = 'public/'.$directory;

        // Si GD non disponible → stockage direct sans resize
        if (! extension_loaded('gd')) {
            return $file->storeAs($directory, $filename, 'public');
        }

        $mime = $file->getMimeType();
        $src = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($file->getRealPath()),
            'image/png' => imagecreatefrompng($file->getRealPath()),
            'image/webp' => imagecreatefromwebp($file->getRealPath()),
            default => null,
        };

        if ($src === null) {
            return $file->storeAs($directory, $filename, 'public');
        }

        $origW = imagesx($src);
        $origH = imagesy($src);

        // Chemin de stockage sur le disque
        Storage::disk('public')->makeDirectory($directory.'/medium');
        Storage::disk('public')->makeDirectory($directory.'/thumb');
        Storage::disk('public')->makeDirectory($directory.'/og');

        foreach (['medium' => 800, 'thumb' => 400] as $size => $maxPx) {
            [$newW, $newH] = $origW > $origH
                ? [$maxPx, (int) round($origH * $maxPx / $origW)]
                : [(int) round($origW * $maxPx / $origH), $maxPx];

            $dst = imagecreatetruecolor($newW, $newH);

            // Préserver la transparence PNG/WebP
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

            $fullPath = storage_path('app/public/'.$directory.'/'.$size.'/'.$filename);
            imagewebp($dst, $fullPath, 85);
            imagedestroy($dst);
        }

        // Version JPEG pour les OG tags (Facebook/WhatsApp ne supportent pas WebP)
        // Même UUID que $filename mais avec extension .jpg → dérivable depuis app.blade.php
        $ogBasename = pathinfo($filename, PATHINFO_FILENAME).'.jpg';
        $ogW = min($origW, 1200);
        $ogH = (int) round($ogW * $origH / $origW);
        $ogDst = imagecreatetruecolor($ogW, $ogH);
        imagefill($ogDst, 0, 0, imagecolorallocate($ogDst, 255, 255, 255));
        imagecopyresampled($ogDst, $src, 0, 0, 0, 0, $ogW, $ogH, $origW, $origH);
        $ogFullPath = storage_path('app/public/'.$directory.'/og/'.$ogBasename);
        imagejpeg($ogDst, $ogFullPath, 90);
        imagedestroy($ogDst);

        imagedestroy($src);

        // Le chemin stocké en base pointe vers la version medium (WebP)
        // La version OG (JPEG) est dérivée côté PHP en remplaçant /medium/uuid.webp → /og/uuid.jpg
        return $directory.'/medium/'.$filename;
    }

    private function formatAttributesForFrontend()
    {
        return Attribute::with('values')->ordered()->get()->map(fn ($a) => [
            'id' => $a->id,
            'name' => $a->name,
            'type' => $a->type,
            'values' => $a->values->map(fn ($v) => [
                'id' => $v->id,
                'value' => $v->value,
                'color_code' => $v->color_code,
                'image' => $v->image,
                'image_url' => $v->image_url,
            ]),
        ]);
    }

    private function formatVariantForFrontend(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'barcode' => $variant->barcode,
            'name' => $variant->name,
            'stock_quantity' => $variant->stock_quantity,
            'stock_alert_threshold' => $variant->stock_alert_threshold,
            'sale_price' => $variant->sale_price,
            'purchase_price' => $variant->purchase_price,
            'compare_price' => $variant->compare_price,
            'weight' => $variant->weight,
            'is_active' => (bool) $variant->is_active,
            'image' => $variant->image,
            'attribute_values' => $variant->attributeValues->map(fn ($av) => [
                'id' => $av->id,
                'value' => $av->value,
                'color_code' => $av->color_code,
                'attribute' => $av->attribute ? [
                    'name' => $av->attribute->name,
                    'slug' => $av->attribute->slug,
                    'type' => $av->attribute->type,
                ] : null,
            ]),
        ];
    }
}
