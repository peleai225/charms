<script setup>
import { reactive, computed } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import { useHelpers } from '@/Composables/useHelpers'
import { ShoppingCart, ImageOff } from 'lucide-vue-next'

const props = defineProps({
    list: { type: Object, required: true },
})

const { formatPrice } = useHelpers()

// Ce que le parent garde : tout ce qui est disponible est coché au départ
const lines = reactive(props.list.items.map(i => ({ ...i, checked: i.available, qty: i.quantity })))
const state = reactive({ sending: false })

const chosen = computed(() => lines.filter(l => l.checked && l.available))
const total = computed(() => chosen.value.reduce((sum, l) => sum + l.price * l.qty, 0))
const allChecked = computed(() => lines.filter(l => l.available).every(l => l.checked))

function toggleAll() {
    const value = !allChecked.value
    lines.forEach(l => { if (l.available) l.checked = value })
}

function addToCart() {
    if (!chosen.value.length) return
    router.post(`/panier/liste/${props.list.id}`, {
        items: chosen.value.map(l => ({ product_id: l.product_id, quantity: l.qty })),
    }, {
        onStart: () => (state.sending = true),
        onFinish: () => (state.sending = false),
    })
}
</script>

<template>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <header class="flex flex-col gap-2 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium text-slate-500">{{ list.school }}<span v-if="list.school_year"> · {{ list.school_year }}</span></p>
                <h2 class="text-xl font-bold text-slate-900">Classe de {{ list.class_name }}</h2>
            </div>
            <button v-if="lines.some(l => l.available)" type="button" @click="toggleAll"
                class="h-11 self-start text-sm font-medium text-primary-700 hover:underline sm:self-auto">
                {{ allChecked ? 'Tout décocher' : 'Tout cocher' }}
            </button>
        </header>

        <p v-if="list.notes" class="border-b border-slate-100 bg-slate-50 px-5 py-3 text-sm text-slate-700 whitespace-pre-line">{{ list.notes }}</p>

        <div v-if="!lines.length" class="px-5 py-10 text-center text-sm text-slate-600">
            Cette liste est en cours de préparation. Envoyez-nous la photo de la liste en attendant.
        </div>

        <ul v-else class="divide-y divide-slate-100">
            <li v-for="line in lines" :key="line.product_id" class="flex items-center gap-3 px-5 py-3"
                :class="!line.available && 'bg-slate-50'">
                <input type="checkbox" v-model="line.checked" :disabled="!line.available"
                    :aria-label="`Prendre ${line.name}`"
                    class="h-5 w-5 shrink-0 rounded border-slate-300 text-primary-600 focus:ring-primary-600 disabled:opacity-40" />
                <div class="h-14 w-14 shrink-0 overflow-hidden rounded-md border border-slate-200 bg-slate-50">
                    <img v-if="line.primary_image" :src="`/storage/${line.primary_image}`" :alt="line.name" class="h-full w-full object-cover" loading="lazy" />
                    <ImageOff v-else class="m-auto mt-4 h-5 w-5 text-slate-300" />
                </div>
                <div class="min-w-0 flex-1">
                    <Link :href="`/produit/${line.slug}`" class="line-clamp-2 text-sm font-medium text-slate-900 hover:text-primary-700">{{ line.name }}</Link>
                    <p v-if="line.author" class="truncate text-xs text-slate-500">{{ line.author }}</p>
                    <p v-if="line.has_variants" class="text-xs font-medium text-warning-700">À choisir sur la fiche (taille, couleur…)</p>
                    <p v-else-if="!line.available" class="text-xs font-medium text-danger-600">Épuisé pour le moment</p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="text-sm font-semibold text-slate-900">{{ formatPrice(line.price * line.qty) }}</p>
                    <label v-if="line.available" class="mt-1 inline-flex items-center gap-1 text-xs text-slate-500">
                        Qté
                        <select v-model.number="line.qty" class="h-9 rounded-md border border-slate-300 bg-white px-1.5 text-sm text-slate-900">
                            <option v-for="n in line.quantity" :key="n" :value="n">{{ n }}</option>
                        </select>
                    </label>
                </div>
            </li>
        </ul>

        <footer v-if="lines.length" class="sticky bottom-16 flex flex-col gap-3 border-t border-slate-200 bg-white px-5 py-4 sm:static sm:flex-row sm:items-center sm:justify-between md:bottom-0">
            <p class="text-sm text-slate-600">
                {{ chosen.length }} article(s) ·
                <span class="text-lg font-bold text-slate-900">{{ formatPrice(total) }}</span>
            </p>
            <button type="button" @click="addToCart" :disabled="!chosen.length || state.sending"
                class="inline-flex h-12 items-center justify-center gap-2 rounded-lg bg-primary-600 px-6 text-base font-semibold text-primary-contrast transition-colors hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50">
                <ShoppingCart class="h-5 w-5" />
                {{ state.sending ? 'Ajout en cours…' : 'Tout ajouter au panier' }}
            </button>
        </footer>
    </section>
</template>
