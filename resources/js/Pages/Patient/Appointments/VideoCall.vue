<template>
  <Head :title="`${t('videoCall.title')} - AEnhance`" />

  <Navbar :canLogin="canLogin" :canRegister="canRegister" :authUser="authUser" />

  <div class="bg-gray-50 py-10 md:py-14">
    <div class="app-page-shell px-4 sm:px-6 lg:px-8">
      <VideoCallPanel
        v-if="consentedAppointment === appointmentId"
        :key="appointmentId"
        :appointment-id="appointmentId"
        :room-id="roomId"
        :display-name="displayName"
        :remote-first-name="remoteFirstName"
        :signaling-url="signalingUrl"
        :role="role"
        :back-href="route('patient.appointments')"
        :height-offset="190"
      />
    </div>
  </div>

  <dialog
    ref="consentDialog"
    aria-labelledby="consultation-consent-title"
    aria-describedby="consultation-consent-details"
    :dir="locale === 'ar' ? 'rtl' : 'ltr'"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-2xl overflow-y-auto rounded-3xl bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-slate-900/30 backdrop:backdrop-blur-sm"
    @cancel.prevent="returnToAppointments"
  >
    <form @submit.prevent="acceptConsent">
      <header class="bg-gradient-to-br from-[#f9edf1] via-[#f8f5f7] to-[#eaf5f7] px-5 py-6 sm:px-8 sm:py-8">
        <div aria-hidden="true" class="mb-3 h-1 w-10 rounded-full bg-[#af5166]/40"></div>
        <h1 id="consultation-consent-title" class="text-xl font-semibold leading-snug text-[#533d48] sm:text-2xl">
          {{ t('consultationConsent.title') }}
        </h1>
      </header>

      <div class="px-5 pb-5 pt-5 sm:px-8 sm:pb-7">
        <ul id="consultation-consent-details" class="list-disc space-y-2.5 ps-5 text-sm leading-relaxed text-slate-700 marker:text-[#507f92]">
          <li>{{ t('consultationConsent.introduction') }}</li>
          <li>{{ t('consultationConsent.limitations') }}</li>
          <li>{{ t('consultationConsent.setting') }}</li>
          <li>{{ t('consultationConsent.privacy') }}</li>
          <li>{{ t('consultationConsent.emergency') }}</li>
        </ul>

        <label class="mt-5 flex cursor-pointer items-start gap-3 rounded-2xl border border-[#5997ac]/25 bg-[#f0f7f8] p-4 text-sm font-medium leading-relaxed text-slate-800 transition-colors hover:bg-[#e8f3f5]">
          <input
            v-model="consentChecked"
            type="checkbox"
            autofocus
            class="mt-0.5 h-5 w-5 shrink-0 rounded-md border-[#5997ac] text-[#507f92] focus:ring-[#5997ac]"
          />
          <span>{{ t('consultationConsent.acknowledgement') }}</span>
        </label>

        <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end">
          <button
            type="button"
            class="rounded-full px-4 py-2.5 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#5997ac]"
            @click="returnToAppointments"
          >
            {{ t('consultationConsent.cancel') }}
          </button>
          <button
            type="submit"
            :disabled="!consentChecked"
            class="rounded-full bg-[#a14359] px-5 py-2.5 text-sm font-semibold text-white transition-colors enabled:hover:bg-[#87364a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#af5166] disabled:cursor-not-allowed disabled:bg-[#f4e5e9] disabled:text-[#74515b]"
          >
            {{ t('consultationConsent.accept') }}
          </button>
        </div>
      </div>
    </form>
  </dialog>

  <Footer />
</template>

<script setup>
import { Head, router } from '@inertiajs/vue3'
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Navbar from '@/Components/Navbar.vue'
import Footer from '@/Components/Footer.vue'
import VideoCallPanel from '@/Components/VideoCall/VideoCallPanel.vue'

const props = defineProps({
  canLogin: { type: Boolean },
  canRegister: { type: Boolean },
  authUser: { type: Object },
  appointmentId: { type: Number, required: true },
  roomId: { type: String, required: true },
  displayName: { type: String, default: '' },
  remoteFirstName: { type: String, default: '' },
  signalingUrl: { type: String, default: '' },
  role: { type: String, default: 'patient' },
})

const { locale, t } = useI18n()
const consentDialog = ref(null)
const consentChecked = ref(false)
const consentedAppointment = ref(null)

function consentStorageKey() {
  const patientId = props.authUser?.id
  return patientId ? `aenhance:consultation-consent:v1:${patientId}:${props.appointmentId}` : null
}

function requestConsent() {
  consentChecked.value = false
  consentedAppointment.value = null
  const key = consentStorageKey()

  try {
    if (key && localStorage.getItem(key) === 'accepted') {
      consentDialog.value.close()
      consentedAppointment.value = props.appointmentId
      return
    }
  } catch {
    // Ask for consent when browser storage is unavailable.
  }

  if (!consentDialog.value.open) consentDialog.value.showModal()
}

function acceptConsent() {
  if (!consentChecked.value) return
  const key = consentStorageKey()

  try {
    if (key) localStorage.setItem(key, 'accepted')
  } catch {
    // Allow this visit after consent even when browser storage is unavailable.
  }

  consentDialog.value.close()
  consentedAppointment.value = props.appointmentId
}

function returnToAppointments() {
  router.visit(route('patient.appointments'))
}

onMounted(requestConsent)
watch([() => props.appointmentId, () => props.authUser?.id], requestConsent)
</script>
