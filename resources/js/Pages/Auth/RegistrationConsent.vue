<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import documents from './registrationDocuments.json'

const props = defineProps({
    consentVersion: { type: String, required: true },
    privacyVersion: { type: String, required: true },
    privacyOnly: Boolean,
})
const emit = defineEmits(['accept', 'decline'])
const { locale, t } = useI18n()
const language = ref(Object.hasOwn(documents, locale.value) ? locale.value : 'fr')
const languages = { fr: 'Français', en: 'English', ar: 'العربية' }
const backLabels = { fr: 'Retour au consentement', en: 'Back to consent', ar: 'العودة إلى الموافقة' }
const closeLabels = { fr: 'Fermer', en: 'Close', ar: 'إغلاق' }
const copy = computed(() => documents[language.value])
const checked = ref(false)
const readingPrivacy = ref(props.privacyOnly)
const dialog = ref(null)
const content = ref(null)
const title = ref(null)
const privacyLink = ref(null)

function selectLanguage(code) {
    if (language.value === code) return
    language.value = code
    checked.value = false
}

async function showPrivacy(open) {
    if (!open && props.privacyOnly) {
        emit('decline')
        return
    }
    readingPrivacy.value = open
    await nextTick()
    if (open) {
        content.value.scrollTop = 0
        title.value?.focus({ preventScroll: true })
    }
    else privacyLink.value?.focus()
}

onMounted(() => {
    dialog.value.showModal()
    title.value?.focus({ preventScroll: true })
})

const shield = 'M12 2.5 20 6v5.5c0 5.2-3.2 8.4-8 10-4.8-1.6-8-4.8-8-10V6z'
const sectionIcons = {
    0: shield,
    1: 'M3 22h18M6 22V7h7V3h5v19M9 10h1m-1 4h1m-1 4h1m5-7h1m-1 4h1m-1 4h1',
    2: 'M4 6c0-5 16-5 16 0s-16 5-16 0v12c0 5 16 5 16 0V6M4 12c0 5 16 5 16 0',
    3: 'M20 12a8 8 0 1 1-8-8m4 8a4 4 0 1 1-4-4m0 4 8-8m-4 0h4v4',
    5: 'M7 11V8a5 5 0 0 1 10 0v3M6 11h12a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2z',
    10: 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM4 21v-2a8 5 0 0 1 16 0v2',
    14: 'M3 5h18v14H3zM3 6l9 7 9-7',
}
</script>

