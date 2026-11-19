import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { createPinia } from 'pinia';
import { vScrollReveal } from './Composables/useScrollReveal';

// Nom de la boutique : réglage « Nom du site » du back-office (props partagées `settings`)
let siteName = import.meta.env.VITE_APP_NAME || 'Boutique';
const syncSiteName = (pageProps) => {
    const name = pageProps?.settings?.site_name;
    if (name) siteName = name;
};
router.on('navigate', (event) => syncSiteName(event.detail.page.props));

createInertiaApp({
    title: (title) => (title ? `${title} - ${siteName}` : siteName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob(['./Pages/**/*.vue', './Pages/*.vue'])),
    setup({ el, App, props, plugin }) {
        syncSiteName(props.initialPage?.props);
        const pinia = createPinia();

        const vueApp = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(pinia)
            .use(ZiggyVue);

        vueApp.directive('scroll-reveal', vScrollReveal);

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
