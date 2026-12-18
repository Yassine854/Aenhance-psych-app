<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch, nextTick, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import Swal from 'sweetalert2'
import Navbar from '@/Components/Navbar.vue'
import Footer from '@/Components/Footer.vue'
import ReportModal from '@/Components/ReportModal.vue'

const { t, locale } = useI18n()

const props = defineProps({
  canLogin: { type: Boolean },
  canRegister: { type: Boolean },
  authUser: { type: Object },
  status: { type: String, default: '' },
  appointments: { type: Array, default: () => [] },
})

const page = usePage()

function setLang(lang) {
  locale.value = lang
  localStorage.setItem('locale', lang)

  if (lang === 'ar') {
    document.documentElement.setAttribute('dir', 'rtl')
    document.documentElement.setAttribute('lang', 'ar')
    return
  }

  document.documentElement.setAttribute('dir', 'ltr')
  document.documentElement.setAttribute('lang', lang)
}

onMounted(() => {
  const savedLang = localStorage.getItem('locale') || locale.value
  setLang(savedLang)
})

const flashStatus = computed(() => {
  const key = page.props?.flash?.status_key || page.props?.flash?.statusKey
  const raw = props.status || page.props?.flash?.status || ''
  if (key) {
    try {
      return t(key)
    } catch (e) {
      return raw || key
    }
  }
  return raw
})
const paymentError = computed(() => page.props?.errors?.payment || '')
const confirmingId = ref(null)
const cancelingId = ref(null)

// Pagination: server already returns recent-first; paginate when more than 5
const pageSize = ref(5)
const currentPage = ref(1)
const appointmentsTop = ref(null)

const appointmentsList = computed(() => props.appointments || [])

const totalPages = computed(() => Math.max(1, Math.ceil(appointmentsList.value.length / pageSize.value)))

// Report modal state
const showReportModal = ref(false)
const reportProfile = ref(null)

function openReportFromAppointment(a) {
  // Build a minimal profile object expected by ReportModal
  if (!a) return
  // Prefer any nested profile object
  const candidate = a.psychologist_profile || a.psychologist || null
  if (candidate && candidate.id) {
    reportProfile.value = candidate
  } else {
    // Fallback: construct minimal profile with id and user.name
    reportProfile.value = {
      id: a.psychologist_id || a.psychologist_profile_id || a.psychologistProfileId || null,
      user: { name: a.psychologist_name || a.psychologist || 'Psychologist' },
      first_name: a.psychologist_name || null,
      last_name: '',
      price_per_session: a.price ?? undefined,
      specialisations: a.specialisations || [],
      is_approved: a.is_approved ?? undefined,
    }
  }
  showReportModal.value = true
}

const paginatedAppointments = computed(() => {
  const start = (currentPage.value - 1) * pageSize.value
  return appointmentsList.value.slice(start, start + pageSize.value)
})

watch(() => props.appointments, () => {
  currentPage.value = 1
})

