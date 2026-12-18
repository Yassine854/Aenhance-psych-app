<script setup>
import { catalogLabel } from '@/utils/psychologistCatalog'
import { Head, Link } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { computed, onMounted, ref, onBeforeUnmount, nextTick, reactive, watch } from "vue";
import Navbar from "@/Components/Navbar.vue";
import Footer from "@/Components/Footer.vue";
import ReportModal from '@/Components/ReportModal.vue'
import { resolveStorageUrl } from '@/utils/storage'

const props = defineProps({
  canLogin: { type: Boolean },
  canRegister: { type: Boolean },
  authUser: { type: Object },
  profiles: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();

const cardAccents = [
  "from-[#5997ac]/20 via-white to-[#e8b4b8]/25",
  "from-[#af5166]/15 via-white to-[#5997ac]/20",
  "from-[#f4efe6] via-white to-[#5997ac]/15",
];
const selectingProfile = ref(null);
const bioProfile = ref(null);
const bioDialog = ref(null);

function biography(profile) {
  return profile?.bio?.trim() || "";
}

function openBiography(profile) {
  bioProfile.value = profile;
  bioDialog.value.showModal();
}

function setLang(lang) {
  locale.value = lang;
  localStorage.setItem("locale", lang);

  if (lang === "ar") {
    document.documentElement.setAttribute("dir", "rtl");
    document.documentElement.setAttribute("lang", "ar");
  } else {
    document.documentElement.setAttribute("dir", "ltr");
    document.documentElement.setAttribute("lang", lang);
  }
}

onMounted(() => {
  const savedLang = localStorage.getItem("locale") || locale.value;
  setLang(savedLang);
});

const dayNames = computed(() => {
  if (locale.value === "fr") {
    return ["Dimanche", "Lundi", "Mardi", "Mercredi", "Jeudi", "Vendredi", "Samedi"]; 
  }
  if (locale.value === "ar") {
    return ["الأحد", "الإثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"]; 
  }
  return ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"]; 
});

function fullName(profile) {
  const first = (profile?.first_name || "").trim();
  const last = (profile?.last_name || "").trim();
  const combined = `${first} ${last}`.trim();
  return combined || profile?.user?.name || profile?.user?.email || t("services.consultation.unknownName");
}

function avatarUrl(profile) {
  return resolveStorageUrl(profile?.profile_image_url) || null;
}

function initials(profile) {
  const source = fullName(profile);
  const parts = source.split(/\s+/).filter(Boolean);
  const letters = parts.slice(0, 2).map((p) => (p[0] || "").toUpperCase()).join("");
  return letters || "A";
}

function formatTime(timeStr) {
  if (!timeStr || typeof timeStr !== "string") return "";
  return timeStr.slice(0, 5);
}

function formatPrice(value) {
  if (value === null || value === undefined || value === "") return t("services.consultation.priceUnknown");
  const num = Number(value);
  if (Number.isNaN(num)) return String(value);
  return `${num.toFixed(2)} TND`;
}

function availabilityLines(profile) {
  const items = Array.isArray(profile?.availabilities) ? profile.availabilities : [];
  if (!items.length) return [];

  return items.slice(0, 3).map((slot) => {
    const day = dayNames.value[slot.day_of_week] ?? "";
    const start = formatTime(slot.start_time);
    const end = formatTime(slot.end_time);
    return `${day} · ${start}–${end}`;
  });
}

function availabilityDays(profile) {
  const items = Array.isArray(profile?.availabilities) ? profile.availabilities : [];
  const seen = new Set();
  const days = [];
  for (const slot of items) {
    const idx = Number(slot.day_of_week);
    if (Number.isNaN(idx)) continue;
    const name = dayNames.value[idx] ?? null;
    if (name && !seen.has(name)) {
      seen.add(name);
      days.push(name);
    }
  }
  return days;
}

function languageLabel(lang) {
  const v = String(lang || '').toLowerCase();
  if (locale.value === 'fr') {
    if (v === 'english') return 'Anglais';
    if (v === 'french') return 'Français';
    if (v === 'arabic') return 'Arabe';
  }
  if (locale.value === 'ar') {
    if (v === 'english') return 'الإنجليزية';
    if (v === 'french') return 'الفرنسية';
    if (v === 'arabic') return 'العربية';
  }
  if (v === 'english') return 'English';
  if (v === 'french') return 'French';
  if (v === 'arabic') return 'Arabic';
  return String(lang || '').trim();
}

function languagesFor(profile) {
  const langs = Array.isArray(profile?.languages) ? profile.languages : [];
  return langs.map(languageLabel).filter(Boolean);
}

function specialisationsFor(profile) {
  const items = Array.isArray(profile?.specialisations) ? profile.specialisations : [];
  return items
    .map((s) => catalogLabel(s, locale.value).trim())
    .filter(Boolean);
}

function expertisesFor(profile) {
  const items = Array.isArray(profile?.expertises) ? profile.expertises : [];
  return items
    .map((e) => catalogLabel(e, locale.value).trim())
    .filter(Boolean);
}

function ratingStats(profile) {
  // Try common shapes: session_ratings array of { rating }, or numeric avg/count fields
  const arr = Array.isArray(profile?.session_ratings) ? profile.session_ratings : (Array.isArray(profile?.ratings) ? profile.ratings : []);
  if (arr.length) {
    const sum = arr.reduce((s, r) => s + (Number(r?.rating) || 0), 0);
    const avg = sum / arr.length;
    return { avg, count: arr.length };
  }

  const avgField = profile?.rating_average ?? profile?.rating_avg ?? profile?.avg_rating ?? null;
  const countField = profile?.ratings_count ?? profile?.session_ratings_count ?? profile?.rating_count ?? null;
  if (avgField != null || countField != null) {
    return { avg: avgField != null ? Number(avgField) || 0 : null, count: Number(countField) || 0 };
  }

  return { avg: null, count: 0 };
}

function formatRating(profile) {
  const s = ratingStats(profile);
  return s.avg != null ? Number(s.avg).toFixed(1) : '';
}

function ratingCount(profile) {
  return ratingStats(profile).count || 0;
}

function starType(profile, i) {
  const avg = Number(ratingStats(profile).avg || 0);
  if (avg >= i) return 'full';
  if (avg >= i - 0.5) return 'half';
  return 'empty';
}

function selectHref(profile) {
  const bookUrl = route('appointments.book', profile?.id);

  const role = String(props.authUser?.role || '').toUpperCase();
  if (props.authUser && role === 'PATIENT') {
    return bookUrl;
  }
  if (props.authUser) {
    return route('dashboard');
  }

  const target = props.canLogin ? route('login') : route('register');
  const params = new URLSearchParams();
  params.set('redirect', bookUrl);
  return `${target}?${params.toString()}`;
}

// Report modal state
const showReportModal = ref(false)
const reportProfile = ref(null)

// Filter state
const filterOpen = ref(false)
const filters = reactive({
  specialisations: new Set(),
  expertises: new Set(),
  languages: new Set(),
  days: new Set(),
  priceMin: null,
  priceMax: null,
  ratingMin: null,
})

function toggleFilter() {
  filterOpen.value = !filterOpen.value
}

function resetFilters() {
  filters.specialisations = new Set()
  filters.expertises = new Set()
  filters.languages = new Set()
  filters.days = new Set()
  filters.priceMin = null
  filters.priceMax = null
  filters.ratingMin = null
}

function toggleSet(setRef, value) {
  if (!setRef || typeof setRef.has !== 'function') return
  if (setRef.has(value)) setRef.delete(value)
  else setRef.add(value)
}

const allSpecialisations = computed(() => {
  const s = new Set()
  for (const p of props.profiles || []) {
    for (const v of specialisationsFor(p)) s.add(v)
  }
  return Array.from(s).sort()
})

const allExpertises = computed(() => {
  const s = new Set()
  for (const p of props.profiles || []) {
    for (const v of expertisesFor(p)) s.add(v)
  }
  return Array.from(s).sort()
})

const allLanguages = computed(() => {
  const s = new Set()
  for (const p of props.profiles || []) {
    for (const v of languagesFor(p)) s.add(v)
  }
  return Array.from(s).sort()
})

const allDays = computed(() => {
  const s = new Set()
  for (const p of props.profiles || []) {
    for (const d of availabilityDays(p)) s.add(d)
  }
  return Array.from(s)
})

const priceBounds = computed(() => {
  let min = Infinity, max = -Infinity
  for (const p of props.profiles || []) {
    const v = Number(p?.price_per_session)
    if (!Number.isFinite(v)) continue
    min = Math.min(min, v)
    max = Math.max(max, v)
  }
  if (!Number.isFinite(min)) min = 0
  if (!Number.isFinite(max)) max = 0
  return { min, max }
})

// initialize price filters if not set
onMounted(() => {
  if (filters.priceMin == null) filters.priceMin = priceBounds.value.min
  if (filters.priceMax == null) filters.priceMax = priceBounds.value.max
})

const drawerSideClass = computed(() => (locale.value === 'ar' ? 'right-0 translate-x-full' : 'left-0 -translate-x-full'))
const drawerRounded = computed(() => (locale.value === 'ar' ? 'rounded-l-lg' : 'rounded-r-lg'))

const filteredProfiles = computed(() => {
  const list = props.profiles || []
  return list.filter((p) => {
    // specialisations
    if (filters.specialisations.size) {
      const vals = specialisationsFor(p)
      const ok = Array.from(filters.specialisations).every((f) => vals.includes(f))
      if (!ok) return false
    }
    // expertises
    if (filters.expertises.size) {
      const vals = expertisesFor(p)
      const ok = Array.from(filters.expertises).every((f) => vals.includes(f))
      if (!ok) return false
    }
    // languages
    if (filters.languages.size) {
      const vals = languagesFor(p)
      const ok = Array.from(filters.languages).every((f) => vals.includes(f))
      if (!ok) return false
    }
    // days
    if (filters.days.size) {
      const vals = availabilityDays(p)
      const ok = Array.from(filters.days).every((f) => vals.includes(f))
      if (!ok) return false
    }
    // price
    const price = Number(p?.price_per_session)
    if (Number.isFinite(price)) {
      if (filters.priceMin != null && price < Number(filters.priceMin)) return false
      if (filters.priceMax != null && price > Number(filters.priceMax)) return false
    }

      // rating filter (minimum average rating)
      if (filters.ratingMin != null) {
        const avg = Number(ratingStats(p).avg ?? p?.rating_average ?? 0) || 0
        if (avg < Number(filters.ratingMin)) return false
      }
    return true
  })
})

function openReport(profile) {
  reportProfile.value = profile
  showReportModal.value = true
}

function onReportSent(data) {
  // optionally handle after-send actions
}

// Carousel / swipe state and handlers
const carousel = ref(null)
const isDragging = ref(false)
const showLeft = ref(false)
const showRight = ref(false)
const rtlScroll = ref(null)
const rtlFactor = ref(1)
let dragStartX = 0
let dragStartScroll = 0

function isRtlDocument() {
  return document?.documentElement?.getAttribute('dir') === 'rtl'
}

function detectRtlScrollEdges() {
  if (typeof document === 'undefined') return null

  const outer = document.createElement('div')
  outer.style.width = '100px'
  outer.style.height = '100px'
  outer.style.overflow = 'scroll'
  outer.style.direction = 'rtl'
  outer.style.visibility = 'hidden'
  outer.style.position = 'absolute'
  outer.style.top = '-9999px'

  const inner = document.createElement('div')
  inner.style.width = '200px'
  inner.style.height = '100px'
  outer.appendChild(inner)
  document.body.appendChild(outer)

  const max = Math.max(0, outer.scrollWidth - outer.clientWidth)
  const rightEdge = Number(outer.scrollLeft || 0)

  outer.scrollLeft = -999999
  const minVal = Number(outer.scrollLeft || 0)

  outer.scrollLeft = 999999
  const maxVal = Number(outer.scrollLeft || 0)

  document.body.removeChild(outer)

  // The opposite edge is the extreme farthest from the initial (right edge) value.
  const leftEdge = Math.abs(minVal - rightEdge) > Math.abs(maxVal - rightEdge) ? minVal : maxVal
  const factor = Math.sign(rightEdge - leftEdge) || 1

  return { leftEdge: leftEdge / max, rightEdge: rightEdge / max, factor }
}

function getPhysicalEdgeDistances(el) {
  if (!el) return null
  const max = Math.max(0, (el.scrollWidth || 0) - (el.clientWidth || 0))
  const sl = Number(el.scrollLeft || 0)
  if (!isRtlDocument()) {
    const distLeft = Math.min(Math.max(sl, 0), max)
    return { max, distLeft, distRight: max - distLeft }
  }

  const edges = rtlScroll.value
  if (!edges) return null

  const distLeft = Math.min(Math.abs(sl - edges.leftEdge * max), max)
  const distRight = Math.min(Math.abs(sl - edges.rightEdge * max), max)
  return { max, distLeft, distRight }
}

function scrollToStart() {
  const el = carousel.value
  if (!el) return

  if (!isRtlDocument()) {
    el.scrollLeft = 0
    return
  }

  if (rtlScroll.value) {
    el.scrollLeft = rtlScroll.value.rightEdge * (el.scrollWidth - el.clientWidth)
  }
}

function onPointerDown(e) {
  if (e.button !== 0 || e.target.closest('a, button')) return
  isDragging.value = true
  dragStartX = e.pageX
  dragStartScroll = carousel.value?.scrollLeft || 0
  if (carousel.value) carousel.value.classList.add('cursor-grabbing')
  // update arrow visibility when user begins dragging
  updateArrows()
}

function onPointerMove(e) {
  if (!isDragging.value || !carousel.value) return
  const walk = e.pageX - dragStartX
  carousel.value.scrollLeft = dragStartScroll - walk
}

function onPointerUp() {
  isDragging.value = false
  if (carousel.value) carousel.value.classList.remove('cursor-grabbing')
  // ensure arrows update after drag completes
  setTimeout(updateArrows, 50)
}

function scrollByAmount(amount) {
  if (!carousel.value) return
  const el = carousel.value
  let left = amount

  if (isRtlDocument()) {
    // Translate “physical” movement (right = +, left = -) to actual scrollLeft.
    left = amount * (rtlFactor.value || 1)
  }

  const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
  el.scrollBy({ left, behavior })
}

function scrollNext() {
  if (!carousel.value) return
  const w = carousel.value.clientWidth || 600
  scrollByAmount(Math.round(w * 0.75))
  setTimeout(updateArrows, 300)
}

function scrollPrev() {
  if (!carousel.value) return
  const w = carousel.value.clientWidth || 600
  scrollByAmount(-Math.round(w * 0.75))
  setTimeout(updateArrows, 300)
}

function updateArrows() {
  if (!carousel.value) return
  const edges = getPhysicalEdgeDistances(carousel.value)
  if (!edges) return

  const threshold = 24
  const atLeftEdge = edges.distLeft <= threshold
  const atRightEdge = edges.distRight <= threshold

  // Left arrow should only show if we can scroll further left.
  showLeft.value = !atLeftEdge
  // Right arrow should only show if we can scroll further right.
  showRight.value = !atRightEdge
}

function onKeydown(e) {
  if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return
  e.preventDefault()
  if (e.key === 'ArrowRight') scrollNext()
  if (e.key === 'ArrowLeft') scrollPrev()
}

watch(filteredProfiles, updateArrows, { flush: 'post' })

onMounted(async () => {
  rtlScroll.value = isRtlDocument() ? detectRtlScrollEdges() : null
  rtlFactor.value = rtlScroll.value?.factor || 1
  await nextTick()
  scrollToStart()
  updateArrows()
  requestAnimationFrame(updateArrows)
  setTimeout(updateArrows, 60)
  window.addEventListener('resize', updateArrows)
})

onBeforeUnmount(() => {
  window.removeEventListener('resize', updateArrows)
})
</script>

<template>
  <Head :title="t('pageTitles.consultation')" />

  <Navbar :canLogin="canLogin" :canRegister="canRegister" :authUser="authUser" />

  <!-- Banner Section -->
  <div class="relative w-full h-[180px] overflow-hidden">
    <div
      class="absolute inset-0 bg-cover bg-center"
      style="background-image: url('/storage/banners/banner1.jpg')"
    >
      <div class="absolute inset-0 bg-gradient-to-r from-[#5997ac]/80 to-[#e8b4b8]/80"></div>
    </div>

    <div class="relative h-full flex flex-col justify-center container mx-auto px-4 sm:px-6 lg:px-8">
      <h1 class="text-3xl md:text-4xl font-bold text-white mb-3">
        {{ t("services.consultation.banner.title") }}
      </h1>
      <div class="flex items-center gap-2 text-white text-sm">
        <Link :href="route('home')" class="hover:underline">{{ t("services.consultation.banner.home") }}</Link>
        <span>»</span>
        <Link :href="route('services.index')" class="hover:underline">{{ t("services.consultation.banner.services") }}</Link>
        <span>»</span>
        <span>{{ t("services.consultation.banner.current") }}</span>
      </div>
    </div>
  </div>

  <!-- Content -->
  <div class="bg-gray-50 py-12 md:py-16">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
      <div class="mb-8 flex items-start gap-4 w-full justify-between">
        <div class="flex-1 flex justify-start">
          <Link
            :href="route('services.index')"
            class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-white border border-gray-200 text-gray-700 text-sm font-semibold hover:bg-gray-50 transition focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-300"
          >
            {{ t("services.consultation.back") }}
          </Link>
        </div>

        <div class="flex-1 flex justify-end">
          <!-- Filter button on the right -->
          <button
            @click="toggleFilter"
            type="button"
            class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white border border-gray-200 text-gray-700 text-sm font-semibold hover:bg-gray-50 transition focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-300"
          >
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-[#5997ac]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M22 3H2l8 9v5l4 4v-9z" />
            </svg>
            {{ t('services.consultation.filter') || 'Filter' }}
          </button>
        </div>
      </div>

      <!-- Information visible before selecting a psychologist or booking. -->
      <section class="mb-8 rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-semibold text-[#5997ac] mb-3">{{ t('consultationConsent.title') }}</h2>
        <div class="space-y-2 text-sm text-gray-700 leading-relaxed">
          <p>{{ t('consultationConsent.limitations') }}</p>
          <p>{{ t('consultationConsent.privacy') }}</p>
          <p>{{ t('consultationConsent.setting') }}</p>
          <p class="font-medium">{{ t('consultationConsent.emergency') }}</p>
        </div>
      </section>

      <div v-if="!profiles.length" class="bg-white border border-gray-200 rounded-lg shadow-sm p-6 text-gray-700">
        {{ t("services.consultation.empty") }}
      </div>

      <div v-else class="relative">
        <!-- Left Arrow -->
        <button
          v-show="showLeft"
          @click.prevent="scrollPrev"
          aria-label="Previous"
          class="absolute left-2 top-1/2 -translate-y-1/2 z-30 w-10 h-10 rounded-full shadow-lg bg-white/95 text-[#5997ac] flex items-center justify-center hover:bg-[#5997ac] hover:text-white transition"
        >
          <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 18l-6-6 6-6" />
          </svg>
        </button>

        <!-- Right Arrow -->
        <button
          v-show="showRight"
          @click.prevent="scrollNext"
          aria-label="Next"
          class="absolute right-2 top-1/2 -translate-y-1/2 z-30 w-10 h-10 rounded-full shadow-lg bg-white/95 text-[#5997ac] flex items-center justify-center hover:bg-[#5997ac] hover:text-white transition"
        >
          <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </button>

        <!-- Horizontal scroll/carousel -->
        <div
          ref="carousel"
          tabindex="0"
          class="flex snap-x snap-mandatory gap-5 overflow-x-auto overflow-y-hidden px-4 py-6"
          style="-ms-overflow-style: none; scrollbar-width: none;"
          @scroll.passive="updateArrows"
          @keydown.self="onKeydown"
          @mousedown="onPointerDown"
          @mousemove="onPointerMove"
          @mouseup="onPointerUp"
          @mouseleave="onPointerUp"
        >
          <article
            v-for="(profile, index) in filteredProfiles"
            :key="profile.id"
            class="consultation-card relative flex w-[min(21rem,100%)] shrink-0 snap-start flex-col overflow-hidden rounded-[28px] border border-slate-200 bg-white shadow-sm"
            :class="{ 'is-selecting': selectingProfile === profile.id }"
          >
            <header
              class="relative bg-gradient-to-br p-5"
              :class="cardAccents[index % cardAccents.length]"
            >
              <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(255,255,255,.85),transparent_55%)]"></div>
              <div class="relative flex items-center gap-4">
                <div class="h-20 w-20 shrink-0 overflow-hidden rounded-[24px] bg-white/80 shadow-md ring-1 ring-white/80">
                  <img
                    v-if="avatarUrl(profile)"
                    :src="avatarUrl(profile)"
                    :alt="fullName(profile)"
                    loading="lazy"
                    class="consultation-avatar h-full w-full object-cover"
                  />
                  <div v-else class="flex h-full w-full items-center justify-center bg-[#5997ac]/10 text-2xl font-bold text-slate-700">
                    {{ initials(profile) }}
                  </div>
                </div>
                <div class="min-w-0 flex-1">
                  <h3 dir="auto" class="text-lg font-semibold leading-snug text-slate-900 [overflow-wrap:anywhere]">
                    {{ fullName(profile) }}
                  </h3>
                  <span
                    v-if="profile.is_approved"
                    class="mt-2 inline-flex rounded-full bg-white/90 px-2.5 py-1 text-xs font-semibold text-[#386e81] ring-1 ring-[#5997ac]/15"
                  >
                    {{ t("services.consultation.verified") }}
                  </span>
                </div>
                <button
                  v-if="String(authUser?.role || '').toUpperCase() === 'PATIENT'"
                  type="button"
                  class="self-start rounded-full bg-white/80 p-2 text-red-600 shadow-sm hover:bg-red-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-500"
                  :aria-label="t('services.consultation.reportPsychologist')"
                  :title="t('services.consultation.reportPsychologist')"
                  @click="openReport(profile)"
                >
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.3 3.9 2 18a2 2 0 0 0 1.7 3h16.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0ZM12 9v4m0 4h.01" />
                  </svg>
                </button>
              </div>

              <div class="relative mt-4 flex flex-wrap items-center justify-between gap-2">
                <div v-if="ratingCount(profile) > 0" class="flex items-center gap-1.5 rounded-full bg-white/85 px-2.5 py-1 text-xs text-slate-700">
                  <div class="flex items-center gap-1">
                    <svg v-for="i in 5" :key="i" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                      <defs v-if="starType(profile, i) === 'half'">
                        <linearGradient :id="'grad-'+profile.id+'-'+i" x1="0" x2="1">
                          <stop offset="0%" stop-color="#F59E0B" />
                          <stop offset="50%" stop-color="#F59E0B" />
                          <stop offset="50%" stop-color="#CBD5E1" stop-opacity="0.35" />
                          <stop offset="100%" stop-color="#CBD5E1" stop-opacity="0.35" />
                        </linearGradient>
                      </defs>

                      <path v-if="starType(profile, i) === 'full'" fill="#F59E0B" d="M12 .587l3.668 7.431L23.4 9.753l-5.7 5.557L18.836 24 12 20.201 5.164 24l1.135-8.69L.6 9.753l7.732-1.735L12 .587z"/>

                      <path v-else-if="starType(profile, i) === 'half'" :fill="'url(#grad-'+profile.id+'-'+i+')'" d="M12 .587l3.668 7.431L23.4 9.753l-5.7 5.557L18.836 24 12 20.201 5.164 24l1.135-8.69L.6 9.753l7.732-1.735L12 .587z"/>

                      <path v-else fill="none" stroke="currentColor" stroke-width="1.2" d="M12 .587l3.668 7.431L23.4 9.753l-5.7 5.557L18.836 24 12 20.201 5.164 24l1.135-8.69L.6 9.753l7.732-1.735L12 .587z"/>
                    </svg>
                  </div>
                  <span class="font-semibold">{{ formatRating(profile) }}</span>
                  <span>({{ ratingCount(profile) }})</span>
                </div>
                <bdi class="ms-auto rounded-full bg-white/90 px-3 py-1 text-sm font-semibold text-[#386e81] shadow-sm">
                  {{ formatPrice(profile.price_per_session) }}
                </bdi>
              </div>
            </header>

            <div class="flex min-w-0 flex-1 flex-col p-5">
              <div v-if="specialisationsFor(profile).length" class="flex flex-wrap gap-2">
                <span
                  v-for="label in specialisationsFor(profile)"
                  :key="`spec-${profile.id}-${label}`"
                  class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-[#af5166]/10 text-[#af5166]"
                >
                  {{ label }}
                </span>
              </div>
              <div v-if="expertisesFor(profile).length" class="mt-2 flex flex-wrap gap-2">
                <span
                  v-for="label in expertisesFor(profile)"
                  :key="`exp-${profile.id}-${label}`"
                  class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-[rgba(175,81,102,0.06)] text-[#af5166]"
                >
                  {{ label }}
                </span>
              </div>
              <div v-else class="text-xs text-gray-500">
                {{ t("services.consultation.na") }}
              </div>

              <div v-if="languagesFor(profile).length" class="mt-3 flex flex-wrap gap-2">
                <span
                  v-for="label in languagesFor(profile)"
                  :key="`lang-body-${profile.id}-${label}`"
                  class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-[#5997ac]/10 text-[#5997ac]"
                >
                  {{ label }}
                </span>
              </div>

              <div class="mt-4 rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-200/70">
                <p dir="auto" class="line-clamp-4 whitespace-pre-line text-start text-sm leading-6 text-slate-700 [overflow-wrap:anywhere]">
                  {{ biography(profile) || t("services.consultation.noBio") }}
                </p>
                <button
                  v-if="biography(profile)"
                  type="button"
                  class="mt-2 rounded text-sm font-semibold text-[#386e81] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4"
                  aria-haspopup="dialog"
                  @click="openBiography(profile)"
                >
                  {{ t("services.consultation.readBio") }}
                </button>
              </div>

              <!-- availability day chips in card body (above price/availability) -->
              <div v-if="availabilityDays(profile).length" class="mt-3 flex flex-wrap gap-2">
                <span
                  v-for="day in availabilityDays(profile)"
                  :key="`day-body-${profile.id}-${day}`"
                  class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 ring-1 ring-gray-200"
                >
                  {{ day }}
                </span>
              </div>

              <div class="mt-auto pt-5">
                <Link
                  :href="selectHref(profile)"
                  :on-start="() => selectingProfile = profile.id"
                  :on-finish="() => { if (selectingProfile === profile.id) selectingProfile = null }"
                  :aria-busy="selectingProfile === profile.id"
                  class="consultation-select inline-flex w-full items-center justify-center gap-2 rounded-full bg-[#427d91] px-4 py-3 text-sm font-semibold text-white hover:bg-[#366d80] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#427d91]"
                >
                  {{ t("services.consultation.select") }}
                  <svg class="consultation-select-arrow h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                </Link>
              </div>
            </div>
          </article>
        </div>
      </div>
    </div>
  </div>

  <Footer />
  <dialog
    ref="bioDialog"
    aria-labelledby="consultation-bio-title"
    class="consultation-bio m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-[28px] bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-900/45"
    @close="bioProfile = null"
  >
    <div class="p-6 sm:p-8">
      <div class="flex items-start justify-between gap-4">
        <h2 id="consultation-bio-title" dir="auto" class="min-w-0 text-xl font-semibold [overflow-wrap:anywhere]">
          {{ bioProfile ? fullName(bioProfile) : "" }}
        </h2>
        <form method="dialog">
          <button type="submit" autofocus class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#427d91]">
            {{ t("services.consultation.closeBio") }}
          </button>
        </form>
      </div>
      <p dir="auto" class="mt-4 whitespace-pre-line text-start text-sm leading-7 text-slate-700 [overflow-wrap:anywhere]">
        {{ biography(bioProfile) }}
      </p>
    </div>
  </dialog>
  <ReportModal :show="showReportModal" :profile="reportProfile" :authUser="authUser" @close="showReportModal=false" @sent="onReportSent" />

  <!-- Filter slide-over -->
  <div v-if="filterOpen" class="fixed inset-0 z-30">
    <div @click="filterOpen=false" class="absolute inset-0 bg-black/40 backdrop-blur-sm transition-opacity"></div>

    <aside :class="['fixed top-0 h-full w-80 bg-white shadow-xl z-40 transform transition-transform p-0 flex flex-col', locale === 'ar' ? 'left-0' : 'right-0', drawerRounded]">
      <div class="p-4 flex items-center justify-between border-b bg-white shrink-0">
        <div class="flex items-center gap-3">
          <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-[#5997ac]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 3H2l8 9v5l4 4v-9z" />
          </svg>
          <h3 class="text-sm font-semibold">{{ t('services.consultation.filtersTitle') || 'Filters' }}</h3>
        </div>
        <button @click="filterOpen=false" class="text-gray-500 hover:text-gray-700">✕</button>
      </div>

      <!-- Scrollable filter content (min-h-0 is critical for flex overflow on some browsers) -->
      <div class="p-4 overflow-y-auto flex-1 min-h-0 bg-white overscroll-contain aenhance-scrollbar">
        <!-- Specialisations -->
        <div class="mb-4">
          <div class="flex items-center gap-2 mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-[#af5166]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M20 6L9 17l-5-5" />
            </svg>
            <div class="text-xs font-medium">{{ t('services.consultation.specialisations') || 'Specialisations' }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="s in allSpecialisations"
              :key="s"
              @click.prevent="toggleSet(filters.specialisations, s)"
              :class="[filters.specialisations.has(s) ? 'bg-[#af5166]/10 text-[#af5166] ring-1 ring-[#af5166]/25' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50', 'px-3 py-1 rounded-full text-xs transition transform hover:scale-105']"
            >
              {{ s }}
            </button>
          </div>
        </div>

        <!-- Expertises -->
        <div class="mb-4">
          <div class="flex items-center gap-2 mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-[#5997ac]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 2l2 7h7l-5.5 4 2 7L12 16l-5.5 4 2-7L3 9h7z" />
            </svg>
            <div class="text-xs font-medium">{{ t('services.consultation.expertises') || 'Expertises' }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="e in allExpertises"
              :key="e"
              @click.prevent="toggleSet(filters.expertises, e)"
              :class="[filters.expertises.has(e) ? 'bg-[rgba(175,81,102,0.06)] text-[#af5166] ring-1 ring-[#af5166]/25' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50', 'px-3 py-1 rounded-full text-xs transition transform hover:scale-105']"
            >
              {{ e }}
            </button>
          </div>
        </div>

        <!-- Languages -->
        <div class="mb-4">
          <div class="flex items-center gap-2 mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 2a10 10 0 100 20 10 10 0 000-20z" />
            </svg>
            <div class="text-xs font-medium">{{ t('services.consultation.languages') || 'Languages' }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="l in allLanguages"
              :key="l"
              @click.prevent="toggleSet(filters.languages, l)"
              :class="[filters.languages.has(l) ? 'bg-[#5997ac]/10 text-[#5997ac] ring-1 ring-[#5997ac]/25' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50', 'px-3 py-1 rounded-full text-xs transition transform hover:scale-105']"
            >
              {{ l }}
            </button>
          </div>
        </div>

        <!-- Ratings -->
        <div class="mb-4">
          <div class="flex items-center gap-2 mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-yellow-500" viewBox="0 0 24 24" fill="currentColor">
              <path d="M12 .587l3.668 7.431L23.4 9.753l-5.7 5.557L18.836 24 12 20.201 5.164 24l1.135-8.69L.6 9.753l7.732-1.735L12 .587z"/>
            </svg>
            <div class="text-xs font-medium">{{ t('services.consultation.ratings') || 'Ratings' }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              @click.prevent="filters.ratingMin = null"
              :class="[filters.ratingMin == null ? 'bg-white border border-gray-200 text-gray-700 ring-1 ring-gray-200' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50', 'px-3 py-1 rounded-full text-xs transition transform hover:scale-105']"
            >
              Any
            </button>
            <button
              v-for="r in [5,4,3,2,1]"
              :key="r"
              @click.prevent="filters.ratingMin = r"
              :class="[filters.ratingMin === r ? 'bg-yellow-100 text-yellow-600 ring-1 ring-yellow-200' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50', 'px-3 py-1 rounded-full text-xs transition transform hover:scale-105']"
            >
              <span class="inline-flex items-center gap-1">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-yellow-400" viewBox="0 0 24 24" fill="currentColor">
                  <path d="M12 .587l3.668 7.431L23.4 9.753l-5.7 5.557L18.836 24 12 20.201 5.164 24l1.135-8.69L.6 9.753l7.732-1.735L12 .587z"/>
                </svg>
                {{ r }}+
              </span>
            </button>
          </div>
        </div>

        <!-- Days -->
        <div class="mb-4">
          <div class="flex items-center gap-2 mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="4" width="18" height="18" rx="2" />
            </svg>
            <div class="text-xs font-medium">{{ t('services.consultation.days') || 'Days' }}</div>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="d in allDays"
              :key="d"
              @click.prevent="toggleSet(filters.days, d)"
              :class="[filters.days.has(d) ? 'bg-gray-100 text-gray-700 ring-1 ring-gray-200' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50', 'px-3 py-1 rounded-full text-xs transition transform hover:scale-105']"
            >
              {{ d }}
            </button>
          </div>
        </div>

        <!-- Price -->
        <div class="mb-4">
          <div class="flex items-center gap-2 mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-yellow-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 1v22" />
              <path d="M17 5H7a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2z" />
            </svg>
            <div class="text-xs font-medium">{{ t('services.consultation.price') || 'Price (TND)' }}</div>
          </div>

          <div class="flex items-center gap-2 mb-2">
            <input type="number" class="w-1/2 px-2 py-1 border rounded" v-model.number="filters.priceMin" :min="priceBounds.min" :max="priceBounds.max" />
            <input type="number" class="w-1/2 px-2 py-1 border rounded" v-model.number="filters.priceMax" :min="priceBounds.min" :max="priceBounds.max" />
          </div>
          <div>
            <input type="range" :min="priceBounds.min" :max="priceBounds.max" v-model.number="filters.priceMax" class="w-full" />
          </div>
        </div>
      </div>

      <!-- Fixed footer actions (always reachable) -->
      <div class="p-4 border-t bg-white shrink-0">
        <div class="flex items-center gap-2">
          <button @click.prevent="filterOpen=false" class="flex-1 px-4 py-2 bg-[#5997ac] text-white rounded-lg font-semibold">{{ t('services.consultation.apply') || 'Apply' }}</button>
          <button @click.prevent="resetFilters" class="px-4 py-2 bg-white border border-gray-200 rounded-lg">{{ t('services.consultation.clear') || 'Clear' }}</button>
        </div>
      </div>
    </aside>
  </div>
</template>

<style scoped>
.consultation-card.is-selecting {
  border-color: #5997ac;
  box-shadow: 0 0 0 3px rgb(89 151 172 / 22%);
}

.consultation-card::after {
  position: absolute;
  z-index: 1;
  inset: 0;
  pointer-events: none;
  content: "";
  background: linear-gradient(120deg, transparent 30%, rgb(255 255 255 / 45%) 48%, transparent 65%);
  transform: translateX(-110%);
}

@media (prefers-reduced-motion: no-preference) {
  .consultation-card {
    transition: transform 220ms ease, box-shadow 220ms ease, border-color 220ms ease;
  }

  .consultation-avatar,
  .consultation-select,
  .consultation-select-arrow {
    transition: transform 220ms ease, translate 220ms ease, background-color 220ms ease;
  }

  .consultation-card:focus-within,
  .consultation-card.is-selecting {
    transform: translateY(-4px);
  }

  .consultation-card.is-selecting::after {
    animation: consultation-shine 620ms ease-out;
  }

  .consultation-select:active {
    transform: scale(.97);
  }

  .consultation-select:focus-visible .consultation-select-arrow {
    translate: 3px 0;
  }

  .consultation-select:dir(rtl):focus-visible .consultation-select-arrow {
    translate: -3px 0;
  }

  .consultation-bio[open] {
    animation: consultation-bio-in 200ms ease-out;
  }
}

@media (hover: hover) and (prefers-reduced-motion: no-preference) {
  .consultation-card:hover {
    box-shadow: 0 14px 22px -14px rgb(15 23 42 / 32%);
    transform: translateY(-5px);
  }

  .consultation-card:hover .consultation-avatar {
    transform: scale(1.08);
  }

  .consultation-card:hover::after {
    animation: consultation-shine 720ms ease-out;
  }

  .consultation-select:hover .consultation-select-arrow {
    translate: 3px 0;
  }

  .consultation-select:dir(rtl):hover .consultation-select-arrow {
    translate: -3px 0;
  }
}

@keyframes consultation-shine {
  to { transform: translateX(110%); }
}

@keyframes consultation-bio-in {
  from { opacity: 0; transform: translateY(8px) scale(.98); }
  to { opacity: 1; transform: none; }
}

/* Custom scrollbar for the filter drawer */
.aenhance-scrollbar {
  scrollbar-width: thin;
  scrollbar-color: rgb(89 151 172 / 1) rgba(0, 0, 0, 0.08);
}

.aenhance-scrollbar::-webkit-scrollbar {
  width: 10px;
}

.aenhance-scrollbar::-webkit-scrollbar-track {
  background: rgba(0, 0, 0, 0.06);
  border-radius: 9999px;
}

.aenhance-scrollbar::-webkit-scrollbar-thumb {
  --tw-bg-opacity: 1;
  background-color: rgb(89 151 172 / var(--tw-bg-opacity, 1));
  border-radius: 9999px;
  border: 3px solid transparent;
  background-clip: content-box;
}

.aenhance-scrollbar::-webkit-scrollbar-thumb:hover {
  --tw-bg-opacity: 0.9;
}
</style>
