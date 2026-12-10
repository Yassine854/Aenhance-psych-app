<script setup>
import { Head } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { ref, onMounted } from "vue";
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';

defineProps({
  canLogin: { type: Boolean },
  canRegister: { type: Boolean },
  authUser: { type: Object },
});

const { t, tm, locale } = useI18n();
const openAccordion = ref(null);

// Toggle accordion
function toggleAccordion(index) {
  if (openAccordion.value === index) {
    openAccordion.value = null;
  } else {
    openAccordion.value = index;
  }
}

// Set language
function setLang(lang) {
  locale.value = lang;
  localStorage.setItem("locale", lang);
  
  if (lang === 'ar') {
    document.documentElement.setAttribute('dir', 'rtl');
    document.documentElement.setAttribute('lang', 'ar');
  } else {
    document.documentElement.setAttribute('dir', 'ltr');
    document.documentElement.setAttribute('lang', lang);
  }
}

// Load saved language
onMounted(() => {
  const savedLang = localStorage.getItem("locale") || locale.value;
  setLang(savedLang);
});
</script>

<template>
  <Head :title="t('pageTitles.faq')" />

  <Navbar 
    :canLogin="canLogin" 
    :canRegister="canRegister" 
    :authUser="authUser" 
  />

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
        {{ t('faq.banner.title') }}
      </h1>
      <div class="flex items-center gap-2 text-white text-sm">
        <a href="/" class="hover:underline">{{ t('faq.banner.home') }}</a>
        <span>»</span>
        <span>{{ t('faq.banner.support') }}</span>
        <span>»</span>
        <span>{{ t('faq.banner.current') }}</span>
      </div>
    </div>
  </div>

  <!-- Main Content Section -->
  <div class="bg-gray-50 py-12 md:py-16">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 lg:grid-cols-4 gap-8">
        
        <!-- Main Content Area (Left - 3 columns) -->
        <div class="lg:col-span-3">
          <div class="bg-white rounded-lg shadow-sm p-6 md:p-8">
            
            <!-- FAQ Accordion -->
            <div class="space-y-4">
              
              <div v-for="key in Object.keys(tm('faq.questions'))" :key="key" class="border-b border-gray-200">
                <button
                  type="button"
                  :aria-expanded="openAccordion === key"
                  :aria-controls="`faq-answer-${key}`"
                  @click="toggleAccordion(key)"
                  class="flex w-full items-start justify-between gap-4 py-4 text-start"
                >
                  <span class="text-[#5997ac] font-semibold text-base md:text-lg">
                    {{ t(`faq.questions.${key}.question`) }}
                  </span>
                  <svg
                    aria-hidden="true"
                    class="h-5 w-5 shrink-0 text-[#af5166] transition-transform duration-300"
                    :class="openAccordion === key ? 'rotate-180' : ''"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                  </svg>
                </button>
                <div :id="`faq-answer-${key}`" v-show="openAccordion === key" class="pb-4 text-gray-700 text-sm md:text-base leading-relaxed">
                  <p class="whitespace-pre-line">{{ t(`faq.questions.${key}.answer`) }}</p>
                </div>
              </div>
            </div>

          </div>
        </div>

        <!-- Sidebar (Right - 1 column) -->
<div class="lg:col-span-1">
  
  <!-- Support Section -->
  <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
    <h3 class="text-xl font-bold text-[#5997ac] mb-4 pb-3 border-b-2 border-[#5997ac]">
      {{ t('faq.sidebar.support.title') }}
    </h3>
    <ul class="space-y-2">
      <li>
        <a href="#" class="flex items-center gap-2 text-[#af5166] font-semibold py-2 transition-colors">
          <span class="text-[#af5166]">›</span>
          {{ t('faq.sidebar.support.items.faq') }}
        </a>
      </li>
    </ul>
  </div>

</div>

      </div>
    </div>
  </div>

  <Footer />
</template>
