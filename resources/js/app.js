import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { createPinia } from 'pinia';
import { vScrollReveal } from './Composables/useScrollReveal';
import { startPwa } from './Composables/usePwa';

const appName = import.meta.env.VITE_APP_NAME || 'Chamse';

// Nom de la boutique (paramètres), posé par le serveur : VITE_APP_NAME est figé au build
// et vaudrait « Chamse » sur toutes les instances.
const shopName = () => document.querySelector('meta[property="og:site_name"]')?.content || appName;

createInertiaApp({
    title: (title) => {
        const name = shopName();
        if (!title) return name;
        return title.includes(name) ? title : `${title} | ${name}`;
    },
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob(['./Pages/**/*.vue', './Pages/*.vue'])),
    setup({ el, App, props, plugin }) {
        const pinia = createPinia();

        const vueApp = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(pinia)
            .use(ZiggyVue);

        vueApp.directive('scroll-reveal', vScrollReveal);

        // Boutique uniquement : le back-office n'est pas une application installable
        if (!/^\/(admin|superadmin)(\/|$)/.test(window.location.pathname)) startPwa();

        return vueApp.mount(el);
    },
    progress: {
        color: '#2563EB',
        showSpinner: true,
    },
});

router.on('finish', () => {
    if (window.fbq) fbq('track', 'PageView');
});
