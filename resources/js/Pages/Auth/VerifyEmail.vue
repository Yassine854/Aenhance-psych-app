<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({
    canResend: {
        type: Boolean,
        default: true,
    },
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const { t } = useI18n();

</script>

<template>
    <Head :title="t('auth.verifyEmail.title')" />

    <div class="flex min-h-screen items-center justify-center bg-gradient-to-br from-[#af5166] via-[#af5166] to-[#5997ac] px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-6 flex justify-center">
                <Link
                    :href="route('home')"
                    class="inline-flex rounded-2xl bg-white/95 px-4 py-3 shadow-xl ring-1 ring-white/40 backdrop-blur transition hover:bg-white"
                >
                    <img src="/storage/aenhance.svg" alt="Aenhance" class="h-14 w-auto object-contain sm:h-16" />
                </Link>
            </div>

            <div class="rounded-2xl border border-white/30 bg-white/95 p-6 shadow-2xl backdrop-blur">
                <h1 class="text-2xl font-semibold text-gray-900">{{ t('auth.verifyEmail.title') }}</h1>
                <p v-if="canResend" class="mt-1 text-sm text-gray-600">{{ t('auth.verifyEmail.subtitle') }}</p>

                <div
                    v-if="status === 'verification-link-sent'"
                    role="status"
                    class="mt-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
                >
                    {{ t('auth.verifyEmail.linkSent') }}
                </div>
                <div
                    v-else-if="status === 'verification-link-account-mismatch'"
                    role="alert"
                    class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                >
                    {{ t('auth.verifyEmail.linkAccountMismatch') }}
                </div>
                <div
                    v-else-if="status === 'verification-link-failed'"
                    role="alert"
                    class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                >
                    {{ t('auth.verifyEmail.linkFailed') }}
                </div>

                <form v-if="canResend" class="mt-6" @submit.prevent="submit">
                    <PrimaryButton class="w-full justify-center" :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                        {{ t('auth.verifyEmail.resend') }}
                    </PrimaryButton>
                </form>

                <div class="mt-4 text-center">
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="rounded text-sm font-medium text-[#af5166] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#5997ac]"
                    >
                        {{ t('auth.verifyEmail.logout') }}
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
