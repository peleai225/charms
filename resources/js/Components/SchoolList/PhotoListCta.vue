<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

// Repli quand l'école n'est pas en ligne : une phrase et un lien, pas un encart de plus.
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
    <p v-if="url" class="text-base text-slate-700">
        L'école n'est pas encore en ligne ?
        <a :href="url" target="_blank" rel="noopener"
            class="font-semibold text-slate-900 underline decoration-2 underline-offset-4 hover:text-primary-700">Envoyez la photo de la liste sur WhatsApp</a>,
        on vous répond avec le total.
    </p>
</template>
