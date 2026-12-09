<script setup>
import FrontLayout from '@/Layouts/FrontLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ProductCard from '@/Components/ProductCard.vue';
import CategoryToolbar from '@/Components/Shop/CategoryToolbar.vue';
import CategoryIcon from '@/Components/Storefront/CategoryIcon.vue';
import { computed } from 'vue';
import { ChevronLeft, ChevronRight, PackageOpen } from 'lucide-vue-next';

const props = defineProps({
    category:      Object,
    subcategories: Array,
    products:      Object,
    filters:       Object,
});

const base = computed(() => `/categorie/${props.category.slug}`);
const hasFilters = computed(() => ['min_price', 'max_price', 'in_stock', 'on_sale'].some((k) => props.filters?.[k]));
const countLabel = (n) => `${n} article${n > 1 ? 's' : ''}`;

// Pagination numérotée : première, dernière, et 2 pages autour de la page courante
const pages = computed(() => {
    const { current_page: cur, last_page: last } = props.products;
    const set = new Set([1, last, cur - 1, cur, cur + 1].filter((p) => p >= 1 && p <= last));
    const list = [...set].sort((a, b) => a - b);
    return list.flatMap((p, i) => (i && p - list[i - 1] > 1 ? ['…', p] : [p]));
});

function goTo(page) {
    router.get(base.value, { ...props.filters, page }, { preserveScroll: false });
}
</script>

<template>
    <FrontLayout :title="category.name">
        <Head>
            <title>{{ category.name }}</title>
            <meta v-if="category.description" name="description" :content="category.description" />
        </Head>

        <div class="bg-slate-100 pb-12">
            <div class="mx-auto max-w-7xl space-y-5 px-4 pt-4 md:pt-6">

                <!-- En-tête du rayon -->
                <header class="flex items-center gap-6 rounded-3xl bg-white p-5 md:p-8">
                    <div class="min-w-0 flex-1">
                        <nav aria-label="Fil d'Ariane" class="mb-3 flex flex-wrap items-center gap-1.5 text-sm text-slate-500">
                            <Link href="/" class="hover:text-primary-700">Accueil</Link>
                            <template v-for="ancestor in (category.ancestors ?? [])" :key="ancestor.id">
                                <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                                <Link :href="`/categorie/${ancestor.slug}`" class="hover:text-primary-700">{{ ancestor.name }}</Link>
                            </template>
                        </nav>
                        <h1 class="text-[28px] font-extrabold leading-tight tracking-tight text-slate-900 md:text-[40px]">{{ category.name }}</h1>
                        <p v-if="category.description" class="mt-2 max-w-[65ch] text-base text-slate-600">{{ category.description }}</p>
                        <p class="mt-2 text-sm font-medium text-primary-700">{{ countLabel(products.total) }}</p>
                    </div>
                    <img v-if="category.image" :src="`/storage/${category.image}`" alt=""
                        class="hidden h-36 w-52 shrink-0 rounded-2xl object-cover md:block" />
                </header>

                <!-- Sous-catégories : photos réelles, défilent au doigt -->
                <nav v-if="subcategories?.length" aria-label="Sous-catégories">
                    <ul class="-mx-4 flex snap-x gap-3 overflow-x-auto scroll-px-4 px-4 pb-1 [scrollbar-width:none]">
                        <li v-for="sub in subcategories" :key="sub.id" class="w-28 shrink-0 snap-start md:w-32">
                            <Link :href="`/categorie/${sub.slug}`" class="group block rounded-2xl bg-white p-2 transition-shadow hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary-600">
                                <span class="flex aspect-square items-center justify-center overflow-hidden rounded-xl bg-primary-50">
                                    <img v-if="sub.image" :src="`/storage/${sub.image}`" alt="" loading="lazy" class="h-full w-full object-cover" />
                                    <CategoryIcon v-else :icon="category.icon" class="h-8 w-8 text-primary-600/40" />
                                </span>
                                <span class="mt-2 line-clamp-2 block min-h-[2.5em] text-center text-[13px] font-medium leading-tight text-slate-800 group-hover:text-primary-700">{{ sub.name }}</span>
                            </Link>
                        </li>
                    </ul>
                </nav>

                <!-- Filtres et tri -->
                <CategoryToolbar :base="base" :filters="filters" :total="products.total" />

                <!-- Produits -->
                <ul v-if="products.data?.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-4 lg:grid-cols-4 xl:grid-cols-5">
                    <li v-for="p in products.data" :key="p.id"><ProductCard :product="p" /></li>
                </ul>

                <!-- Vide : avec filtres → les retirer ; sans → rayon en préparation -->
                <div v-else class="rounded-3xl bg-white px-6 py-16 text-center">
                    <PackageOpen class="mx-auto h-10 w-10 text-primary-600" aria-hidden="true" />
                    <template v-if="hasFilters">
                        <h2 class="mt-3 text-xl font-bold text-slate-900">Aucun article ne correspond à ces filtres</h2>
                        <p class="mt-1 text-sm text-slate-600">Élargissez le prix ou retirez un filtre.</p>
                        <Link :href="base" class="mt-5 inline-flex h-11 items-center rounded-full bg-primary-600 px-6 text-sm font-semibold text-primary-contrast hover:bg-primary-700">
                            Retirer les filtres
                        </Link>
                    </template>
                    <template v-else>
                        <h2 class="mt-3 text-xl font-bold text-slate-900">Ce rayon se remplit bientôt</h2>
                        <p class="mt-1 text-sm text-slate-600">Les articles arrivent. En attendant, parcourez le reste du magasin.</p>
                        <Link href="/boutique" class="mt-5 inline-flex h-11 items-center rounded-full bg-primary-600 px-6 text-sm font-semibold text-primary-contrast hover:bg-primary-700">
                            Voir tout le magasin
                        </Link>
                    </template>
                </div>

                <!-- Pagination numérotée -->
                <nav v-if="products.last_page > 1" aria-label="Pages" class="flex items-center justify-center gap-1.5 pt-2">
                    <button type="button" @click="goTo(products.current_page - 1)" :disabled="products.current_page === 1" aria-label="Page précédente"
                        class="flex h-11 w-11 items-center justify-center rounded-full bg-white text-slate-700 hover:bg-primary-50 disabled:opacity-40">
                        <ChevronLeft class="h-5 w-5" />
                    </button>
                    <template v-for="(p, i) in pages" :key="i">
                        <span v-if="p === '…'" class="px-1 text-slate-400">…</span>
                        <button v-else type="button" @click="goTo(p)" :aria-current="p === products.current_page ? 'page' : undefined"
                            class="h-11 min-w-11 rounded-full px-3 text-sm font-semibold"
                            :class="p === products.current_page ? 'bg-primary-600 text-primary-contrast' : 'bg-white text-slate-700 hover:bg-primary-50'">
                            {{ p }}
                        </button>
                    </template>
                    <button type="button" @click="goTo(products.current_page + 1)" :disabled="products.current_page === products.last_page" aria-label="Page suivante"
                        class="flex h-11 w-11 items-center justify-center rounded-full bg-white text-slate-700 hover:bg-primary-50 disabled:opacity-40">
                        <ChevronRight class="h-5 w-5" />
                    </button>
                </nav>
            </div>
        </div>
    </FrontLayout>
</template>
