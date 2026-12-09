<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class StockController extends Controller
{
    /**
     * Tableau de bord stock
     */
    public function index()
    {
        // Statistiques globales
        $stats = [
            'total_products' => Product::active()->count(),
            'total_units' => Product::active()->sum('stock_quantity'),
            'stock_value' => Product::active()->selectRaw('SUM(stock_quantity * COALESCE(cost_price, sale_price)) as value')->value('value') ?? 0,
            'out_of_stock' => Product::active()->where('stock_quantity', 0)->where('track_stock', true)->count(),
            'low_stock' => Product::active()->where('track_stock', true)->whereColumn('stock_quantity', '<=', 'stock_alert_threshold')->where('stock_quantity', '>', 0)->count(),
        ];

        // Produits en alerte
        $alertProducts = Product::active()
            ->where('track_stock', true)
            ->where(function ($q) {
                $q->where('stock_quantity', 0)
                    ->orWhereColumn('stock_quantity', '<=', 'stock_alert_threshold');
            })
            ->orderBy('stock_quantity')
            ->take(10)
            ->get();

        // Derniers mouvements
        $recentMovements = StockMovement::with(['product', 'variant', 'user'])
            ->latest()
            ->take(15)
            ->get();

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Stock/Index', [
            'pageTitle' => 'Gestion du Stock',
            'stats' => $stats,
            'alertProducts' => $alertProducts->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'stock_quantity' => $p->stock_quantity,
                'stock_alert_threshold' => $p->stock_alert_threshold,
            ])->values(),
            'recentMovements' => $recentMovements->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'quantity' => $m->quantity,
                'product_name' => $m->product?->name,
                'reason' => $m->reason,
                'created_at' => $m->created_at->diffForHumans(),
            ])->values(),
        ]);
    }

    /**
     * Liste des mouvements de stock
     */
    public function movements(Request $request)
    {
        $query = StockMovement::with(['product', 'variant', 'user', 'supplier']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $movements = $query->latest()->paginate(30)->withQueryString();
        $products = Product::active()->orderBy('name')->get(['id', 'name']);

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Stock/Movements', [
            'pageTitle' => 'Mouvements de stock',
            'movements' => [
                'data' => $movements->map(fn ($m) => [
                    'id' => $m->id,
                    'type' => $m->type,
                    'quantity' => $m->quantity,
                    'quantity_before' => $m->stock_before,
                    'quantity_after' => $m->stock_after,
                    'product_name' => $m->product?->name,
                    'variant_sku' => $m->variant?->sku,
                    'reason' => $m->notes,
                    'user_name' => $m->user?->name,
                    'created_at' => $m->created_at->format('d/m/Y H:i'),
                ])->values(),
                'current_page' => $movements->currentPage(),
                'last_page' => $movements->lastPage(),
                'total' => $movements->total(),
                'prev_page_url' => $movements->previousPageUrl(),
                'next_page_url' => $movements->nextPageUrl(),
                'links' => $movements->linkCollection()->toArray(),
            ],
            'products' => $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'filters' => $request->only(['product_id', 'type', 'start_date', 'end_date']),
        ]);
    }

    /**
     * Formulaire d'ajout de mouvement
     */
    public function createMovement()
    {
        $products = Product::active()->with('variants')->orderBy('name')->get();
        $suppliers = Supplier::active()->orderBy('name')->get();

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Stock/CreateMovement', [
            'pageTitle' => 'Nouveau mouvement de stock',
            'products' => $products->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'stock_quantity' => $p->stock_quantity,
                'variants' => $p->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'stock_quantity' => $v->stock_quantity,
                ])->values(),
            ])->values(),
            'suppliers' => $suppliers->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'prefillProductId' => request('product_id'),
        ]);
    }

    /**
     * Enregistrer un mouvement de stock
     */
    public function storeMovement(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'variant_id' => 'nullable|exists:product_variants,id',
            'type' => 'required|in:in,out,adjustment,return,transfer',
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|string|max:255',
            'reference' => 'nullable|string|max:100',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'unit_cost' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated) {
            $product = Product::lockForUpdate()->findOrFail($validated['product_id']);
            $variant = isset($validated['variant_id']) ? ProductVariant::lockForUpdate()->find($validated['variant_id']) : null;
            $supplier = isset($validated['supplier_id']) ? Supplier::find($validated['supplier_id']) : null;

            // Calculer la quantité signée
            $signedQty = in_array($validated['type'], ['in', 'return'])
                ? $validated['quantity']
                : -$validated['quantity'];

            // Types du formulaire → valeurs autorisées en base
            $type = match ($validated['type']) {
                'in' => $supplier ? StockMovement::TYPE_PURCHASE : StockMovement::TYPE_ADJUSTMENT_IN,
                'return' => StockMovement::TYPE_RETURN_IN,
                'transfer' => StockMovement::TYPE_TRANSFER_OUT,
                default => StockMovement::TYPE_ADJUSTMENT_OUT, // out, adjustment
            };

            StockMovement::createMovement(
                product: $product,
                type: $type,
                quantity: $signedQty,
                variant: $variant,
                unitPrice: isset($validated['unit_cost']) ? (float) $validated['unit_cost'] : null,
                reference: $supplier,
                notes: $this->movementNotes($validated['reason'], $validated['reference'] ?? null, $validated['notes'] ?? null),
            );
        });

        return redirect()
            ->route('admin.stock.movements')
            ->with('success', 'Mouvement de stock enregistré.');
    }

    /**
     * Page de réception fournisseur
     */
    public function reception()
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $products = Product::active()->with('variants')->orderBy('name')->get();

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Stock/Reception', [
            'pageTitle' => 'Réception de marchandises',
            'suppliers' => $suppliers->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'products' => $products->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'stock_quantity' => $p->stock_quantity,
                'variants' => $p->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'stock_quantity' => $v->stock_quantity,
                ])->values(),
            ])->values(),
        ]);
    }

    /**
     * Enregistrer une réception
     */
    public function storeReception(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.variant_id' => 'nullable|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        DB::transaction(function () use ($validated) {
            $supplier = Supplier::findOrFail($validated['supplier_id']);

            foreach ($validated['items'] as $item) {
                $product = Product::lockForUpdate()->findOrFail($item['product_id']);
                $variant = isset($item['variant_id']) ? ProductVariant::lockForUpdate()->find($item['variant_id']) : null;

                StockMovement::createMovement(
                    product: $product,
                    type: StockMovement::TYPE_PURCHASE,
                    quantity: (int) $item['quantity'],
                    variant: $variant,
                    unitPrice: isset($item['unit_cost']) ? (float) $item['unit_cost'] : null,
                    reference: $supplier,
                    notes: $this->movementNotes('Réception fournisseur', $validated['reference'] ?? null, $validated['notes'] ?? null),
                );

                // Mettre à jour le prix d'achat si fourni
                if (! empty($item['unit_cost'])) {
                    if ($variant) {
                        $variant->update(['cost_price' => $item['unit_cost']]);
                    } else {
                        $product->update(['cost_price' => $item['unit_cost']]);
                    }
                }
            }
        });

        return redirect()
            ->route('admin.stock.index')
            ->with('success', 'Réception enregistrée avec succès.');
    }

    /**
     * Page d'inventaire
     */
    public function inventory(Request $request)
    {
        $query = Product::active()->with('variants');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        $products = $query->orderBy('name')->paginate(50)->withQueryString();

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Stock/Inventory', [
            'pageTitle' => 'Inventaire des stocks',
            'products' => [
                'data' => $products->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'stock_quantity' => $p->stock_quantity,
                    'primary_image_url' => $p->primary_image_url ?? null,
                    'variants_count' => $p->variants->count(),
                    'variants' => $p->variants->map(fn ($v) => [
                        'id' => $v->id,
                        'sku' => $v->sku,
                        'stock_quantity' => $v->stock_quantity,
                    ])->values(),
                ])->values(),
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'total' => $products->total(),
                'prev_page_url' => $products->previousPageUrl(),
                'next_page_url' => $products->nextPageUrl(),
                'links' => $products->linkCollection()->toArray(),
            ],
            'filters' => $request->only(['search', 'category_id']),
        ]);
    }

    /**
     * Ajustement d'inventaire
     */
    public function adjustInventory(Request $request)
    {
        $validated = $request->validate([
            'adjustments' => 'required|array',
            'adjustments.*.product_id' => 'required|exists:products,id',
            'adjustments.*.variant_id' => 'nullable|exists:product_variants,id',
            'adjustments.*.new_quantity' => 'required|integer|min:0',
            'reason' => 'required|string|max:255',
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['adjustments'] as $adj) {
                $product = Product::lockForUpdate()->findOrFail($adj['product_id']);
                $variant = isset($adj['variant_id']) ? ProductVariant::lockForUpdate()->find($adj['variant_id']) : null;

                $currentQty = (int) ($variant ? $variant->stock_quantity : $product->stock_quantity);
                $diff = (int) $adj['new_quantity'] - $currentQty;

                if ($diff !== 0) {
                    StockMovement::createMovement(
                        product: $product,
                        type: StockMovement::TYPE_INVENTORY,
                        quantity: $diff,
                        variant: $variant,
                        notes: $this->movementNotes($validated['reason']),
                    );
                }
            }
        });

        return back()->with('success', 'Inventaire ajusté avec succès.');
    }

    /**
     * Alertes de stock
     */
    public function alerts()
    {
        $outOfStock = Product::active()
            ->where('track_stock', true)
            ->where('stock_quantity', 0)
            ->with('category')
            ->get();

        $lowStock = Product::active()
            ->where('track_stock', true)
            ->whereColumn('stock_quantity', '<=', 'stock_alert_threshold')
            ->where('stock_quantity', '>', 0)
            ->with('category')
            ->get();

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Stock/Alerts', [
            'pageTitle' => 'Alertes de stock',
            'outOfStock' => $outOfStock->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'stock_quantity' => $p->stock_quantity,
                'category_name' => $p->category?->name,
            ])->values(),
            'lowStock' => $lowStock->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'stock_quantity' => $p->stock_quantity,
                'stock_alert_threshold' => $p->stock_alert_threshold,
                'category_name' => $p->category?->name,
            ])->values(),
        ]);
    }

    /** Motif, référence et note réunis dans le champ `notes` du mouvement. */
    private function movementNotes(string $reason, ?string $reference = null, ?string $notes = null): string
    {
        return collect([
            $reason,
            $reference ? "Réf. {$reference}" : null,
            $notes,
        ])->filter()->implode(' — ');
    }
}
