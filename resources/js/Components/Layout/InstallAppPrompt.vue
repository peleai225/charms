<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePwa } from '@/Composables/usePwa'
import { Share, X } from 'lucide-vue-next'

// Invitation à installer l'application : discrète, après 2 pages vues,
// jamais pendant le panier ou le paiement, et pas plus d'une fois tous les 14 jours si refusée.
const STORE_KEY = 'pwa_prompt'
const page = usePage()
const { canInstall, needsIosHelp, install } = usePwa()

const pagesSeen = ref(0)
const dismissed = ref(false)
const showIosSteps = ref(false)
// Ne pas empiler avec le bandeau cookies : on attend que le visiteur ait fait son choix
const consentPending = ref(false)
const checkConsent = () => { consentPending.value = !!page.props.settings?.has_trackers && !document.cookie.includes('cookie_consent=') }

const siteName = computed(() => page.props.settings?.site_name || 'la boutique')
const blocked = computed(() => /^\/(panier|commander|checkout|connexion|inscription)/.test(page.url))
const visible = computed(() => !consentPending.value && !dismissed.value && !blocked.value && pagesSeen.value >= 2 && (canInstall.value || needsIosHelp.value))

function read() {
    try { return JSON.parse(localStorage.getItem(STORE_KEY) || '{}') } catch { return {} }
}
function write(value) {
    try { localStorage.setItem(STORE_KEY, JSON.stringify(value)) } catch { /* navigation privée */ }
}

onMounted(() => {
    const saved = read()
    dismissed.value = !!saved.until && saved.until > Date.now()
    pagesSeen.value = (saved.seen || 0) + 1
    write({ ...saved, seen: pagesSeen.value })
    // Le layout est recréé à chaque page : ce montage compte donc une page vue
    checkConsent()
    window.addEventListener('cookie-consent-saved', checkConsent)
})
onBeforeUnmount(() => window.removeEventListener('cookie-consent-saved', checkConsent))

function later() {
    dismissed.value = true
    write({ ...read(), until: Date.now() + 14 * 24 * 3600 * 1000 })
}

async function installNow() {
    if (needsIosHelp.value && !canInstall.value) {
        showIosSteps.value = true
        return
    }
    const accepted = await install()
    if (!accepted) later()
}
</script>

<template>
    <div v-if="visible" role="dialog" aria-labelledby="pwa-title"
        class="fixed inset-x-3 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-[60] rounded-md border border-slate-300 bg-white p-4 shadow-lg lg:inset-x-auto lg:right-6 lg:bottom-6 lg:w-[380px]">
        <button type="button" @click="later" aria-label="Fermer"
            class="absolute right-1 top-1 flex h-11 w-11 items-center justify-center text-slate-500 hover:text-slate-900">
            <X class="h-5 w-5" />
        </button>

        <template v-if="!showIosSteps">
            <p id="pwa-title" class="pr-8 font-bold text-slate-900">Installer {{ siteName }} sur votre téléphone</p>
            <p class="mt-1 text-sm text-slate-600">Ouverture directe depuis l'écran d'accueil, et le suivi de vos commandes par notification.</p>
            <div class="mt-3 flex gap-2">
                <button type="button" @click="installNow"
                    class="h-11 flex-1 rounded-md bg-primary-600 px-4 text-sm font-semibold text-primary-contrast hover:bg-primary-700">
                    Installer
                </button>
                <button type="button" @click="later" class="h-11 rounded-md px-4 text-sm font-medium text-slate-700 hover:bg-slate-100">
                    Plus tard
                </button>
            </div>
        </template>

        <template v-else>
            <p id="pwa-title" class="pr-8 font-bold text-slate-900">Sur iPhone, deux gestes</p>
            <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-slate-700">
                <li>Touchez <Share class="inline h-4 w-4 align-text-bottom" aria-label="Partager" /> en bas de Safari.</li>
                <li>Choisissez « Sur l'écran d'accueil », puis « Ajouter ».</li>
            </ol>
            <button type="button" @click="later" class="mt-3 h-11 w-full rounded-md border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Compris
            </button>
        </template>
    </div>
</template>
