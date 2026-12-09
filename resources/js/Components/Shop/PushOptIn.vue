<script setup>
import { ref } from 'vue'
import { usePwa } from '@/Composables/usePwa'

// Proposé au bon moment (après une commande, dans l'espace client), jamais au chargement :
// les navigateurs bloquent les demandes de notification non sollicitées.
defineProps({
    text: { type: String, default: 'Recevez une notification quand votre commande est confirmée, expédiée ou livrée.' },
})

const { pushState, pushAvailable, subscribePush, needsIosHelp } = usePwa()
const status = ref('idle') // idle | loading | done | error

async function enable() {
    status.value = 'loading'
    try {
        status.value = (await subscribePush()) ? 'done' : 'error'
    } catch {
        status.value = 'error'
    }
}
</script>

<template>
    <div v-if="pushAvailable && pushState !== 'denied'" class="rounded-md border border-slate-300 bg-white p-4">
        <p v-if="pushState === 'granted' || status === 'done'" class="text-sm font-medium text-success-700" role="status">
            Notifications activées sur cet appareil.
        </p>
        <template v-else>
            <p class="text-sm text-slate-700">{{ text }}</p>
            <button type="button" @click="enable" :disabled="status === 'loading'"
                class="mt-3 h-11 rounded-md bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-60">
                {{ status === 'loading' ? 'Activation…' : 'Activer les notifications' }}
            </button>
            <p v-if="status === 'error'" class="mt-2 text-sm text-danger-600" role="alert">
                L'activation n'a pas abouti. Vérifiez que les notifications sont autorisées pour ce site dans les réglages du navigateur.
            </p>
        </template>
    </div>
    <p v-else-if="needsIosHelp" class="text-sm text-slate-600">
        Sur iPhone, ajoutez d'abord la boutique à l'écran d'accueil pour recevoir le suivi de commande par notification.
    </p>
</template>
