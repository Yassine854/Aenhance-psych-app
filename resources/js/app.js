import './bootstrap';
// import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { i18n } from './i18n/i18n';
import safeHtml from './directives/safeHtml';

import '../css/admin.css'
import 'swiper/css'
import 'swiper/css/navigation'
import 'swiper/css/pagination'
import 'jsvectormap/dist/jsvectormap.css'
import 'flatpickr/dist/flatpickr.css'
import '@vueform/multiselect/themes/default.css'

import VueApexCharts from 'vue3-apexcharts'

const appName = 'AENHANCE';

createInertiaApp({
    title: (title) => title && title !== appName ? `${title} | ${appName}` : appName,
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18n)
            .use(VueApexCharts)
            .directive('safe-html', safeHtml)
            .mount(el);
            
    },
    progress: {
        color: '#4B5563',
    },
});

// Register service worker for PWA (public/service-worker.js)
if ('serviceWorker' in navigator) {
    window.__INSTALL_PROMPT = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        window.__INSTALL_PROMPT = e;
        window.dispatchEvent(new CustomEvent('aenhance-beforeinstallprompt'));
    });

    window.addEventListener('load', () => {
        if (import.meta.env.DEV) {
            navigator.serviceWorker.getRegistrations().then((registrations) => {
                registrations.forEach((registration) => registration.unregister())
            })

            if ('caches' in window) {
                window.caches.keys().then((cacheKeys) => {
                    cacheKeys.forEach((cacheKey) => window.caches.delete(cacheKey))
                })
            }

            return
        }

        navigator.serviceWorker.register('/service-worker.js', { updateViaCache: 'none' }).catch((err) => {
            console.warn('Service Worker registration failed:', err);
        });
    });
}
