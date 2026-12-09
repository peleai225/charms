<script setup>
import { Link } from '@inertiajs/vue3'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'
import { BookOpen, Briefcase, GraduationCap } from 'lucide-vue-next'

// Accueil « librairie » : on part du besoin du client (la liste de l'enfant,
// le bureau, la lecture) au lieu du menu de catégories des boutiques généralistes.
defineProps({
    directory: { type: Array, default: () => [] },
    banner: { type: Object, default: null },
    whatsappNumber: { type: String, default: null },
})

const paths = [
    { icon: GraduationCap, title: 'Rentrée & fournitures', text: 'Cahiers, manuels, cartables : par école et par classe.', href: '/listes-scolaires' },
    { icon: Briefcase, title: 'Bureau & entreprise', text: 'Papeterie, classement, consommables pour vos équipes.', href: '/boutique' },
    { icon: BookOpen, title: 'Livres & lecture', text: 'Romans, essais, jeunesse : cherchez par titre, auteur ou ISBN.', href: '/boutique' },
]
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

        <!-- Trois portes d'entrée selon le profil du client -->
        <div class="mx-auto grid max-w-7xl gap-3 px-4 pb-8 sm:grid-cols-3">
            <Link v-for="p in paths" :key="p.title" :href="p.href"
                class="group flex items-start gap-3 rounded-xl border border-slate-200 p-4 transition-colors hover:border-primary-600">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-700">
                    <component :is="p.icon" class="h-5 w-5" />
                </span>
                <span>
                    <span class="block font-semibold text-slate-900 group-hover:text-primary-700">{{ p.title }}</span>
                    <span class="block text-sm text-slate-600">{{ p.text }}</span>
                </span>
            </Link>
        </div>
    </section>
</template>
