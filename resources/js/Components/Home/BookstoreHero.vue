<script setup>
import { Link } from '@inertiajs/vue3'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'
import CategoryIcon from '@/Components/Storefront/CategoryIcon.vue'

// Accueil « librairie » : on part du besoin du client (la liste de l'enfant),
// puis tous les rayons, même ceux qui n'ont pas encore de produits en ligne.
defineProps({
    directory: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    banner: { type: Object, default: null },
    whatsappNumber: { type: String, default: null },
})
</script>

<template>
    <section class="border-b border-slate-200 bg-white">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-8 md:py-12 lg:grid-cols-[1.2fr_1fr] lg:items-center">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-primary-700">Listes scolaires</p>
                <h1 class="mt-2 text-[28px] font-bold leading-tight text-slate-900 md:text-[40px]">
                    La liste de votre enfant, prête en un clic.
                </h1>
                <p class="mt-3 max-w-xl text-base text-slate-600">
                    Choisissez l'école et la classe, décochez ce que vous avez déjà, commandez le reste.
                </p>

                <div v-if="directory.length" class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <SchoolListFinder :directory="directory" compact />
                </div>
                <div class="mt-4">
                    <PhotoListCta :whatsapp-number="whatsappNumber" />
                </div>
            </div>

            <!-- Visuel géré dans l'admin (bannière « hero ») ; rien d'inventé s'il n'y en a pas -->
            <component :is="banner.link ? 'a' : 'div'" v-if="banner?.image" :href="banner.link || undefined"
                class="block overflow-hidden rounded-xl border border-slate-200">
                <img :src="banner.image" :alt="banner.title || ''" class="aspect-[4/3] w-full object-cover" fetchpriority="high" />
            </component>
        </div>

        <!-- Les rayons de la librairie et leurs sous-catégories (gérés dans l'admin, ordre compris) -->
        <div v-if="categories.length" class="mx-auto max-w-7xl px-4 pb-10">
            <h2 class="mb-4 text-2xl font-bold text-slate-900">Nos rayons</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="cat in categories" :key="cat.id" class="rounded-xl border border-slate-200 p-4 transition-colors hover:border-primary-600">
                    <Link :href="`/categorie/${cat.slug}`" class="group flex items-center gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-700">
                            <CategoryIcon :icon="cat.icon" class="h-5 w-5" />
                        </span>
                        <span class="font-semibold text-slate-900 group-hover:text-primary-700">{{ cat.name }}</span>
                    </Link>
                    <ul v-if="cat.children?.length" class="mt-3 flex flex-wrap gap-1.5">
                        <li v-for="child in cat.children" :key="child.id">
                            <Link :href="`/categorie/${child.slug}`"
                                class="inline-flex min-h-[32px] items-center rounded-full bg-slate-100 px-3 text-[13px] text-slate-700 hover:bg-primary-50 hover:text-primary-700">
                                {{ child.name }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>
</template>
