<script setup>
import { Link } from '@inertiajs/vue3'
import ProductCard from '@/Components/ProductCard.vue'

// Rangée de produits d'un rayon, qui défile sur le côté (au doigt sur téléphone).
defineProps({
    row: { type: Object, required: true },
})
</script>

<template>
    <section :aria-labelledby="`row-${row.id}`" class="rounded-3xl bg-white p-4 md:p-6">
        <div class="mb-4 flex items-baseline justify-between gap-4">
            <h2 :id="`row-${row.id}`" class="text-xl font-bold text-slate-900 md:text-2xl">{{ row.name }}</h2>
            <Link :href="`/categorie/${row.slug}`" class="inline-flex min-h-[44px] shrink-0 items-center text-sm font-semibold text-primary-700 hover:underline underline-offset-4">
                Voir tout
            </Link>
        </div>
        <ul class="-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-4 px-4 pb-1 md:-mx-6 md:scroll-px-6 md:px-6 [scrollbar-width:thin]">
            <li v-for="p in row.products" :key="p.id" class="w-40 shrink-0 snap-start sm:w-48 lg:w-52">
                <ProductCard :product="p" />
            </li>
        </ul>
    </section>
</template>
