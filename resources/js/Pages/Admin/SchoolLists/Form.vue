<script setup>
import { ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'

const props = defineProps({
    list: { type: Object, default: null },
    schools: { type: Array, default: () => [] },
})

const form = useForm({
    school: props.list?.school ?? '',
    class_name: props.list?.class_name ?? '',
    school_year: props.list?.school_year ?? '',
    notes: props.list?.notes ?? '',
    is_active: props.list?.is_active ?? true,
    items: props.list?.items ?? [],
})

// ── Recherche d'articles (nom, référence, ISBN, auteur) ─────────────────────
const query = ref('')
const results = ref([])
const searching = ref(false)
let timer = null

watch(query, (q) => {
    clearTimeout(timer)
    if (q.trim().length < 2) { results.value = []; return }
    timer = setTimeout(async () => {
        searching.value = true
        try {
            const { data } = await axios.get(route('admin.school-lists.products'), { params: { q } })
            results.value = data.products
        } finally {
            searching.value = false
        }
    }, 250)
})

function addProduct(product) {
    const existing = form.items.find(i => i.id === product.id)
    if (existing) existing.quantity++
    else form.items.push({ ...product, quantity: 1 })
    query.value = ''
    results.value = []
}

function removeItem(index) {
    form.items.splice(index, 1)
}

function move(index, step) {
    const target = index + step
    if (target < 0 || target >= form.items.length) return
    const [item] = form.items.splice(index, 1)
    form.items.splice(target, 0, item)
}

const fmt = (n) => new Intl.NumberFormat('fr-FR').format(n) + ' F CFA'
const total = () => form.items.reduce((s, i) => s + i.price * i.quantity, 0)

function submit() {
    const payload = (data) => ({ ...data, items: data.items.map(i => ({ id: i.id, quantity: i.quantity })) })
    if (props.list) form.transform(payload).put(route('admin.school-lists.update', props.list.id), { preserveScroll: true })
    else form.transform(payload).post(route('admin.school-lists.store'))
}
</script>

<template>
    <form @submit.prevent="submit" class="p-6 space-y-5 max-w-5xl">
        <div class="flex items-center justify-between gap-3">
            <div>
                <a :href="route('admin.school-lists.index')" class="text-[13px] text-gray-500 hover:text-gray-700">← Listes scolaires</a>
                <h1 class="text-xl font-bold text-gray-900 mt-1">{{ list ? `${list.school} — ${list.class_name}` : 'Nouvelle liste' }}</h1>
            </div>
            <button type="submit" :disabled="form.processing"
                class="h-9 px-5 bg-blue-600 text-white text-[13px] font-semibold rounded-lg hover:bg-blue-700 disabled:opacity-50">
                {{ form.processing ? 'Enregistrement…' : 'Enregistrer' }}
            </button>
        </div>

        <!-- Identité de la liste -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 grid gap-4 sm:grid-cols-3">
            <label class="block sm:col-span-1">
                <span class="block text-[13px] font-medium text-gray-700 mb-1">École *</span>
                <input v-model="form.school" list="schools" type="text" class="w-full h-9 px-3 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                <datalist id="schools"><option v-for="s in schools" :key="s" :value="s" /></datalist>
                <span v-if="form.errors.school" class="text-xs text-red-600">{{ form.errors.school }}</span>
            </label>
            <label class="block">
                <span class="block text-[13px] font-medium text-gray-700 mb-1">Classe *</span>
                <input v-model="form.class_name" type="text" placeholder="CP1, 6e, Tle D…" class="w-full h-9 px-3 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                <span v-if="form.errors.class_name" class="text-xs text-red-600">{{ form.errors.class_name }}</span>
            </label>
            <label class="block">
                <span class="block text-[13px] font-medium text-gray-700 mb-1">Année scolaire</span>
                <input v-model="form.school_year" type="text" placeholder="2026-2027" class="w-full h-9 px-3 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </label>
            <label class="block sm:col-span-3">
                <span class="block text-[13px] font-medium text-gray-700 mb-1">Remarques pour les parents</span>
                <textarea v-model="form.notes" rows="2" placeholder="Ex. : couvrir les cahiers en bleu, prévoir une blouse…" class="w-full px-3 py-2 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </label>
            <label class="inline-flex items-center gap-2 text-[13px] text-gray-700">
                <input v-model="form.is_active" type="checkbox" class="rounded border-gray-300 text-blue-600">
                Publiée sur la boutique
            </label>
        </div>

        <!-- Articles -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="p-4 border-b border-gray-100 relative">
                <input v-model="query" type="text" placeholder="Ajouter un article : nom, référence, ISBN ou auteur…"
                    class="w-full h-10 px-3 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                <div v-if="query.trim().length >= 2" class="absolute left-4 right-4 top-full -mt-2 z-10 bg-white border border-gray-200 rounded-lg shadow-lg max-h-80 overflow-y-auto">
                    <p v-if="searching" class="px-3 py-2 text-[13px] text-gray-500">Recherche…</p>
                    <p v-else-if="!results.length" class="px-3 py-2 text-[13px] text-gray-500">Aucun article actif trouvé.</p>
                    <button v-for="p in results" :key="p.id" type="button" @click="addProduct(p)"
                        class="w-full flex items-center gap-3 px-3 py-2 text-left hover:bg-gray-50">
                        <img v-if="p.image" :src="p.image" class="w-8 h-8 rounded object-cover" alt="">
                        <span class="flex-1 min-w-0">
                            <span class="block text-[13px] text-gray-900 truncate">{{ p.name }}</span>
                            <span class="block text-[11px] text-gray-500 truncate">{{ p.author || p.sku }} · stock {{ p.stock }}</span>
                        </span>
                        <span class="text-[13px] font-medium text-gray-700">{{ fmt(p.price) }}</span>
                    </button>
                </div>
            </div>

            <p v-if="!form.items.length" class="px-5 py-10 text-center text-[13px] text-gray-500">Aucun article. Recherchez ci-dessus pour composer la liste.</p>
            <span v-if="form.errors.items" class="block px-5 pb-2 text-xs text-red-600">{{ form.errors.items }}</span>

            <ul v-if="form.items.length" class="divide-y divide-gray-50">
                <li v-for="(item, i) in form.items" :key="item.id" class="flex items-center gap-3 px-4 py-2.5">
                    <div class="flex flex-col">
                        <button type="button" @click="move(i, -1)" :disabled="i === 0" class="text-gray-400 hover:text-gray-700 disabled:opacity-30 text-xs leading-none" aria-label="Monter">▲</button>
                        <button type="button" @click="move(i, 1)" :disabled="i === form.items.length - 1" class="text-gray-400 hover:text-gray-700 disabled:opacity-30 text-xs leading-none" aria-label="Descendre">▼</button>
                    </div>
                    <span class="flex-1 min-w-0">
                        <span class="block text-[13px] text-gray-900 truncate">{{ item.name }}</span>
                        <span class="block text-[11px]" :class="item.stock < item.quantity ? 'text-amber-600' : 'text-gray-500'">
                            {{ fmt(item.price) }} · stock {{ item.stock }}
                        </span>
                    </span>
                    <input v-model.number="item.quantity" type="number" min="1" max="99" aria-label="Quantité"
                        class="w-16 h-8 px-2 text-[13px] border border-gray-200 rounded-lg text-right">
                    <span class="w-28 text-right text-[13px] font-medium text-gray-900">{{ fmt(item.price * item.quantity) }}</span>
                    <button type="button" @click="removeItem(i)" class="text-[13px] text-red-600 hover:underline">Retirer</button>
                </li>
            </ul>

            <div v-if="form.items.length" class="px-4 py-3 border-t border-gray-100 flex justify-end text-[13px] text-gray-600">
                Total de la liste : <span class="ml-2 font-bold text-gray-900">{{ fmt(total()) }}</span>
            </div>
        </div>
    </form>
</template>
