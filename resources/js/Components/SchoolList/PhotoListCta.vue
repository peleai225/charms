<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { Camera } from 'lucide-vue-next'

const props = defineProps({
    whatsappNumber: { type: String, default: null },
})

const settings = computed(() => usePage().props.settings ?? {})
const url = computed(() => {
    if (!props.whatsappNumber || settings.value.whatsapp_order_enabled === '0') return null
    const text = `Bonjour ${settings.value.site_name ?? ''}, voici la liste scolaire de mon enfant. Pouvez-vous préparer la commande ?`
    return `https://wa.me/${props.whatsappNumber}?text=${encodeURIComponent(text)}`
})
</script>

<template>
    <div v-if="url" class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-success-50 text-success-700">
                <Camera class="h-5 w-5" />
            </span>
            <div>
                <p class="font-semibold text-slate-900">Votre école n'est pas dans la liste ?</p>
                <p class="text-sm text-slate-600">Envoyez la photo de la liste sur WhatsApp. Nous vous répondons avec le total et préparons la commande.</p>
            </div>
        </div>
        <a :href="url" target="_blank" rel="noopener"
            class="inline-flex h-11 shrink-0 items-center justify-center rounded-lg border-2 border-slate-900 px-5 text-sm font-semibold text-slate-900 transition-colors hover:bg-slate-900 hover:text-white">
            Envoyer la photo
        </a>
    </div>
</template>
