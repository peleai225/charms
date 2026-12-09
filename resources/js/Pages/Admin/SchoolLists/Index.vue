<script setup>
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    lists: Object,
    filters: Object,
})

const search = ref(props.filters?.search ?? '')
let debounce = null
watch(search, () => {
    clearTimeout(debounce)
    debounce = setTimeout(() => {
        router.get(route('admin.school-lists.index'), { search: search.value || undefined }, { preserveState: true, replace: true })
    }, 300)
})

function destroy(list) {
    if (!confirm(`Supprimer la liste « ${list.school} — ${list.class_name} » ?`)) return
    router.delete(route('admin.school-lists.destroy', list.id), { preserveScroll: true })
}
</script>

<template>
    <div class="p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-900">Listes scolaires</h1>
                <p class="text-[13px] text-gray-500 mt-0.5">Une liste par classe. Les parents la retrouvent sur la boutique et commandent tout en une fois.</p>
            </div>
            <a :href="route('admin.school-lists.create')"
                class="h-9 px-4 inline-flex items-center gap-2 bg-blue-600 text-white text-[13px] font-semibold rounded-lg hover:bg-blue-700 transition">
                + Nouvelle liste
            </a>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100">
                <input v-model="search" type="text" placeholder="École ou classe…"
                    class="w-full sm:max-w-sm px-3 h-9 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div v-if="!lists.data.length" class="px-6 py-14 text-center">
                <p class="text-sm font-semibold text-gray-900">Aucune liste pour le moment</p>
                <p class="text-[13px] text-gray-500 mt-1">Saisissez la première liste reçue d'une école.</p>
                <a :href="route('admin.school-lists.create')" class="mt-4 inline-flex h-9 px-4 items-center bg-blue-600 text-white text-[13px] font-semibold rounded-lg hover:bg-blue-700">Créer une liste</a>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 bg-gray-50 text-[11px] font-semibold text-gray-500 uppercase tracking-wide">
                            <th class="px-4 py-2.5 text-left">École</th>
                            <th class="px-4 py-2.5 text-left">Classe</th>
                            <th class="px-4 py-2.5 text-left">Année</th>
                            <th class="px-4 py-2.5 text-right">Articles</th>
                            <th class="px-4 py-2.5 text-left">Statut</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        <tr v-for="list in lists.data" :key="list.id" class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-900">{{ list.school }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ list.class_name }}</td>
                            <td class="px-4 py-3 text-gray-500">{{ list.school_year || '—' }}</td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ list.items_count }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold"
                                    :class="list.is_active ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-500'">
                                    {{ list.is_active ? 'Publiée' : 'Masquée' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <a :href="route('admin.school-lists.edit', list.id)" class="text-[13px] font-medium text-blue-600 hover:underline">Modifier</a>
                                <button @click="destroy(list)" class="ml-3 text-[13px] font-medium text-red-600 hover:underline">Supprimer</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="lists.last_page > 1" class="px-4 py-3 border-t border-gray-100 flex gap-1 flex-wrap">
                <template v-for="link in lists.links" :key="link.label">
                    <a v-if="link.url" :href="link.url" v-html="link.label"
                        class="px-3 h-8 inline-flex items-center rounded-md text-[13px]"
                        :class="link.active ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100'"></a>
                </template>
            </div>
        </div>
    </div>
</template>
