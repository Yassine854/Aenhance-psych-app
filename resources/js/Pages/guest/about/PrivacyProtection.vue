<script setup>
import { Head, Link } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { computed } from "vue";
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';
import documents from '@/Pages/Auth/registrationDocuments.json';

defineProps({
  canLogin: { type: Boolean },
  canRegister: { type: Boolean },
  authUser: { type: Object },
});

const { t, locale } = useI18n();
const documentLanguage = computed(() => Object.hasOwn(documents, locale.value) ? locale.value : 'fr');
const policy = computed(() => documents[documentLanguage.value].policy);
</script>

<template>
  <Head :title="t('pageTitles.privacy')" />

  <Navbar 
    :canLogin="canLogin" 
    :canRegister="canRegister" 
    :authUser="authUser" 
  />

  <!-- Banner Section -->
  <div class="relative w-full h-[180px] overflow-hidden">
    <div
      class="absolute inset-0 bg-cover bg-center"
      style="background-image: url('/storage/banners/banner2.jpg')"
    >
      <div class="absolute inset-0 bg-gradient-to-r from-[#5997ac]/80 to-[#e8b4b8]/80"></div>
    </div>
    
    <div class="relative h-full flex flex-col justify-center container mx-auto px-4 sm:px-6 lg:px-8">
      <h1 class="text-3xl md:text-4xl font-bold text-white mb-3">
        {{ t('privacyProtection.banner.title') }}
      </h1>
      <div class="flex items-center gap-2 text-white text-sm">
        <a href="/" class="hover:underline">{{ t('privacyProtection.banner.home') }}</a>
        <span>»</span>
        <span>{{ t('privacyProtection.banner.about') }}</span>
        <span>»</span>
        <span>{{ t('privacyProtection.banner.current') }}</span>
      </div>
    </div>
  </div>

  <!-- Main Content Section -->
  <div class="bg-gray-50 py-12 md:py-16">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 lg:grid-cols-4 gap-8">
        
        <article
          class="min-w-0 rounded-lg bg-white p-6 shadow-sm md:p-8 lg:col-span-3"
          :lang="documentLanguage"
          :dir="documentLanguage === 'ar' ? 'rtl' : 'ltr'"
          aria-labelledby="privacy-policy-title"
        >
          <header class="mb-8 border-b border-slate-200 pb-5">
            <h2 id="privacy-policy-title" class="text-2xl font-bold text-[#386e81] md:text-3xl">{{ policy.title }}</h2>
            <p class="mt-2 text-sm text-slate-600">{{ policy.subtitle }}</p>
          </header>

          <div class="space-y-7">
            <section v-for="section in policy.sections" :key="section.title" class="space-y-2">
              <h3 class="text-xl font-semibold text-slate-900">{{ section.title }}</h3>
              <p v-for="paragraph in section.paragraphs" :key="paragraph" class="break-words leading-relaxed text-gray-700">
                {{ paragraph }}
              </p>
            </section>
          </div>

          <footer class="mt-8 space-y-2 border-t border-slate-200 pt-5 text-sm text-slate-600">
            <p v-for="line in policy.footer" :key="line">{{ line }}</p>
          </footer>
        </article>

        <!-- Sidebar (Right - 1 column) -->
        <div class="lg:col-span-1">
          
          <!-- About Section -->
<div class="bg-white rounded-lg shadow-sm p-6 mb-6">
  <h3 class="text-xl font-bold text-[#5997ac] mb-4 pb-3 border-b-2 border-[#5997ac]">
    {{ t('privacyProtection.sidebar.about.title') }}
  </h3>
  <ul class="space-y-2">
    <li>
      <Link href="/telemental-health" class="flex items-center gap-2 text-gray-700 hover:text-[#af5166] transition-colors py-2">
        <span class="text-[#af5166]">›</span>
        {{ t('privacyProtection.sidebar.about.items.telementalHealth') }}
      </Link>
    </li>
    <li>
      <Link href="/who-we-are" class="flex items-center gap-2 text-gray-700 hover:text-[#af5166] transition-colors py-2">
        <span class="text-[#af5166]">›</span>
        {{ t('privacyProtection.sidebar.about.items.whoWeAre') }}
      </Link>
    </li>
    <li>
      <Link href="/our-care-team" class="flex items-center gap-2 text-gray-700 hover:text-[#af5166] transition-colors py-2">
        <span class="text-[#af5166]">›</span>
        {{ t('privacyProtection.sidebar.about.items.ourCareTeam') }}
      </Link>
    </li>
    <li>
      <Link href="/join-our-team" class="flex items-center gap-2 text-gray-700 hover:text-[#af5166] transition-colors py-2">
        <span class="text-[#af5166]">›</span>
        {{ t('privacyProtection.sidebar.about.items.joinOurTeam') }}
      </Link>
    </li>
    <li>
      <Link href="/terms-conditions" class="flex items-center gap-2 text-gray-700 hover:text-[#af5166] transition-colors py-2">
        <span class="text-[#af5166]">›</span>
        {{ t('privacyProtection.sidebar.about.items.termsAndConditions') }}
      </Link>
    </li>
    <li>
      <Link href="/privacy-protection" class="flex items-center gap-2 text-[#af5166] font-semibold py-2 transition-colors">
        <span class="text-[#af5166]">›</span>
        {{ t('privacyProtection.sidebar.about.items.privacyProtection') }}
      </Link>
    </li>
  </ul>
</div>


        </div>

      </div>
    </div>
  </div>

  <Footer />
</template>

<style scoped>
/* RTL Support */
[dir="rtl"] {
  text-align: right;
}

[dir="rtl"] .flex-row-reverse {
  flex-direction: row-reverse;
}
</style>
