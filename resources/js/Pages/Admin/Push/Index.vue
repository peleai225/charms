<script setup>
import { computed } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'

const props = defineProps({
    subscribers: Number,
    customers: Number,
})

const form = useForm({ title: '', body: '', url: '' })
const shopName = computed(() => usePage().props.settings?.site_name || 'Votre boutique')

function send() {
    if (!confirm(`Envoyer cette notification sur ${props.subscribers} appareil(s) ? L'envoi ne peut pas être annulé.`)) return
    form.post(route('admin.push.send'), { preserveScroll: true, onSuccess: () => form.reset() })
}
</script>

<template>
    <div class="p-6 max-w-4xl space-y-5">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Notifications sur téléphone</h1>
            <p class="text-[13px] text-gray-500 mt-0.5">
                {{ subscribers }} appareil(s) abonné(s), dont {{ customers }} client(s) identifié(s).
                Les clients reçoivent aussi automatiquement le suivi de leurs commandes.
            </p>
        </div>

        <div v-if="!subscribers" class="bg-white rounded-xl border border-gray-200 px-6 py-10 text-center">
            <p class="text-sm font-semibold text-gray-900">Aucun appareil abonné pour le moment</p>
            <p class="text-[13px] text-gray-500 mt-1 max-w-md mx-auto">
                Les clients activent les notifications après une commande ou depuis leur espace client.
                Revenez ici quand les premiers abonnés seront là.
            </p>
        </div>

        <form v-else @submit.prevent="send" class="grid gap-5 md:grid-cols-[1fr_300px]">
            <div class="bg-white rounded-xl border border-gray-200 p-5 space-y-4">
                <label class="block">
                    <span class="block text-[13px] font-medium text-gray-700 mb-1">Titre ({{ form.title.length }}/60)</span>
                    <input v-model="form.title" maxlength="60" type="text" placeholder="Les listes de la rentrée sont en ligne"
                        class="w-full h-9 px-3 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <span v-if="form.errors.title" class="text-xs text-red-600">{{ form.errors.title }}</span>
                </label>
                <label class="block">
                    <span class="block text-[13px] font-medium text-gray-700 mb-1">Message ({{ form.body.length }}/160)</span>
                    <textarea v-model="form.body" maxlength="160" rows="3" placeholder="Trouvez la liste de votre enfant et commandez tout en une fois."
                        class="w-full px-3 py-2 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                    <span v-if="form.errors.body" class="text-xs text-red-600">{{ form.errors.body }}</span>
                </label>
                <label class="block">
                    <span class="block text-[13px] font-medium text-gray-700 mb-1">Page ouverte au toucher</span>
                    <input v-model="form.url" type="text" placeholder="/listes-scolaires (vide = accueil)"
                        class="w-full h-9 px-3 text-[13px] border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <span v-if="form.errors.url" class="text-xs text-red-600">{{ form.errors.url }}</span>
                </label>
                <button type="submit" :disabled="form.processing || !form.title || !form.body"
                    class="h-9 px-5 bg-blue-600 text-white text-[13px] font-semibold rounded-lg hover:bg-blue-700 disabled:opacity-50">
                    {{ form.processing ? 'Envoi…' : `Envoyer sur ${subscribers} appareil(s)` }}
                </button>
            </div>

            <!-- Aperçu approximatif, tel que le client le verra sur son téléphone -->
            <div>
                <p class="text-[12px] font-medium text-gray-500 mb-2">Aperçu</p>
                <div class="rounded-2xl bg-gray-100 p-3">
                    <div class="rounded-xl bg-white p-3 shadow-sm">
                        <p class="text-[11px] text-gray-500">{{ shopName }}</p>
                        <p class="text-[13px] font-semibold text-gray-900 break-words">{{ form.title || 'Titre de la notification' }}</p>
                        <p class="text-[13px] text-gray-700 break-words">{{ form.body || 'Votre message apparaîtra ici.' }}</p>
                    </div>
                </div>
            </div>
        </form>
    </div>
</template>
