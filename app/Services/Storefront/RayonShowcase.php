<?php

namespace App\Services\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Accueil « grand magasin » (mode librairie), organisation type Amazon :
 * - cartes de rayon : 4 sous-catégories illustrées par une vraie photo de produit ;
 * - rangées de produits par rayon.
 * Photo d'une catégorie : son image si l'admin en a mis une, sinon celle d'un de ses produits.
 */
class RayonShowcase
{
    private ?Collection $all = null;

    /** Cartes de rayon (mises en cache 10 min ; vidées par librairie:categories). */
    public function forHome(int $limit = 12): array
    {
        return Cache::remember('home_rayons', 600, fn () => $this->roots()->take($limit)->map(function (Category $rayon) {
            $children = $this->childrenOf($rayon->id);
            $tiles = ($children->isNotEmpty() ? $children : collect([$rayon]))->take(4)
                ->map(fn (Category $c) => [
                    'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug,
                    'image' => $this->imageFor($c),
                ])->values()->all();

            return [
                'id' => $rayon->id,
                'name' => $rayon->name,
                'slug' => $rayon->slug,
                'icon' => $rayon->icon,
                'products_count' => Product::active()->whereIn('category_id', $this->descendants($rayon->id))->count(),
                'tiles' => $tiles,
            ];
        })->values()->all());
    }

    /**
     * Une rangée de produits par rayon qui en a, dans l'ordre des rayons.
     *
     * @param  callable  $format  formateur de carte produit de l'accueil
     */
    public function productRows(callable $format, int $rows = 6, int $perRow = 12): array
    {
        return $this->roots()->map(function (Category $rayon) use ($format, $perRow) {
            $products = Product::active()
                ->with(['images', 'variants', 'category'])
                ->whereIn('category_id', $this->descendants($rayon->id))
                ->orderByDesc('is_featured')->latest()
                ->take($perRow)->get();

            return $products->isEmpty() ? null : [
                'id' => $rayon->id, 'name' => $rayon->name, 'slug' => $rayon->slug,
                'products' => $products->map($format)->values()->all(),
            ];
        })->filter()->take($rows)->values()->all();
    }

    private function categories(): Collection
    {
        return $this->all ??= Category::query()->where('is_active', true)
            ->orderBy('order')->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'slug', 'image', 'icon']);
    }

    private function roots(): Collection
    {
        return $this->categories()->whereNull('parent_id')->values();
    }

    private function childrenOf(int $id): Collection
    {
        return $this->categories()->where('parent_id', $id)->values();
    }

    /** La catégorie et toutes ses sous-catégories (garde-fou contre les boucles). */
    private function descendants(int $id, array $seen = []): array
    {
        $ids = [$id];
        foreach ($this->childrenOf($id) as $child) {
            if (! in_array($child->id, [...$seen, $id], true)) {
                $ids = [...$ids, ...$this->descendants($child->id, [...$seen, $id])];
            }
        }

        return $ids;
    }

    private function imageFor(Category $category): ?string
    {
        return $category->image ?: ProductImage::query()
            ->whereHas('product', fn ($q) => $q->active()->whereIn('category_id', $this->descendants($category->id)))
            ->orderByDesc('is_primary')
            ->value('path');
    }
}
