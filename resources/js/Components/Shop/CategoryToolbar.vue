<script setup>
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { SlidersHorizontal } from 'lucide-vue-next';

// Filtres d'un rayon : en stock, en promo, fourchette de prix, et tri.
const props = defineProps({
    base: { type: String, required: true },
    filters: { type: Object, default: () => ({}) },
    total: { type: Number, default: 0 },
});

const sortOptions = [
    { value: 'newest', label: 'Nouveautés' },
    { value: 'popular', label: 'Meilleures ventes' },
    { value: 'price_asc', label: 'Prix croissant' },
    { value: 'price_desc', label: 'Prix décroissant' },
    { value: 'name', label: 'Nom A–Z' },
];

const f = reactive({
    sort: props.filters?.sort || 'newest',
    in_stock: !!props.filters?.in_stock,
    on_sale: !!props.filters?.on_sale,
    min_price: props.filters?.min_price ?? '',
    max_price: props.filters?.max_price ?? '',
});
const priceOpen = ref(!!(f.min_price || f.max_price));

function apply() {
    const params = Object.fromEntries(Object.entries({
        sort: f.sort !== 'newest' ? f.sort : undefined,
        in_stock: f.in_stock ? 1 : undefined,
        on_sale: f.on_sale ? 1 : undefined,
        min_price: f.min_price || undefined,
        max_price: f.max_price || undefined,
    }).filter(([, v]) => v !== undefined));
    router.get(props.base, params, { preserveScroll: true, preserveState: true });
}

function toggle(key) {
    f[key] = !f[key];
    apply();
}

const chip = (active) => active
    ? 'bg-primary-600 text-primary-contrast border-primary-600'
    : 'bg-white text-slate-700 border-slate-300 hover:border-primary-600 hover:text-primary-700';
</script>

<template>
    <div class="rounded-2xl bg-white p-3 md:p-4">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="toggle('in_stock')" :aria-pressed="f.in_stock"
                class="h-10 rounded-full border px-4 text-sm font-medium transition-colors" :class="chip(f.in_stock)">
                En stock
            </button>
            <button type="button" @click="toggle('on_sale')" :aria-pressed="f.on_sale"
                class="h-10 rounded-full border px-4 text-sm font-medium transition-colors" :class="chip(f.on_sale)">
                En promotion
            </button>
            <button type="button" @click="priceOpen = !priceOpen" :aria-expanded="priceOpen"
                class="inline-flex h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-medium transition-colors" :class="chip(!!(f.min_price || f.max_price))">
                <SlidersHorizontal class="h-4 w-4" aria-hidden="true" />
                Prix
            </button>

            <label class="ml-auto flex items-center gap-2 text-sm text-slate-600">
                <span class="hidden sm:inline">Trier par</span>
                <select :value="f.sort" @change="f.sort = $event.target.value; apply()" aria-label="Trier par"
                    class="h-10 rounded-full border border-slate-300 bg-white pl-4 pr-9 text-sm text-slate-800 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30">
                    <option v-for="o in sortOptions" :key="o.value" :value="o.value" :selected="o.value === f.sort">{{ o.label }}</option>
                </select>
            </label>
        </div>

        <form v-if="priceOpen" @submit.prevent="apply" class="mt-3 flex flex-wrap items-end gap-2 border-t border-slate-100 pt-3">
            <label class="text-sm text-slate-600">
                Prix min (F CFA)
                <input v-model="f.min_price" type="number" min="0" step="500" inputmode="numeric"
                    class="mt-1 block h-10 w-36 rounded-full border border-slate-300 px-4 text-sm focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30">
            </label>
            <label class="text-sm text-slate-600">
                Prix max (F CFA)
                <input v-model="f.max_price" type="number" min="0" step="500" inputmode="numeric"
                    class="mt-1 block h-10 w-36 rounded-full border border-slate-300 px-4 text-sm focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30">
            </label>
            <button type="submit" class="h-10 rounded-full bg-primary-600 px-5 text-sm font-semibold text-primary-contrast hover:bg-primary-700">
                Appliquer
            </button>
        </form>
    </div>
</template>
