import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Texte de réassurance « paiement » fidèle aux modes réellement activés
 * dans le back-office (Paramètres → Paiement).
 */
export function usePaymentReassurance() {
    const page = usePage();

    const paymentReassurance = computed(() => {
        const s = page.props.settings ?? {};
        const cod = s.payment_cod_enabled !== '0';
        const jeko = s.payment_jeko_enabled === '1';
        const moneyfusion = s.payment_moneyfusion_enabled === '1';
        const online = jeko || moneyfusion;
        const onlineDesc = jeko ? 'Wave, Orange Money, MTN, Moov' : 'Mobile Money ou carte bancaire';

        if (cod && online) {
            return { title: 'Paiement à la livraison ou en ligne', desc: `Espèces à la réception, ou ${onlineDesc}` };
        }
        if (online) {
            return { title: 'Paiement en ligne sécurisé', desc: onlineDesc };
        }
        return { title: 'Paiement à la livraison', desc: 'En espèces à la réception' };
    });

    return { paymentReassurance };
}
