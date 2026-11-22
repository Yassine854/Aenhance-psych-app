<script setup>
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { locale, t } = useI18n({ useScope: 'global' });
const disclosure = ref(null);
const trigger = ref(null);
const languages = [
    { code: 'fr', label: 'Français' },
    { code: 'en', label: 'English' },
    { code: 'ar', label: 'العربية' },
];

function syncDocumentLanguage(code) {
    document.documentElement.lang = code;
    document.documentElement.dir = code === 'ar' ? 'rtl' : 'ltr';
}

function selectLanguage(code) {
    locale.value = code;
    syncDocumentLanguage(code);
    localStorage.setItem('locale', code);
    closeLanguages();
}

function closeLanguages() {
    if (disclosure.value.open) {
        disclosure.value.open = false;
        trigger.value.focus();
    }
}

onMounted(() => syncDocumentLanguage(locale.value));
</script>

<template>
    <details ref="disclosure" class="relative z-10" @keydown.esc="closeLanguages">
        <summary
            ref="trigger"
            :aria-label="t('selectLanguage')"
            :title="t('selectLanguage')"
            class="flex h-11 w-11 cursor-pointer list-none items-center justify-center rounded-full border border-white/30 bg-white/15 text-white shadow-lg backdrop-blur transition hover:bg-white/25 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white [&::-webkit-details-marker]:hidden"
        >
            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                <circle cx="12" cy="12" r="9" />
                <ellipse cx="12" cy="12" rx="4" ry="9" />
                <path d="M3 12h18" />
            </svg>
        </summary>

        <div class="absolute left-1/2 top-full mt-2 flex -translate-x-1/2 gap-1 rounded-full border border-white/40 bg-white p-1 shadow-xl">
            <button
                v-for="language in languages"
                :key="language.code"
                type="button"
                :lang="language.code"
                :dir="language.code === 'ar' ? 'rtl' : 'ltr'"
                :aria-pressed="locale === language.code"
                class="min-h-9 rounded-full px-3 text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#5997ac]"
                :class="locale === language.code ? 'bg-[#af5166]/10 text-[#913e53]' : 'text-gray-700 hover:bg-gray-100'"
                @click="selectLanguage(language.code)"
            >
                {{ language.label }}
            </button>
        </div>
    </details>
</template>
