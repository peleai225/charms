<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SchoolList;
use App\Support\Isbn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SchoolListController extends Controller
{
    public function index(Request $request)
    {
        $lists = SchoolList::withCount('items')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('school', 'like', '%'.$request->search.'%')
                ->orWhere('class_name', 'like', '%'.$request->search.'%')))
            ->orderBy('school')->orderBy('class_name')
            ->paginate(30)->withQueryString();

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/SchoolLists/Index', [
            'lists' => $lists,
            'filters' => $request->only('search'),
        ]);
    }

    public function create()
    {
        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/SchoolLists/Form', [
            'list' => null,
            'schools' => SchoolList::distinct()->orderBy('school')->pluck('school'),
        ]);
    }

    public function store(Request $request)
    {
        $list = DB::transaction(function () use ($request) {
            $list = SchoolList::create($this->validated($request));
            $this->syncItems($list, $request->input('items', []));

            return $list;
        });

        return redirect()->route('admin.school-lists.edit', $list)->with('success', 'Liste enregistrée.');
    }

    public function edit(SchoolList $schoolList)
    {
        $schoolList->load('items.product.images');

        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/SchoolLists/Form', [
            'list' => [
                'id' => $schoolList->id,
                'school' => $schoolList->school,
                'class_name' => $schoolList->class_name,
                'school_year' => $schoolList->school_year,
                'notes' => $schoolList->notes,
                'is_active' => $schoolList->is_active,
                'items' => $schoolList->items->filter(fn ($i) => $i->product)->map(fn ($i) => [
                    ...$this->productOption($i->product),
                    'quantity' => $i->quantity,
                ])->values(),
            ],
            'schools' => SchoolList::distinct()->orderBy('school')->pluck('school'),
        ]);
    }

    public function update(Request $request, SchoolList $schoolList)
    {
        DB::transaction(function () use ($request, $schoolList) {
            $schoolList->update($this->validated($request));
            $this->syncItems($schoolList, $request->input('items', []));
        });

        return back()->with('success', 'Liste mise à jour.');
    }

    public function destroy(SchoolList $schoolList)
    {
        $schoolList->delete();

        return redirect()->route('admin.school-lists.index')->with('success', 'Liste supprimée.');
    }

    /** Recherche d'articles à ajouter : nom, référence, ISBN ou auteur. */
    public function searchProducts(Request $request): JsonResponse
    {
        $term = trim((string) $request->input('q', ''));
        $isbn = Isbn::normalize($term);

        $products = Product::with('images')
            ->where('status', 'active')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")
                ->orWhere('author', 'like', "%{$term}%")
                ->orWhere('barcode', $isbn)))
            ->orderBy('name')
            ->take(15)
            ->get();

        return response()->json(['products' => $products->map(fn ($p) => $this->productOption($p))->values()]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'school' => 'required|string|max:150',
            'class_name' => 'required|string|max:80',
            'school_year' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:2000',
            'is_active' => 'boolean',
            'items' => 'array|max:200',
            'items.*.id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:99',
        ], [
            'school.required' => "Indiquez le nom de l'école.",
            'class_name.required' => 'Indiquez la classe.',
        ]);

        unset($data['items']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function syncItems(SchoolList $list, array $items): void
    {
        $list->items()->delete();

        collect($items)->unique('id')->values()->each(fn ($item, $i) => $list->items()->create([
            'product_id' => $item['id'],
            'quantity' => $item['quantity'],
            'position' => $i,
        ]));
    }

    private function productOption(Product $product): array
    {
        $image = $product->images->firstWhere('is_primary', true) ?? $product->images->first();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'author' => $product->author,
            'sku' => $product->sku,
            'price' => (float) $product->sale_price,
            'stock' => (int) $product->stock_quantity,
            'image' => $image ? asset('storage/'.$image->path) : null,
        ];
    }
}
