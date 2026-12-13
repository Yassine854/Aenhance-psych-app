import { createI18n } from 'vue-i18n';
import { watch } from 'vue';

import en from './en.json' with { type: 'json' };
import fr from './fr.json' with { type: 'json' };
import ar from './ar.json' with { type: 'json' };

const messages = { en, fr, ar };

function resolveMessagePath(messageObject, path) {
  if (!messageObject || typeof path !== 'string') {
    return null;
  }

  return path.split('.').reduce((currentValue, segment) => {
    if (currentValue == null || typeof currentValue !== 'object') {
      return null;
    }

    if (Array.isArray(currentValue) && /^\d+$/.test(segment)) {
      return currentValue[Number(segment)] ?? null;
    }

    return Object.prototype.hasOwnProperty.call(currentValue, segment)
      ? currentValue[segment]
      : null;
  }, messageObject);
}

const savedLocale = (typeof localStorage !== 'undefined' && localStorage.getItem('locale')) || 'fr';

export const i18n = createI18n({
  legacy: false,
  globalInjection: true,
  locale: savedLocale,
  fallbackLocale: 'en',
  messageResolver: resolveMessagePath,
  messages,
});

if (typeof document !== 'undefined') {
  watch(i18n.global.locale, (locale, previousLocale) => {
    if (!['fr', 'en', 'ar'].includes(locale)) return;

    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `interface_locale=${locale}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;

    if (previousLocale) {
      window.axios.post(route('language.update')).catch(() => {
        // The language cookie also applies to the next request.
      });
    }
  }, { immediate: true, flush: 'sync' });
}
