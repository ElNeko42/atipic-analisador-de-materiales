import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, DefineComponent, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { refreshCsrfToken } from './Utils/csrf';
import { i18nVue } from 'laravel-vue-i18n';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

router.on('invalid', async (event) => {
    const status = event.detail.response?.status;

    if (status === 419) {
        event.preventDefault();
        console.warn('[Inertia] CSRF token expirado, refrescando token...');
        try {
            await refreshCsrfToken();
            // Reintentar la navegación actual en lugar de recargar toda la página
            router.reload();
        } catch {
            console.error('[Inertia] No se pudo refrescar el CSRF token, recargando página...');
            window.location.reload();
        }
    }
});

router.on('error', (event) => {
    console.error('Error de navegación Inertia:', event);
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18nVue, {
                lang: (props.initialPage.props as any).locale,
                resolve: async (lang: string) => {
                    const langs = import.meta.glob('../../lang/*.json');
                    return await langs[`../../lang/${lang}.json`]();
                }
            })
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
