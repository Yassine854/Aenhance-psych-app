<script setup>
import { useForm } from '@inertiajs/vue3'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import RegistrationConsent from '../Auth/RegistrationConsent.vue'
import documents from '../Auth/registrationDocuments.json'
import consentManagementCopy from './consentManagementCopy'

const props = defineProps({
    history: { type: Array, required: true },
    consentVersion: { type: String, required: true },
    privacyVersion: { type: String, required: true },
    bookingBlocked: Boolean,
})
const emit = defineEmits(['close'])
const { locale } = useI18n()
const language = computed(() => Object.hasOwn(documents, locale.value) ? locale.value : 'fr')
const copy = computed(() => consentManagementCopy[language.value])
const dateFormat = computed(() => new Intl.DateTimeFormat(language.value, { dateStyle: 'short', timeStyle: 'short' }))
const languages = { fr: 'Français', en: 'English', ar: 'العربية' }
const latest = computed(() => props.history[0])
const latestAcceptance = computed(() => props.history.find(entry => entry.action === 'accepted'))
const active = computed(() => latest.value?.action === 'accepted')
const upToDate = computed(() => active.value && latest.value.consent_version === props.consentVersion && latest.value.privacy_version === props.privacyVersion)
const status = computed(() => active.value ? copy.value.active : latest.value ? copy.value.withdrawn : copy.value.missing)
const details = computed(() => {
    const entry = latestAcceptance.value
    return entry ? [
        [copy.value.consentVersion, entry.consent_version],
        [copy.value.privacyVersion, entry.privacy_version],
        [copy.value.language, languages[entry.language]],
        [copy.value.source, entry.source === 'web' ? 'Web' : entry.source],
        [copy.value.latest, dateFormat.value.format(new Date(entry.recorded_at))],
    ] : []
})

const modal = ref(null)
const dialog = ref(null)
const closeButton = ref(null)
const withdrawButton = ref(null)
const cancelWithdrawal = ref(null)
const confirmingWithdrawal = ref(false)
let modalTrigger
const decision = useForm({
    consent_accepted: true,
    consent_language: '',
    consent_version: props.consentVersion,
    privacy_version: props.privacyVersion,
})
const withdrawal = useForm({ confirm_withdrawal: true })

onMounted(() => {
    dialog.value.showModal()
    closeButton.value.focus()
})

function openModal(mode, event) {
    modalTrigger = event.currentTarget
    modal.value = mode
}

function closeModal() {
    modal.value = null
    nextTick(() => modalTrigger?.focus())
}

function accept(language) {
    closeModal()
    decision.consent_language = language
    decision.post(route('patient.consent.accept'), {
        preserveScroll: true,
        onSuccess: () => closeButton.value?.focus(),
    })
}

async function showWithdrawalConfirmation(show) {
    confirmingWithdrawal.value = show
    await nextTick()
    if (show) cancelWithdrawal.value?.focus()
    else withdrawButton.value?.focus()
}

function withdraw() {
    withdrawal.post(route('patient.consent.withdraw'), {
        preserveScroll: true,
        onSuccess: () => {
            confirmingWithdrawal.value = false
            closeButton.value?.focus()
        },
    })
}

function cancelDialog() {
    if (confirmingWithdrawal.value) {
        if (!withdrawal.processing) showWithdrawalConfirmation(false)
        return
    }

    emit('close')
}
</script>

