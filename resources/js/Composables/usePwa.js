import { ref, computed } from 'vue'
import axios from 'axios'

// État partagé par toute la boutique : un seul enregistrement du service worker,
// une seule invitation d'installation conservée.
const installEvent = ref(null)
const installed = ref(false)
const pushState = ref('unknown') // unknown | unsupported | default | granted | denied
let started = false

const isStandalone = () =>
    window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) && !window.MSStream

function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4)
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'))
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)))
}

async function registration() {
    if (!('serviceWorker' in navigator)) return null
    return navigator.serviceWorker.ready
}

/** À appeler une fois au démarrage de l'application (app.js). */
export function startPwa() {
    if (started || typeof window === 'undefined') return
    started = true
    installed.value = isStandalone()

    if ('serviceWorker' in navigator) {
        const register = () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {})
        // L'application démarre parfois après l'événement « load » : on enregistre alors tout de suite
        if (document.readyState === 'complete') register()
        else window.addEventListener('load', register, { once: true })
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault() // on affiche notre propre invitation, au bon moment
        installEvent.value = e
    })
    window.addEventListener('appinstalled', () => {
        installed.value = true
        installEvent.value = null
    })

    if (!('Notification' in window) || !('PushManager' in window)) {
        pushState.value = 'unsupported'
    } else {
        pushState.value = Notification.permission
        // Déjà autorisé : on renvoie l'abonnement pour le rattacher au client connecté
        if (Notification.permission === 'granted') subscribePush().catch(() => {})
    }
}

/** Lance l'installation (Android / Chrome / Edge). Renvoie true si acceptée. */
async function install() {
    const e = installEvent.value
    if (!e) return false
    e.prompt()
    const { outcome } = await e.userChoice
    installEvent.value = null
    return outcome === 'accepted'
}

/** Demande la permission puis enregistre l'abonnement côté serveur. */
async function subscribePush() {
    if (pushState.value === 'unsupported') return false
    const permission = Notification.permission === 'granted' ? 'granted' : await Notification.requestPermission()
    pushState.value = permission
    if (permission !== 'granted') return false

    const reg = await registration()
    if (!reg) return false
    const { data } = await axios.get('/push/cle')
    if (!data.key) return false

    const sub = (await reg.pushManager.getSubscription())
        || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(data.key) }))
    await axios.post('/push/abonnement', sub.toJSON())
    return true
}

export function usePwa() {
    return {
        installed,
        pushState,
        canInstall: computed(() => !!installEvent.value && !installed.value),
        // iPhone : pas d'invitation automatique, il faut passer par « Partager »
        needsIosHelp: computed(() => isIos() && !installed.value),
        // Sur iPhone, les notifications ne marchent qu'une fois l'application ajoutée à l'écran d'accueil
        pushAvailable: computed(() => pushState.value !== 'unsupported' && !(isIos() && !installed.value)),
        install,
        subscribePush,
    }
}
