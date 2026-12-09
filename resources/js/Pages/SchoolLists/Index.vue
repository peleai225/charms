<script setup>
import FrontLayout from '@/Layouts/FrontLayout.vue'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import SchoolListItems from '@/Components/SchoolList/SchoolListItems.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'
import { Head } from '@inertiajs/vue3'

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

        <div class="mx-auto max-w-5xl px-4 py-8 md:py-10">
            <h1 class="text-[28px] font-extrabold leading-tight tracking-tight text-slate-900 md:text-[40px]">Listes scolaires</h1>
            <p class="mt-2 max-w-[60ch] text-base text-slate-600">
                Choisissez l'école et la classe : la liste s'affiche avec les prix. Décochez ce que l'enfant a déjà, puis commandez le reste.
            </p>

            <div class="mt-6 grid gap-8" :class="list ? 'lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start' : ''">
                <div class="seyes-sheet rounded-2xl border border-slate-300" :class="!list && 'max-w-xl'">
                    <SchoolListFinder v-if="directory.length" :directory="directory" :selected-id="list?.id ?? null" />
                    <p v-else class="font-semibold text-slate-800">Les listes des écoles seront bientôt en ligne.</p>
                </div>

                <SchoolListItems v-if="list" :list="list" />
            </div>

            <div class="mt-8">
                <PhotoListCta :whatsapp-number="whatsapp_number" />
            </div>
        </div>
    </FrontLayout>
</template>