// Scroll to top of appointments when the page changes
watch(currentPage, async () => {
  await nextTick()
  try {
    const el = appointmentsTop.value
    if (el && typeof el.scrollIntoView === 'function') {
      el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    } else {
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  } catch {
    // ignore
  }
})

const pagesToShow = computed(() => {
  const total = totalPages.value
  const current = currentPage.value
  const out = []
  if (total <= 7) {
    for (let i = 1; i <= total; i++) out.push(i)
    return out
  }
  out.push(1)
  const left = Math.max(2, current - 1)
  const right = Math.min(total - 1, current + 1)
  if (left > 2) out.push('left-ellipsis')
  for (let i = left; i <= right; i++) out.push(i)
  if (right < total - 1) out.push('right-ellipsis')
  out.push(total)
  return out
})

const toast = Swal.mixin({
  toast: true,
  position: 'top-end',
  showConfirmButton: false,
  timer: 2200,
  timerProgressBar: true,
})

// Show payment result as a toast (instead of a persistent banner)
const paymentToastShown = ref(false)
watch(
  () => page.props?.flash,
  (flash) => {
    const error = page.props?.errors?.payment || ''
    if (error) {
      toast.fire({ icon: 'error', title: String(error) })
      return
    }

    const key = flash?.status_key || flash?.statusKey
    const raw = props.status || flash?.status || ''
    if (key) {
      try {
        toast.fire({ icon: 'success', title: t(key) })
      } catch (e) {
        toast.fire({ icon: 'success', title: String(raw || key) })
      }
      return
    }

    if (raw && !paymentToastShown.value) {
      paymentToastShown.value = true
      toast.fire({ icon: 'success', title: String(raw) })
    }
  },
  { immediate: true }
)

function formatDateTime(value) {
  if (!value) return ''
  try {
    const dt = new Date(value)
    const localeMap = {
      'ar': 'ar',
      'fr': 'fr',
      'en': 'en'
    }
    const currentLocale = localeMap[locale.value] || 'en'
    return new Intl.DateTimeFormat(currentLocale, {
      weekday: 'short',
      year: 'numeric',
      month: 'short',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
    }).format(dt)
  } catch {
    return String(value)
  }
}

function formatDate(value) {
  if (!value) return ''
  try {
    const dt = new Date(value)
    const localeMap = {
      'ar': 'ar',
      'fr': 'fr',
      'en': 'en'
    }
    const currentLocale = localeMap[locale.value] || 'en'
    return new Intl.DateTimeFormat(currentLocale, {
      weekday: 'long',
      year: 'numeric',
      month: 'short',
      day: '2-digit',
    }).format(dt)
  } catch {
    return String(value)
  }
}

function formatTime(value) {
  if (!value) return ''
  try {
    const dt = new Date(value)
    const localeMap = {
      'ar': 'ar',
      'fr': 'fr',
      'en': 'en'
    }
    const currentLocale = localeMap[locale.value] || 'en'
    return new Intl.DateTimeFormat(currentLocale, {
      hour: '2-digit',
      minute: '2-digit',
    }).format(dt)
  } catch {
    return ''
  }
}

function durationMinutes(startValue, endValue) {
  try {
    const start = new Date(startValue)
    const end = new Date(endValue)
    const diff = Math.round((end.getTime() - start.getTime()) / 60000)
    return Number.isFinite(diff) && diff > 0 ? diff : null
  } catch {
    return null
  }
}

function formatDuration(startValue, endValue) {
  const mins = durationMinutes(startValue, endValue)
  if (!mins) return ''
  if (mins < 60) return `${mins} ${t('appointments.min')}`
  const h = Math.floor(mins / 60)
  const m = mins % 60
  return m ? `${h}h ${m}m` : `${h}h`
}

function statusAccentClass(status) {
  const s = String(status || '').toLowerCase()
  if (s === 'confirmed') return 'bg-blue-500'
  if (s === 'pending') return 'bg-yellow-400'
  if (s === 'completed') return 'bg-green-500'
  if (s === 'cancelled') return 'bg-red-500'
  if (s === 'no_show') return 'bg-red-500'
  return 'bg-gray-400'
}

function isCancelled(a) {
  return String(a?.status || '').toLowerCase() === 'cancelled'
}

function isUpcoming(a) {
  try {
    const start = new Date(a?.scheduled_start)
    return start.getTime() > Date.now() && ['pending', 'confirmed'].includes(String(a?.status || '').toLowerCase())
  } catch {
    return false
  }
}

function statusBadgeClass(status) {
  const s = String(status || '').toLowerCase()
  if (s === 'confirmed') return 'bg-blue-50 text-blue-700 ring-1 ring-blue-200'
  if (s === 'pending') return 'bg-yellow-50 text-yellow-800 ring-1 ring-yellow-200'
  if (s === 'completed') return 'bg-green-50 text-green-700 ring-1 ring-green-200'
  if (s === 'cancelled') return 'bg-gray-100 text-gray-700 ring-1 ring-gray-200'
  if (s === 'no_show') return 'bg-red-50 text-red-700 ring-1 ring-red-200'
  return 'bg-gray-100 text-gray-700 ring-1 ring-gray-200'
}

function statusLabel(status) {
  const s = String(status || '').toLowerCase()
  if (s === 'no_show') return t('appointments.missed')
  if (s === 'pending') return t('appointments.pending')
  if (s === 'confirmed') return t('appointments.confirmed')
  if (s === 'completed') return t('appointments.completed')
  if (s === 'cancelled') return t('appointments.cancelled')
  return s ? s.charAt(0).toUpperCase() + s.slice(1) : '—'
}

function missedByLabel(value) {
  if (!value) return ''
  const v = String(value).toLowerCase()
  if (v === 'patient') return t('appointments.patient')
  if (v === 'psychologist') return t('appointments.psychologist')
  return String(value)
}

function appointmentForName(a) {
  const beneficiary = a?.beneficiary || null
  if (String(a?.booking_for || '').toLowerCase() === 'other' && beneficiary) {
    return beneficiary.full_name || [beneficiary.first_name, beneficiary.last_name].filter(Boolean).join(' ') || t('appointments.anotherPerson')
  }

  return t('appointments.myself')
}

function appointmentForMeta(a) {
  const beneficiary = a?.beneficiary || null
  if (String(a?.booking_for || '').toLowerCase() !== 'other' || !beneficiary) {
    return t('appointments.bookedForSelf')
  }

  const parts = []
  if (beneficiary.relationship_to_patient) parts.push(beneficiary.relationship_to_patient)
  if (beneficiary.date_of_birth) parts.push(`${t('appointments.born')} ${beneficiary.date_of_birth}`)
  return parts.join(' • ') || t('appointments.bookedForOther')
}


function canPay(a) {
  return String(a?.status || '').toLowerCase() === 'pending'
}

function payAndConfirm(a) {
  if (!a?.id || !canPay(a)) return
  confirmingId.value = a.id

  router.post(
    route('appointments.pay', a.id),
    {},
    {
      preserveScroll: true,
      onError: () => {
        confirmingId.value = null
      },
      onFinish: () => {
        // In the success case, the server responds with an Inertia location redirect
        // to the ClickToPay gateway, so this page will unload.
        confirmingId.value = null
      },
    }
  )
}

function canCancel(a) {
  return a?.can_cancel === true
    && new Date(a.scheduled_start).getTime() > Date.now()
}

function cancelNotice(a) {
  return a?.cancellation_has_paid === true
    ? t('appointments.cancelPaidNotice')
    : t('appointments.cancelPendingNotice')
}

function canJoinCall(a) {
  const s = String(a?.status || '').toLowerCase()
  const sessionStatus = String(a?.session_status || '').toLowerCase()
  if (s !== 'confirmed' || !a?.session_room_id || sessionStatus !== 'active') return false
  // Only allow join if within 15 minutes before scheduled_start or after.
  try {
    const start = new Date(a.scheduled_start)
    const now = new Date()
    // Allow join if now >= (start - 15min)
    return now.getTime() >= (start.getTime() - 15 * 60 * 1000)
  } catch {
    return false
  }
}

async function cancelAppointment(a) {
  if (!a?.id || !canCancel(a)) return

  const presetReasons = [
    { value: 'schedule_conflict', label: t('appointments.reasons.scheduleConflict') },
    { value: 'personal_emergency', label: t('appointments.reasons.personalEmergency') },
    { value: 'technical_issue', label: t('appointments.reasons.technicalIssue') },
    { value: 'other', label: t('appointments.reasons.other') },
  ]

  const res = await Swal.fire({
    title: t('appointments.cancelConfirmTitle'),
    icon: 'warning',
    showCancelButton: true,
    html: `
      <div style="text-align:left;max-width:520px;margin:0 auto">
        <div style="margin-bottom:8px">${t('appointments.cancelConfirmText')}</div>
        <div style="margin-bottom:8px">${cancelNotice(a)}</div>
        <div style="margin-bottom:8px;font-weight:600">${t('appointments.cancelConfirmAppointment')} #${a?.id ?? ''}</div>
        <label for="swal-reason" style="display:block;margin:10px 0 6px;font-weight:600">${t('appointments.cancelConfirmReason')}</label>
        <select id="swal-reason" class="swal2-input" style="margin:0 auto;width:100%;max-width:520px">
          <option value="">${t('appointments.cancelConfirmSelectReason')}</option>
          ${presetReasons
            .map((reason) => `<option value="${reason.value}">${reason.label}</option>`)
            .join('')}
        </select>

        <div id="swal-other-wrap" style="display:none">
          <label for="swal-other" style="display:block;margin:10px 0 6px;font-weight:600">${t('appointments.cancelConfirmOtherReason')}</label>
          <textarea id="swal-other" class="swal2-textarea" style="margin:0 auto;width:100%;max-width:520px" maxlength="255" placeholder="${t('appointments.cancelConfirmWriteReason')}"></textarea>
        </div>
      </div>
    `,
    confirmButtonText: t('appointments.cancelConfirm'),
    cancelButtonText: t('appointments.cancelKeep'),
    reverseButtons: true,
    focusCancel: true,
    confirmButtonColor: 'rgb(141,61,79)',
    didOpen: () => {
      const select = document.getElementById('swal-reason')
      const wrap = document.getElementById('swal-other-wrap')
      const other = document.getElementById('swal-other')

      const toggle = () => {
        const isOther = select?.value === 'other'
        if (wrap) wrap.style.display = isOther ? 'block' : 'none'
        if (!isOther && other) other.value = ''
      }

      if (select) select.addEventListener('change', toggle)
      toggle()
    },
    preConfirm: () => {
      const select = document.getElementById('swal-reason')
      const other = document.getElementById('swal-other')

      const selected = String(select?.value || '').trim()
      if (!selected) {
        return ''
      }

      if (selected === 'other') {
        const value = String(other?.value || '').trim()
        if (!value) {
          Swal.showValidationMessage(t('appointments.cancelConfirmWriteReason'))
          return false
        }
        return value
      }

      const match = presetReasons.find((reason) => reason.value === selected)
      return match?.label || selected
    },
  })

  if (!res.isConfirmed) return

  cancelingId.value = a.id
  const payload = String(res.value || '').trim() ? { cancellation_reason: String(res.value).trim() } : {}

  router.delete(route('appointments.destroy', a.id), {
    data: payload,
    preserveScroll: true,
    onSuccess: () => {
      toast.fire({ icon: 'success', title: t('appointments.cancelledSuccess') })
        // Refresh authoritative pending count from server and broadcast update
        try {
          fetch(route('appointments.pendingCount'))
            .then((r) => r.json())
            .then((json) => {
              try { localStorage.setItem('pendingAppointmentsCount', String(Number(json.count || 0))) } catch (e) {}
              try { window.dispatchEvent(new CustomEvent('appointment:count-updated', { detail: { count: Number(json.count || 0) } })) } catch (e) {}
            })
            .catch(() => {})
        } catch (e) {}
    },
    onError: (errors) => {
      const known = ['appointments.cancelUnavailable', 'appointments.cancelPaymentPending']
      const key = known.includes(errors?.status) ? errors.status : 'appointments.cancelError'
      toast.fire({ icon: 'error', title: t(key) })
    },
    onFinish: () => {
      cancelingId.value = null
    },
  })
}
</script>

<template>
  <Head :title="`${t('appointments.title')} - AEnhance`" />

  <Navbar :canLogin="canLogin" :canRegister="canRegister" :authUser="authUser" />

  <div class="bg-gray-50 py-10 md:py-14">
    <div class="app-page-shell px-4 sm:px-6 lg:px-8">
      <div class="mb-8 rounded-2xl border border-gray-200 bg-white p-6 md:p-7 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
          <div>
            <h1 class="text-2xl md:text-3xl font-bold text-gray-900">{{ t('appointments.title') }}</h1>
            <p class="mt-2 text-gray-700 max-w-3xl">
              {{ t('appointments.subtitle') }}
            </p>
          </div>

          <Link
            :href="route('services.consultation')"
            class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-white border border-gray-200 text-gray-700 text-sm font-semibold hover:bg-gray-50 transition focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-300"
          >
            {{ t('appointments.bookNew') }}
          </Link>
        </div>

        <div class="mt-5 grid grid-cols-1 sm:grid-cols-4 gap-3">
          <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3">
            <div class="text-xs font-semibold text-gray-500">{{ t('appointments.total') }}</div>
            <div class="mt-1 text-lg font-bold text-gray-900">{{ appointments.length }}</div>
          </div>
          <div class="rounded-xl border border-yellow-200 bg-yellow-50 px-4 py-3">
            <div class="text-xs font-semibold text-yellow-700">{{ t('appointments.pending') }}</div>
            <div class="mt-1 text-lg font-bold text-yellow-900">
              {{ appointments.filter((a) => String(a?.status || '').toLowerCase() === 'pending').length }}
            </div>
          </div>
          <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3">
            <div class="text-xs font-semibold text-blue-700">{{ t('appointments.confirmed') }}</div>
            <div class="mt-1 text-lg font-bold text-blue-900">
              {{ appointments.filter((a) => String(a?.status || '').toLowerCase() === 'confirmed').length }}
            </div>
          </div>
          <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3">
            <div class="text-xs font-semibold text-green-700">{{ t('appointments.completed') }}</div>
            <div class="mt-1 text-lg font-bold text-green-900">
              {{ appointments.filter((a) => String(a?.status || '').toLowerCase() === 'completed').length }}
            </div>
          </div>
        </div>

      </div>

      <div v-if="!appointments.length" class="bg-white border border-gray-200 rounded-2xl shadow-sm p-8 text-gray-700">
        <div class="text-lg font-semibold text-gray-900">{{ t('appointments.noAppointments') }}</div>
        <div class="mt-1 text-sm text-gray-600">{{ t('appointments.noAppointmentsDesc') }}</div>
        <div class="mt-6">
          <Link
            :href="route('services.consultation')"
            class="inline-flex items-center justify-center px-5 py-2.5 rounded-lg bg-[#5997ac] text-white text-sm font-semibold hover:opacity-90 transition focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#5997ac]/30"
          >
            {{ t('appointments.findPsychologist') }}
          </Link>
        </div>
      </div>

      <div v-else class="space-y-4" ref="appointmentsTop">
        <TransitionGroup name="list" tag="div" class="space-y-4">
          <div
            v-for="a in paginatedAppointments"
            :key="a.id"
            class="group relative bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden transition hover:shadow-md"
            :class="[
              isUpcoming(a) ? 'ring-1 ring-gray-200' : '',
              isCancelled(a) ? 'border-red-200 ring-1 ring-red-200' : '',
            ]"
          >
            <div class="absolute left-0 top-0 h-full w-1.5" :class="statusAccentClass(a.status)" />
            <div class="p-5 md:p-6">
              <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
                <div class="min-w-0">
                  <div class="flex items-center gap-2 flex-wrap">
                    <div class="text-lg font-semibold text-gray-900 truncate">
                        <div class="flex items-center gap-2">
                          <span class="flex items-center gap-2">{{ a.psychologist_name || t('appointments.psychologist') }}</span>
                        </div>
                      
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold" :class="statusBadgeClass(a.status)">
                      {{ statusLabel(a.status) }}
                    </span>
                    <span v-if="a.missed_by" class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold text-red-700 bg-red-50 ring-1 ring-red-100">{{ t('appointments.missedBy') }}: {{ missedByLabel(a.missed_by) }}</span>
                    <span
                      v-if="isUpcoming(a)"
                      class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-white text-gray-700 ring-1 ring-gray-200"
                    >
                      {{ t('appointments.upcoming') }}
                    </span>
                  </div>

                </div>

                <div class="flex items-center gap-2 md:justify-end">
                  <Link
                    v-if="String(a.status).toLowerCase() === 'confirmed' && String(a.session_status).toLowerCase() === 'active' && canJoinCall(a)"
                    :href="route('appointments.video_call.show', a.id)"
                    class="inline-flex items-center gap-2 justify-center px-5 py-2.5 rounded-xl border-0 text-base font-bold shadow-md transition focus:outline-none focus:ring-2 focus:ring-offset-2 bg-gradient-to-r from-[#af5166] to-[#5997ac] text-white hover:from-[#af5166]/90 hover:to-[#5997ac]/90 focus:ring-[#af5166] scale-105 hover:scale-110 active:scale-100 cursor-pointer"
                    style="box-shadow: 0 4px 18px rgba(89,151,172,0.13);"
                  >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M15 10l4.553-2.276A1 1 0 0 1 21 8.618v6.764a1 1 0 0 1-1.447.894L15 14M4 6h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z"/></svg>
                    {{ t('appointments.joinCall') }}
                  </Link>

                  <button
                    v-else-if="String(a.status).toLowerCase() === 'confirmed' && String(a.session_status).toLowerCase() === 'active'"
                    type="button"
                    class="inline-flex items-center gap-2 justify-center px-5 py-2.5 rounded-xl border-0 text-base font-bold shadow-md transition focus:outline-none focus:ring-2 focus:ring-offset-2 bg-gray-200 text-gray-400 cursor-not-allowed pointer-events-none"
                    style="box-shadow: 0 4px 18px rgba(89,151,172,0.13);"
                    aria-disabled="true"
                  >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M15 10l4.553-2.276A1 1 0 0 1 21 8.618v6.764a1 1 0 0 1-1.447.894L15 14M4 6h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z"/></svg>
                    {{ t('appointments.joinCall') }}
                  </button>

                  <!-- Report icon moved to action area for clearer placement -->
                  <button
                    v-if="authUser && String(authUser.role || '').toUpperCase() === 'PATIENT'"
                    @click.prevent="openReportFromAppointment(a)"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-full bg-white text-red-600 shadow border border-gray-100 hover:scale-105 transition ml-2"
                    :title="t('appointments.reportPsychologist')"
                    :aria-label="t('appointments.reportPsychologist')"
                  >
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                      <path class="fill-current" d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                      <rect x="10.5" y="7" width="3" height="7" rx="0.6" class="fill-white stroke-red-600" stroke-width="0.9" />
                      <circle class="fill-white stroke-red-600" cx="12" cy="16.5" r="1.4" stroke-width="0.9" />
                    </svg>
                  </button>

                  <button
                    v-if="canPay(a)"
                    type="button"
                    @click="payAndConfirm(a)"
                    class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-[#af5166] text-white text-sm font-semibold hover:opacity-90 transition disabled:opacity-60 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#af5166]/30"
                    :disabled="confirmingId === a.id"
                  >
                    {{ confirmingId === a.id ? t('appointments.processing') : t('appointments.payConfirm') }}
                  </button>

                  <button
                    v-if="canCancel(a)"
                    type="button"
                    @click="cancelAppointment(a)"
                    class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-white border border-red-200 text-red-700 text-sm font-semibold hover:bg-red-50 transition disabled:opacity-60 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-200"
                    :disabled="cancelingId === a.id"
                  >
                    {{ cancelingId === a.id ? t('appointments.cancelling') : t('appointments.cancel') }}
                  </button>
                </div>
              </div>

              <p v-if="a.cancellation_payment_pending" class="mt-2 text-sm text-amber-800">
                {{ t('appointments.cancelPaymentPending') }}
              </p>

              <div class="mt-2 text-sm text-gray-700">
                <div class="mt-3 rounded-2xl border border-gray-200 bg-gray-50 -ml-1 -mr-3 md:-ml-2 md:-mr-4 px-4 md:px-5 py-4">
                  <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div>
                      <div class="text-xs font-semibold text-gray-500">{{ t('appointments.date') }}</div>
                      <div class="mt-1 text-sm font-semibold text-gray-900">{{ formatDate(a.scheduled_start) || '—' }}</div>
                      <div class="mt-0.5 text-xs text-gray-500">{{ formatDateTime(a.scheduled_start) ? t('appointments.starts') + ' ' + formatTime(a.scheduled_start) : '' }}</div>
                    </div>

                    <div>
                      <div class="text-xs font-semibold text-gray-500">{{ t('appointments.time') }}</div>
                      <div class="mt-1 inline-flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full bg-white px-3 py-1 text-sm font-semibold text-gray-900 ring-1 ring-gray-200">{{ formatTime(a.scheduled_start) || '—' }} – {{ formatTime(a.scheduled_end) || '—' }}</span>
                            <!-- duration badge removed per design -->
                      </div>
                      <div class="mt-1 text-xs text-gray-500">{{ t('appointments.localTime') }}</div>
                    </div>

                    <div>
                      <div class="text-xs font-semibold text-gray-500">{{ t('appointments.price') }}</div>
                      <div class="mt-1">
                        <span v-if="a.price != null" class="inline-flex items-center rounded-full bg-white px-3 py-1 text-sm font-bold text-gray-900 ring-1 ring-gray-200">{{ Number(a.price).toFixed(2) }} {{ a.currency || 'TND' }}</span>
                        <span v-else class="text-sm font-semibold text-gray-900">—</span>
                      </div>
                      <div v-if="a.reference" class="mt-2 text-xs text-gray-500">{{ t('appointments.ref') }}:
                        <span class="inline-flex items-center rounded-md bg-white px-2 py-0.5 font-mono text-[11px] text-gray-700 ring-1 ring-gray-200">{{ a.reference }}</span>
                      </div>
                    </div>

                    <div>
                      <div class="text-xs font-semibold text-gray-500">{{ t('appointments.bookedFor') }}</div>
                      <div class="mt-1 text-sm font-semibold text-gray-900">{{ appointmentForName(a) }}</div>
                      <div class="mt-0.5 text-xs text-gray-500">{{ appointmentForMeta(a) }}</div>
                    </div>
                  </div>
                </div>
              </div>

            </div>
          </div>
        </TransitionGroup>
        <!-- Pagination controls -->
        <div v-if="appointmentsList.length > pageSize" class="mt-6 flex items-center justify-between">
          <div class="text-sm text-gray-600">{{ t('appointments.showing') }} {{ (currentPage - 1) * pageSize + 1 }} - {{ Math.min(currentPage * pageSize, appointmentsList.length) }} {{ t('appointments.of') }} {{ appointmentsList.length }}</div>
          <div class="inline-flex items-center gap-2">
            <button
              @click="currentPage = Math.max(1, currentPage - 1)"
              :disabled="currentPage === 1"
              class="px-3 py-1 rounded-full bg-white border shadow-sm text-sm disabled:opacity-50"
              :aria-label="t('appointments.previousPage')"
            >
              ‹
            </button>

            <div class="inline-flex items-center gap-2">
              <template v-for="item in pagesToShow" :key="String(item)">
                <button
                  v-if="typeof item === 'number'"
                  @click="currentPage = item"
                  :aria-current="currentPage === item ? 'page' : null"
                  :class="[
                    'px-3 py-1 rounded-full text-sm shadow-sm border transition-all',
                    currentPage === item ? 'text-white' : 'text-gray-700 bg-white'
                  ]"
                  :style="currentPage === item ? { backgroundColor: 'rgb(89 151 172 / var(--tw-bg-opacity, 1))', boxShadow: '0 6px 18px rgba(89,151,172,0.18)', transform: 'translateY(-1px)' } : {}"
                >
                  {{ item }}
                </button>

                <span v-else class="text-gray-400 px-2">…</span>
              </template>
            </div>

            <button
              @click="currentPage = Math.min(totalPages, currentPage + 1)"
              :disabled="currentPage === totalPages"
              class="px-3 py-1 rounded-full bg-white border shadow-sm text-sm disabled:opacity-50"
              :aria-label="t('appointments.nextPage')"
            >
              ›
            </button>
          </div>
        </div>
      </div>

      <div class="sm:hidden mt-8">
        <Link
          :href="route('services.consultation')"
          class="inline-flex items-center justify-center px-4 py-2 rounded-md bg-white border border-gray-200 text-gray-700 text-sm font-medium hover:bg-gray-100 transition"
        >
          {{ t('appointments.bookNew') }}
        </Link>
      </div>
    </div>
  </div>

  <Footer />
  <ReportModal :show="showReportModal" :profile="reportProfile" :authUser="authUser" @close="showReportModal=false" @sent="() => { showReportModal=false }" />
</template>

<style scoped>
[dir="rtl"] {
  text-align: right;
}

.list-enter-active,
.list-leave-active {
  transition: opacity 180ms ease, transform 180ms ease;
}

.list-enter-from,
.list-leave-to {
  opacity: 0;
  transform: translateY(8px);
}
</style>