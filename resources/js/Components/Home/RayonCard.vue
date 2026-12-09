<script setup>
import { Link } from '@inertiajs/vue3'
import CategoryIcon from '@/Components/Storefront/CategoryIcon.vue'

// Carte de rayon : 4 sous-catégories, chacune illustrée par la photo d'un vrai produit.
defineProps({
    rayon: { type: Object, required: true },
})
</script>

<template>
    <article class="flex h-full flex-col rounded-3xl bg-white p-4 md:p-5">
        <h3 class="text-lg font-bold leading-tight text-slate-900">
            <Link :href="`/categorie/${rayon.slug}`" class="hover:text-primary-700">{{ rayon.name }}</Link>
        </h3>

        <ul class="mt-3 grid flex-1 grid-cols-2 gap-3">
            <li v-for="tile in rayon.tiles" :key="tile.id" class="min-w-0">
                <Link :href="`/categorie/${tile.slug}`" class="group block">
                    <span class="flex aspect-square items-center justify-center overflow-hidden rounded-2xl bg-slate-100">
                        <img v-if="tile.image" :src="`/storage/${tile.image}`" alt="" loading="lazy"
                            class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105 motion-reduce:transition-none" />
                        <CategoryIcon v-else :icon="rayon.icon" class="h-8 w-8 text-slate-300" />
                    </span>
                    <span class="mt-1.5 block truncate text-[13px] text-slate-700 group-hover:text-primary-700">{{ tile.name }}</span>
                </Link>
            </li>
        </ul>

        <Link :href="`/categorie/${rayon.slug}`"
            class="mt-3 inline-flex min-h-[44px] items-center text-sm font-semibold text-primary-700 hover:underline underline-offset-4">
            {{ rayon.products_count > 1 ? `Voir les ${rayon.products_count} articles` : rayon.products_count === 1 ? "Voir l'article" : 'Voir le rayon' }}
        </Link>
    </article>
</template>