<template>
    <dialog ref="dialog" :lang="language" :dir="language === 'ar' ? 'rtl' : 'ltr'" aria-labelledby="consent-management-title" class="m-auto max-h-[calc(100dvh-1rem)] w-[calc(100%-1rem)] max-w-2xl overflow-y-auto overscroll-contain rounded-2xl border border-gray-100 bg-white text-gray-900 shadow-2xl backdrop:bg-slate-950/55 sm:max-h-[calc(100dvh-3rem)]" @cancel.prevent="cancelDialog">
        <header class="sticky top-0 z-10 flex items-center justify-between gap-4 bg-gradient-to-r from-[#af5166] to-[#42788c] px-5 py-4 text-white sm:px-6">
            <h1 id="consent-management-title" class="text-xl font-semibold sm:text-2xl">{{ copy.title }}</h1>
            <button ref="closeButton" type="button" :aria-label="copy.close" class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-white text-[#913e53] shadow-sm hover:bg-rose-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" @click="emit('close')">
                <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18" /></svg>
            </button>
        </header>

        <div class="p-5 sm:p-6">
            <p v-if="bookingBlocked" role="status" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4">{{ copy.bookingBlocked }}</p>
            <section class="rounded-xl border border-[#5997ac]/20 bg-[#5997ac]/10 p-5">
                <h2 class="inline-block rounded-full px-4 py-2 font-semibold" :class="active ? 'bg-[#d4ece3] text-[#126047]' : 'bg-white text-slate-700'">{{ status }}</h2>
                <dl v-if="details.length" class="mt-3 divide-y divide-[#c6ded9]">
                    <div v-for="[label, value] in details" :key="label" class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3">
                        <dt>{{ label }}</dt>
                        <dd class="font-medium"><bdi>{{ value }}</bdi></dd>
                    </div>
                </dl>
            </section>

            <p v-if="latest" class="my-5 text-sm leading-relaxed text-slate-700">{{ copy.notice }}</p>
            <div class="my-5 grid gap-3">
                <button type="button" class="min-h-11 rounded-lg bg-gradient-to-r from-[#af5166] to-[#a54f6a] px-4 font-semibold text-white shadow-sm hover:shadow-md" @click="openModal('privacy', $event)">
                    {{ documents[language].consent.privacyLink }}
                </button>
                <button v-if="active && !confirmingWithdrawal" ref="withdrawButton" type="button" :disabled="withdrawal.processing || decision.processing" class="min-h-11 rounded-lg border border-[#92394f] px-4 font-semibold text-[#92394f] hover:bg-rose-50 disabled:opacity-60" @click="showWithdrawalConfirmation(true)">
                    {{ copy.withdraw }}
                </button>
                <section v-if="active && confirmingWithdrawal" class="rounded-xl border border-rose-200 bg-rose-50 p-4">
                    <h2 class="mb-3 font-semibold text-[#92394f]">{{ copy.confirm }}</h2>
                    <div class="flex flex-wrap gap-2">
                        <button ref="cancelWithdrawal" type="button" :disabled="withdrawal.processing" class="min-h-11 rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold" @click="showWithdrawalConfirmation(false)">{{ copy.cancel }}</button>
                        <button type="button" :disabled="withdrawal.processing" class="min-h-11 rounded-lg bg-[#92394f] px-4 text-sm font-semibold text-white disabled:opacity-60" @click="withdraw">{{ copy.withdraw }}</button>
                    </div>
                </section>
                <button v-if="!upToDate && !confirmingWithdrawal" type="button" :disabled="withdrawal.processing || decision.processing" class="min-h-11 rounded-lg border border-[#42788c] px-4 font-semibold text-[#376477] hover:bg-[#5997ac]/10 disabled:opacity-60" @click="openModal('consent', $event)">
                    {{ copy.review }}
                </button>
                <p v-for="error in [...Object.values(decision.errors), ...Object.values(withdrawal.errors)]" :key="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
            </div>

            <section v-if="history.length" class="border-t border-[#deded9] pt-5">
                <h2 class="mb-3 text-xl font-semibold">{{ copy.history }}</h2>
                <ul class="space-y-2">
                    <li v-for="(entry, index) in history" :key="index" class="rounded-xl border border-[#deded9] bg-white/60 px-4 py-3">
                        <p class="font-medium">{{ entry.action === 'withdrawn' ? copy.withdrawn : copy.accepted }}</p>
                        <p class="mt-1 text-sm text-slate-600"><bdi>V{{ entry.consent_version }}</bdi> · <bdi>{{ dateFormat.format(new Date(entry.recorded_at)) }}</bdi></p>
                    </li>
                </ul>
            </section>
        </div>

        <RegistrationConsent v-if="modal" :consent-version="consentVersion" :privacy-version="privacyVersion" :privacy-only="modal === 'privacy'" @accept="accept" @decline="closeModal" />
    </dialog>
</template>
