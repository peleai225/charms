<?php

namespace App\Services\Storefront;

use App\Models\Category;
use App\Models\ProductImage;
use Illuminate\Support\Facades\Cache;

/**
 * Accueil « grand magasin » (mode librairie) : chaque rayon avec une vraie photo,
 * son nombre d'articles en ligne et ses principales sous-catégories.
 * Photo : l'image du rayon si l'admin en a mis une, sinon celle d'un de ses produits.
 */
class RayonShowcase
{
    public function forHome(int $limit = 12): array
    {
        return Cache::remember('home_rayons', 600, fn () => $this->build($limit));
    }

    private function build(int $limit): array
    {
        $all = Category::query()->where('is_active', true)->orderBy('order')->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'slug', 'image', 'icon']);
        $childrenOf = $all->groupBy('parent_id');

        $descendants = function (int $id, array $seen = []) use (&$descendants, $childrenOf): array {
            $ids = [$id];
            foreach ($childrenOf->get($id, collect()) as $child) {
                if (! in_array($child->id, $seen, true)) {
                    $ids = [...$ids, ...$descendants($child->id, [...$seen, $id])];
                }
            }

            return $ids;
        };

        return $all->whereNull('parent_id')->take($limit)->map(function (Category $rayon) use ($descendants, $childrenOf) {
            $ids = $descendants($rayon->id);

            $productsCount = \App\Models\Product::active()->whereIn('category_id', $ids)->count();
            $image = $rayon->image ?: ProductImage::query()
                ->whereHas('product', fn ($q) => $q->active()->whereIn('category_id', $ids))
                ->orderByDesc('is_primary')
                ->value('path');

            return [
                'id' => $rayon->id,
                'name' => $rayon->name,
                'slug' => $rayon->slug,
                'icon' => $rayon->icon,
                'image' => $image,
                'products_count' => $productsCount,
                'children' => $childrenOf->get($rayon->id, collect())->take(3)
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug])->values()->all(),
                'more' => max(0, $childrenOf->get($rayon->id, collect())->count() - 3),
            ];
        })->values()->all();
    }
}
