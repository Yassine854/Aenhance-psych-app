<template>
  <footer :class="['bg-[#e8e4dc] text-gray-800', isRTL ? 'rtl' : 'ltr']">
    <div class="max-w-7xl mx-auto px-8 py-12">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 mb-8">
        
        <!-- Logo and Description -->
        <div class="space-y-4">
          <div class="flex items-center gap-2">
            <img src="/storage/aenhance.svg" alt="AEnhance Logo" class="h-20 w-20 object-contain" />
          </div>
          <p class="max-w-xs text-base leading-relaxed" :style="{ textAlign: isRTL ? 'right' : 'left' }">
            {{ $t('footer.companyDesc') }}
          </p>
        </div>

        <!-- About Section -->
        <div>
          <h3 class="text-[#28596b] font-bold text-xl mb-4">
            {{ $t('footer.about') }}
          </h3>
          <ul class="space-y-2">
            <li>
              <Link :href="route('telemental-health')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.aboutMenu.telementalHealth') }}
              </Link>
            </li>
            <li>
              <Link :href="route('who-we-are')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.aboutMenu.whoWeAre') }}
              </Link>
            </li>
            <li>
              <Link :href="route('our-care-team')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.aboutMenu.ourCareTeam') }}
              </Link>
            </li>
            <li>
              <Link :href="route('join-our-team')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.aboutMenu.joinOurTeam') }}
              </Link>
            </li>
            <li>
              <Link :href="route('terms-conditions')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.aboutMenu.termsConditions') }}
              </Link>
            </li>
            <li>
              <Link :href="route('privacy-protection')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.aboutMenu.privacyProtection') }}
              </Link>
            </li>
          </ul>
        </div>

        <!-- Support Section (replaces Resources) -->
        <div>
          <h3 class="text-[#28596b] font-bold text-xl mb-4">
            {{ $t('footer.support') }}
          </h3>
          <ul class="space-y-2">
            <li>
              <Link :href="route('faq')" class="footer-nav-link">
                <span :class="['text-[#913c53]', isRTL ? 'rotate-180' : '']">›</span>
                {{ $t('footer.supportMenu.faq') }}
              </Link>
            </li>
          </ul>
        </div>

        <!-- Contact Section -->
        <div>
          <h3 class="text-[#28596b] font-bold text-xl mb-4">
            {{ $t('footer.contactUs') }}
          </h3>
          <div class="space-y-3">
            <a
              v-for="phone in whatsAppNumbers"
              :key="phone"
              :href="`https://wa.me/${phone}`"
              target="_blank"
              rel="noopener noreferrer"
              class="contact-link"
            >
              <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
              </svg>
              <bdi dir="ltr" class="tabular-nums">+{{ phone }}</bdi>
            </a>
            <a 
              :href="`mailto:${contactEmail}`"
              class="contact-link"
            >
              <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect width="20" height="16" x="2" y="4" rx="2"></rect>
                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
              </svg>
              <bdi dir="ltr" class="min-w-0 break-words">{{ contactEmail }}</bdi>
            </a>
          </div>

          <!-- Payment Methods -->
          <div class="mt-6">
            <h4 class="text-[#28596b] font-bold text-lg mb-3">
              {{ $t('footer.paymentMethods') }}
            </h4>
            <div class="payment-wrapper relative overflow-hidden group cursor-pointer inline-block">
              <img 
                src="/storage/home/sps2.png" 
                alt="Payment Methods"
                class="h-12 w-auto transition-all duration-500 group-hover:brightness-110"
              />
              <!-- Shine Effect Overlay -->
              <div class="shine-overlay absolute inset-0 bg-gradient-to-r from-transparent via-white to-transparent opacity-0 group-hover:opacity-30 pointer-events-none" />
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom Bar (Like Nav Style) -->
    <div class="bg-[#913c53] text-white py-3">
      <div class="max-w-7xl mx-auto px-8">
        <div class="flex flex-col md:flex-row justify-between items-center gap-2 text-base">
          <p>© 2025 AENHANCE</p>
          <p>{{ $t('footer.developedBy') }}: {{ $t('footer.companyName') }}</p>
        </div>
      </div>
    </div>
  </footer>
</template>

<script>
import { Link } from '@inertiajs/vue3';

export default {
  name: 'Footer',
  components: { Link },
  data() {
    return {
      whatsAppNumbers: ['21626223193', '97451437854'],
      contactEmail: 'contact@aenhance.tn'
    };
  },
  computed: {
    isRTL() {
      return this.$i18n.locale === 'ar';
    }
  }
}
</script>

<style scoped>
.footer-nav-link {
  @apply flex w-fit items-baseline gap-2 text-base leading-relaxed text-gray-800 underline-offset-4 transition-colors hover:text-[#28596b] hover:underline;
}

.contact-link {
  @apply flex w-fit max-w-full items-center gap-3 py-1 text-base font-medium text-gray-800 underline-offset-4 transition-colors hover:text-[#28596b] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#28596b];
}

.contact-link svg {
  @apply h-4 w-4 shrink-0 text-[#28596b];
}

@keyframes shine {
  0% {
    transform: translateX(-100%);
  }
  100% {
    transform: translateX(100%);
  }
}

.payment-wrapper:hover .shine-overlay {
  animation: shine 0.8s ease-in-out;
}
</style>
