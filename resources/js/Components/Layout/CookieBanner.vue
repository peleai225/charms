<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { usePage } from '@inertiajs/vue3'

// Consentement aux cookies (loi ivoirienne 2013-450, ARTCI) : rien n'est chargé avant le choix.
// Le choix est gardé 6 mois dans le cookie « cookie_consent » ; le lien « Gérer les cookies »
// du pied de page rouvre ce panneau (événement window « open-cookie-settings »).
const COOKIE = 'cookie_consent'
const SIX_MONTHS = 60 * 60 * 24 * 182

const page = usePage()
const open = ref(false)
const detailed = ref(false)
const choice = reactive({ a: false, m: false })


const hasTrackers = computed(() => !!page.props.settings?.has_trackers)

function read() {
    const m = document.cookie.match(new RegExp(`(?:^|; )${COOKIE}=([^;]*)`))
    try { return m ? JSON.parse(decodeURIComponent(m[1])) : null } catch { return null }
}

function save(a, m) {
    const value = encodeURIComponent(JSON.stringify({ a: a ? 1 : 0, m: m ? 1 : 0 }))
    const secure = location.protocol === 'https:' ? '; Secure' : ''
    document.cookie = `${COOKIE}=${value}; Max-Age=${SIX_MONTHS}; Path=/; SameSite=Lax${secure}`
    open.value = false
    detailed.value = false
    window.__applyConsent?.()
    window.dispatchEvent(new Event('cookie-consent-saved'))
}

const acceptAll = () => save(true, true)
const refuseAll = () => save(false, false)
const saveChoice = () => save(choice.a, choice.m)

function reopen() {
    const saved = read()
    choice.a = !!saved?.a
    choice.m = !!saved?.m
    detailed.value = true
    open.value = true
}

onMounted(() => {
    open.value = !read()
    window.addEventListener('open-cookie-settings', reopen)
})
onBeforeUnmount(() => window.removeEventListener('open-cookie-settings', reopen))
</script>

<template>
    <div v-if="open && (hasTrackers || detailed)" role="dialog" aria-labelledby="cookie-title" aria-live="polite"
        class="fixed inset-x-3 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-[70] mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-5 shadow-xl lg:bottom-6">
        <p id="cookie-title" class="font-bold text-slate-900">Vos choix de cookies</p>

        <template v-if="!detailed">
            <p class="mt-1 text-sm text-slate-600">
                Le panier et la connexion utilisent des cookies indispensables. Avec votre accord, nous mesurons aussi
                la fréquentation et la performance de nos publicités.
                <a href="/legal/politique-de-confidentialite" class="font-medium text-slate-900 underline underline-offset-2">En savoir plus</a>
            </p>
            <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                <button type="button" @click="acceptAll"
                    class="h-11 rounded-full bg-primary-600 px-5 text-sm font-semibold text-primary-contrast hover:bg-primary-700 sm:order-3">
                    Tout accepter
                </button>
                <button type="button" @click="refuseAll"
                    class="h-11 rounded-full border border-slate-300 px-5 text-sm font-semibold text-slate-800 hover:bg-slate-50 sm:order-2">
                    Tout refuser
                </button>
                <button type="button" @click="detailed = true"
                    class="h-11 rounded-full px-5 text-sm font-medium text-slate-700 underline underline-offset-2 hover:text-slate-900 sm:order-1 sm:mr-auto">
                    Personnaliser
                </button>
            </div>
        </template>

        <template v-else>
            <ul class="mt-3 divide-y divide-slate-100">
                <li class="flex items-start justify-between gap-4 py-3">
                    <span>
                        <span class="block text-sm font-semibold text-slate-900">Indispensables</span>
                        <span class="block text-sm text-slate-600">Panier, connexion, sécurité. Toujours actifs.</span>
                    </span>
                    <span class="shrink-0 text-sm font-medium text-slate-500">Toujours</span>
                </li>
                <li class="flex items-start justify-between gap-4 py-3">
                    <label for="ck-a" class="cursor-pointer">
                        <span class="block text-sm font-semibold text-slate-900">Mesure d'audience</span>
                        <span class="block text-sm text-slate-600">Google Analytics : pages vues, pour améliorer le site.</span>
                    </label>
                    <input id="ck-a" v-model="choice.a" type="checkbox" role="switch" class="mt-1 h-6 w-6 shrink-0 rounded border-slate-300 text-primary-600 focus:ring-primary-600">
                </li>
                <li class="flex items-start justify-between gap-4 py-3">
                    <label for="ck-m" class="cursor-pointer">
                        <span class="block text-sm font-semibold text-slate-900">Publicité</span>
                        <span class="block text-sm text-slate-600">Facebook, Instagram, TikTok : mesurer nos publicités et vous montrer des offres utiles.</span>
                    </label>
                    <input id="ck-m" v-model="choice.m" type="checkbox" role="switch" class="mt-1 h-6 w-6 shrink-0 rounded border-slate-300 text-primary-600 focus:ring-primary-600">
                </li>
            </ul>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:justify-end">
                <button type="button" @click="refuseAll"
                    class="h-11 rounded-full border border-slate-300 px-5 text-sm font-semibold text-slate-800 hover:bg-slate-50">
                    Tout refuser
                </button>
                <button type="button" @click="saveChoice"
                    class="h-11 rounded-full bg-primary-600 px-5 text-sm font-semibold text-primary-contrast hover:bg-primary-700">
                    Enregistrer mes choix
                </button>
            </div>
        </template>
    </div>
</template>
