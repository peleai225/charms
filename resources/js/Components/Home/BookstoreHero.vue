<script setup>
import { Link } from '@inertiajs/vue3'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'

// Accueil « librairie » : la liste de l'enfant sur une page de cahier Seyès,
// puis l'index des rayons, comme le plan affiché à l'entrée d'un magasin.
defineProps({
    directory: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    banner: { type: Object, default: null },
    whatsappNumber: { type: String, default: null },
})
</script>

<template>
    <section class="bg-white">
        <!-- Le titre à gauche, la page de cahier à droite : c'est elle, le visuel de la librairie -->
        <div class="mx-auto grid max-w-7xl gap-8 px-4 pt-8 pb-12 md:pt-14 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:gap-16">
            <div class="min-w-0 lg:pt-6">
                <h1 class="max-w-[14ch] text-[34px] font-extrabold leading-[1.05] tracking-tight text-slate-900 md:text-[52px]">
                    La liste de l'école, déjà prête.
                </h1>
                <p class="mt-5 max-w-[46ch] text-lg text-slate-600">
                    Choisissez l'école et la classe. Vous retirez ce que l'enfant a déjà, on prépare le reste.
                </p>
                <div class="mt-6 max-w-[52ch]">
                    <PhotoListCta :whatsapp-number="whatsappNumber" />
                </div>
            </div>

            <div class="seyes-sheet min-w-0 rounded-sm border border-slate-300 shadow-[0_1px_0_#cbd5e1,0_3px_0_-1px_#fff,0_4px_0_-1px_#cbd5e1]">
                <SchoolListFinder v-if="directory.length" :directory="directory" />
                <p v-else class="font-semibold text-slate-800">Les listes des écoles seront bientôt en ligne.</p>
            </div>
        </div>

        <!-- Visuel géré dans l'admin (bannière « Slider principal »), en pleine largeur ; rien d'inventé s'il n'y en a pas -->
        <div v-if="banner?.image" class="mx-auto max-w-7xl px-4 pb-12">
            <component :is="banner.link ? 'a' : 'div'" :href="banner.link || undefined" class="block overflow-hidden rounded-sm">
                <img :src="banner.image" :alt="banner.title || ''" class="aspect-[16/9] w-full object-cover md:aspect-[3/1]" fetchpriority="high" />
            </component>
        </div>

        <!-- Index des rayons : tous, même sans produits encore en ligne -->
        <nav v-if="categories.length" aria-labelledby="rayons-title" class="mx-auto max-w-7xl px-4 pb-14">
            <h2 id="rayons-title" class="text-2xl font-bold text-slate-900">Les rayons</h2>
            <div class="mt-6 grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="cat in categories" :key="cat.id" class="border-t-2 border-slate-900 pt-3">
                    <Link :href="`/categorie/${cat.slug}`" class="text-lg font-bold text-slate-900 hover:text-primary-700 hover:underline underline-offset-4">
                        {{ cat.name }}
                    </Link>
                    <ul v-if="cat.children?.length" class="mt-2">
                        <li v-for="child in cat.children" :key="child.id">
                            <Link :href="`/categorie/${child.slug}`"
                                class="block py-1.5 text-[15px] text-slate-600 hover:text-primary-700 hover:underline underline-offset-4">
                                {{ child.name }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    </section>
</template>
