import axios from 'axios';
import { createApp, h } from 'vue';
import type { DefineComponent } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { createPinia } from 'pinia';
import { initLocale, t } from '@/i18n';
import '../css/app.css';

// Configure Axios for same-origin Laravel CSRF + JSON responses
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common['Accept'] = 'application/json';
axios.defaults.withCredentials = true;

const csrfMeta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
if (csrfMeta?.content) {
    axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfMeta.content;
}

window.axios = axios;

interface PageModule {
    default: DefineComponent;
}

const pages = import.meta.glob<PageModule>('./Pages/**/*.vue', { eager: true });

createInertiaApp({
    title: (title: string) => (title ? `${title} · ${t('app.shortTitle')}` : t('app.title')),
    resolve: (name: string) => {
        const page = pages[`./Pages/${name}.vue`];
        if (!page) {
            throw new Error(`Inertia page not found: ./Pages/${name}.vue`);
        }
        return page.default;
    },
    setup({ el, App, props, plugin }) {
        initLocale(props.initialPage?.props?.locale);

        const pinia = createPinia();

        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(pinia)
            .mount(el);
    },
    progress: {
        color: '#1D4ED8',
        showSpinner: false,
    },
});
