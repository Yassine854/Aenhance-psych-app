<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PSYCHOLOGIST_BIO_MAX_LENGTH } from '@/utils/psychologistProfile'

const props = defineProps({
    bio: { type: String, default: '' },
})

const { t, n } = useI18n()
const count = computed(() => props.bio.length)
const limit = PSYCHOLOGIST_BIO_MAX_LENGTH
</script>

<template>
    <p
        class="mt-1 text-xs tabular-nums"
        :class="count > limit ? 'font-semibold text-red-700' : count === limit ? 'font-semibold text-amber-800' : 'text-gray-600'"
    >
        <bdi dir="ltr">{{ n(count) }} / {{ n(limit) }}</bdi>
        {{ t('auth.register.bioCharacters') }}
    </p>
</template>
