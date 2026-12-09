<script setup>
import FrontLayout from '@/Layouts/FrontLayout.vue'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import SchoolListItems from '@/Components/SchoolList/SchoolListItems.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'
import { Head } from '@inertiajs/vue3'
import { ClipboardList } from 'lucide-vue-next'

defineProps({
    directory: { type: Array, default: () => [] },
    list: { type: Object, default: null },
    whatsapp_number: { type: String, default: null },
})
</script>

<template>
    <FrontLayout title="Listes scolaires">
        <Head>
            <title>{{ list ? `Liste ${list.class_name} — ${list.school}` : 'Listes scolaires' }}</title>
            <meta name="description" content="Retrouvez la liste de fournitures de votre enfant par école et par classe, et commandez tout en une fois." />
        </Head>

        <section class="border-b border-slate-200 bg-white">
            <div class="mx-auto max-w-5xl px-4 py-8 md:py-10">
                <h1 class="text-2xl font-bold text-slate-900 md:text-[32px] md:leading-tight">Listes scolaires</h1>
                <p class="mt-2 max-w-2xl text-base text-slate-600">
                    Choisissez l'école et la classe : la liste s'affiche avec les prix. Décochez ce que votre enfant a déjà, puis commandez le reste en une fois.
                </p>
                <div v-if="directory.length" class="mt-6">
                    <SchoolListFinder :directory="directory" :selected-id="list?.id ?? null" />
                </div>
            </div>
        </section>

        <div class="mx-auto max-w-5xl space-y-8 px-4 py-8">
            <SchoolListItems v-if="list" :list="list" />

            <!-- Aucune liste publiée : on n'affiche pas de faux contenu, on oriente vers WhatsApp -->
            <div v-else-if="!directory.length" class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                <ClipboardList class="mx-auto h-10 w-10 text-slate-400" />
                <h2 class="mt-3 text-xl font-semibold text-slate-900">Les listes de la rentrée arrivent bientôt</h2>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-600">En attendant, envoyez-nous la photo de la liste : nous préparons la commande pour vous.</p>
            </div>

            <PhotoListCta :whatsapp-number="whatsapp_number" />
        </div>
    </FrontLayout>
</template>
