<script setup>
import TextInput from '@/Components/TextInput.vue';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

defineOptions({ inheritAttrs: false });

const model = defineModel({ type: String, required: true });
const { t } = useI18n();
const visible = ref(false);
</script>

<template>
    <div class="relative mt-1">
        <TextInput
            v-bind="$attrs"
            v-model="model"
            :type="visible ? 'text' : 'password'"
            class="block w-full pe-12 [&::-ms-reveal]:hidden"
        />
        <button
            type="button"
            class="absolute inset-y-0 end-0 flex w-11 items-center justify-center rounded-md text-gray-500 hover:text-gray-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#5997ac]"
            :aria-label="t(visible ? 'auth.hidePassword' : 'auth.showPassword')"
            :aria-controls="$attrs.id"
            @click="visible = !visible"
        >
            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path v-if="visible" d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5 0 9 5 10 7a16 16 0 0 1-2.7 3.4M6.2 6.2A17 17 0 0 0 2 12c1 2 5 7 10 7a10 10 0 0 0 4.5-1.3" />
                <template v-else>
                    <path d="M2 12c1-2 5-7 10-7s9 5 10 7c-1 2-5 7-10 7S3 14 2 12Z" />
                    <circle cx="12" cy="12" r="3" />
                </template>
            </svg>
        </button>
    </div>
</template>
