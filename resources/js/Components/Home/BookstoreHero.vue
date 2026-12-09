<script setup>
import { computed } from 'vue'
import HeroBanners from '@/Components/Home/HeroBanners.vue'
import RayonCard from '@/Components/Home/RayonCard.vue'
import ProductRow from '@/Components/Home/ProductRow.vue'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'

// Accueil « grand magasin » (mode librairie), organisé comme une marketplace :
// bannière, cartes de rayon à 4 photos, rangées de produits par rayon, et la rentrée.
// La recherche reste celle de l'en-tête (une seule barre sur la page).
const props = defineProps({
    banners: { type: Array, default: () => [] },
    siteName: { type: String, default: '' },
    rayons: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    directory: { type: Array, default: () => [] },
    whatsappNumber: { type: String, default: null },
})

// La rentrée s'intercale après les deux premières rangées
const firstRows = computed(() => props.rows.slice(0, 2))
const otherRows = computed(() => props.rows.slice(2))
</script>

<template>
    <div class="bg-slate-100">
        <!-- 1. Bannière défilante (gérée dans l'admin) -->
        <div v-if="banners.length" class="mx-auto max-w-7xl px-4 pt-4 md:pt-6">
            <div class="overflow-hidden rounded-3xl">
                <HeroBanners :banners="banners" :site-name="siteName" />
            </div>
        </div>

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 md:space-y-8 md:py-8">
            <!-- 2. Cartes de rayon : défilent au doigt sur téléphone, grille sur ordinateur -->
            <section v-if="rayons.length" aria-label="Rayons">
                <ul class="-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-px-4 px-4 pb-1
                           sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-4 [scrollbar-width:none]">
                    <li v-for="rayon in rayons" :key="rayon.id" class="w-[78%] shrink-0 snap-start sm:w-auto">
                        <RayonCard :rayon="rayon" />
                    </li>
                </ul>
            </section>

            <!-- 3. Rangées de produits par rayon -->
            <ProductRow v-for="row in firstRows" :key="row.id" :row="row" />

            <!-- 4. La rentrée : la liste de l'école sur une page de cahier -->
            <section aria-labelledby="rentree-title" class="grid gap-6 rounded-3xl bg-white p-5 md:p-8 lg:grid-cols-2 lg:gap-12">
                <div class="min-w-0 lg:pt-2">
                    <h2 id="rentree-title" class="text-[26px] font-extrabold leading-tight tracking-tight text-slate-900 md:text-[36px]">
                        La liste de l'école, déjà prête.
                    </h2>
                    <p class="mt-3 max-w-[46ch] text-base text-slate-600 md:text-lg">
                        Choisissez l'école et la classe. Vous retirez ce que l'enfant a déjà, on prépare le reste.
                    </p>
                    <div class="mt-5 max-w-[52ch]">
                        <PhotoListCta :whatsapp-number="whatsappNumber" />
                    </div>
                </div>
                <div class="seyes-sheet min-w-0 rounded-2xl border border-slate-300">
                    <SchoolListFinder v-if="directory.length" :directory="directory" />
                    <p v-else class="font-semibold text-slate-800">Les listes des écoles seront bientôt en ligne.</p>
                </div>
            </section>

            <ProductRow v-for="row in otherRows" :key="row.id" :row="row" />
        </div>
    </div>
</template>