<template>
    <dialog
        ref="dialog"
        :lang="language"
        :dir="language === 'ar' ? 'rtl' : 'ltr'"
        aria-labelledby="registration-consent-title"
        class="m-auto max-h-[calc(100dvh-1rem)] w-[calc(100%-1rem)] max-w-2xl flex-col overflow-hidden rounded-2xl border border-[#deded9] bg-[#fbf8f5] p-0 text-[#1c2528] shadow-2xl open:flex backdrop:bg-slate-950/55 sm:max-h-[calc(100dvh-3rem)]"
        @cancel.prevent="readingPrivacy ? showPrivacy(false) : emit('decline')"
    >
        <header class="grid shrink-0 grid-cols-[2.75rem_1fr_2.75rem] items-center gap-2 border-b border-[#deded9] px-3 py-1 sm:px-5">
            <div class="col-start-2 flex items-center justify-center gap-2 text-[#087675]">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6 shrink-0">
                    <path :d="shield" />
                </svg>
                <span dir="ltr" class="text-lg font-semibold">AEnhance</span>
            </div>
            <button type="button" :aria-label="closeLabels[language]" class="grid h-11 w-11 place-items-center rounded-md text-slate-600 hover:bg-black/5 hover:text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#087675]" @click="emit('decline')">
                <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18" /></svg>
            </button>
        </header>

        <div ref="content" class="min-h-0 overflow-y-auto overscroll-contain px-5 py-5 sm:px-8 sm:py-6">
            <template v-if="readingPrivacy">
                <div class="relative mb-5 px-12 text-center">
                    <button v-if="!privacyOnly" type="button" :aria-label="backLabels[language]" class="absolute start-0 top-0 grid h-10 w-10 place-items-center rounded-lg bg-[#e5f2f0] text-xl text-[#087675]" @click="showPrivacy(false)">
                        <span aria-hidden="true">{{ language === 'ar' ? '→' : '←' }}</span>
                    </button>
                    <h1 id="registration-consent-title" ref="title" tabindex="-1" class="text-2xl font-bold">{{ copy.policy.title }}</h1>
                    <p class="mt-1 text-sm text-slate-600">{{ copy.policy.subtitle }}</p>
                </div>
                <div class="space-y-3">
                    <section v-for="(section, index) in copy.policy.sections" :key="index" class="flex items-start gap-3 rounded-xl border border-[#deded9] px-3 py-4 sm:px-4">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-[#e5f2f0] text-[#087675]">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6">
                                <path :d="sectionIcons[index] ?? 'M6 3h9l3 3v15H6zM9 10h6m-6 4h6m-6 4h4'" />
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <h2 class="mb-1 text-lg font-semibold">{{ section.title }}</h2>
                            <p v-for="paragraph in section.paragraphs" :key="paragraph" class="mt-1 break-words text-sm leading-relaxed sm:text-base">{{ paragraph }}</p>
                        </div>
                    </section>
                </div>
                <footer class="mt-6 space-y-2 border-t border-[#deded9] pt-4 text-center text-sm text-slate-600">
                    <p v-for="line in copy.policy.footer" :key="line">{{ line }}</p>
                    <p>{{ language === 'ar' ? 'الإصدار' : 'Version' }} <bdi>{{ privacyVersion }}</bdi></p>
                </footer>
            </template>

            <template v-else>
                <div dir="ltr" class="mb-6 flex flex-wrap justify-center gap-2" role="group" :aria-label="t('selectLanguage')">
                    <button
                        v-for="(label, code) in languages"
                        :key="code"
                        type="button"
                        :lang="code"
                        :aria-pressed="language === code"
                        class="min-h-10 rounded-lg border px-3 text-sm sm:px-5 sm:text-base"
                        :class="language === code ? 'border-transparent bg-[#d5eaf2]' : 'border-[#cfd2d4] bg-white/60'"
                        @click="selectLanguage(code)"
                    >
                        <span v-if="language === code" aria-hidden="true" class="me-1">✓</span>{{ label }}
                    </button>
                </div>
                <h1 id="registration-consent-title" ref="title" tabindex="-1" class="mb-4 text-2xl font-medium leading-tight sm:text-3xl">{{ copy.consent.title }}</h1>
                <div class="space-y-3 leading-relaxed">
                    <p v-for="paragraph in copy.consent.body" :key="paragraph">{{ paragraph }}</p>
                </div>
                <button ref="privacyLink" type="button" class="mx-auto my-4 block min-h-11 px-2 font-semibold text-[#92394f] hover:underline" @click="showPrivacy(true)">
                    {{ copy.consent.privacyLink }}
                </button>
                <label class="flex cursor-pointer items-center gap-4 border-t border-[#d4d8d6] py-5 leading-relaxed sm:gap-6">
                    <input v-model="checked" type="checkbox" class="h-5 w-5 shrink-0 rounded border-[#273438] text-[#087675] focus:ring-[#087675]" />
                    <span>{{ copy.consent.acknowledgement }}</span>
                </label>
                <div class="mt-3 grid gap-2.5">
                    <button type="button" :disabled="!checked" class="min-h-12 rounded-full bg-[#087675] px-5 font-semibold text-white enabled:hover:bg-[#066461] disabled:cursor-not-allowed disabled:bg-[#dedfdf] disabled:text-[#54595c]" @click="checked && emit('accept', language)">
                        {{ copy.consent.accept }}
                    </button>
                    <button type="button" class="min-h-12 rounded-full border border-[#087675] px-5 font-semibold text-[#087675] hover:bg-[#e5f2f0]" @click="emit('decline')">
                        {{ copy.consent.decline }}
                    </button>
                </div>
                <p dir="ltr" class="mt-4 text-center text-sm">V{{ consentVersion }}</p>
            </template>
        </div>
    </dialog>
</template>
