<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Models\SchoolList;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SchoolListController extends Controller
{
    public function index(Request $request)
    {
        $list = $request->filled('liste')
            ? SchoolList::active()->with('items.product.images', 'items.product.variants')->find($request->integer('liste'))
            : null;

        $whatsapp = Setting::get('social_whatsapp');

        return Inertia::render('SchoolLists/Index', [
            'directory' => SchoolList::directory(),
            'list' => $list ? [
                'id' => $list->id,
                'school' => $list->school,
                'class_name' => $list->class_name,
                'school_year' => $list->school_year,
                'notes' => $list->notes,
                'items' => $list->items
                    ->filter(fn ($i) => $i->product && $i->product->status === 'active')
                    ->map(fn ($i) => $this->item($i))
                    ->values(),
            ] : null,
            'whatsapp_number' => $whatsapp ? preg_replace('/\D/', '', $whatsapp) : null,
        ]);
    }

    private function item($item): array
    {
        $p = $item->product;
        $hasVariants = $p->variants->isNotEmpty();
        $stock = $hasVariants ? (int) $p->variants->sum('stock_quantity') : (int) $p->stock_quantity;

        return [
            'product_id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'author' => $p->author,
            'price' => (float) $p->sale_price,
            'quantity' => $item->quantity,
            // Un article à tailles/couleurs se choisit sur sa fiche : pas d'ajout groupé
            'has_variants' => $hasVariants,
            'available' => ! $hasVariants && ($stock >= $item->quantity || $p->allow_backorder),
            'stock' => $stock,
            'primary_image' => $p->images->firstWhere('is_primary', true)?->path ?? $p->images->first()?->path,
        ];
    }
}
