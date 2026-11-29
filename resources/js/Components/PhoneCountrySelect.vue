<script setup>
import Multiselect from '@vueform/multiselect'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { callingCode, phoneCountries } from '@/composables/usePhoneCountry'

const model = defineModel({ type: String })
const props = defineProps({ selectedCode: String })
const selectId = useId()
const { locale, t } = useI18n()
const flags = import.meta.glob('/node_modules/flag-icons/flags/4x3/*.svg', {
    eager: true,
    import: 'default',
    query: '?url',
})
const flagAliases = { AC: 'sh-ac', TA: 'sh-ta' }
const placeholder = computed(() => props.selectedCode === '+972' ? '' : props.selectedCode)

const options = computed(() => {
    const names = new Intl.DisplayNames([locale.value], { type: 'region' })
    return phoneCountries.map(country => {
        const name = names.of(country)
        const code = callingCode(country)
        return {
            value: country,
            name,
            code,
            label: `${name} (${code})`,
            flag: flags[`/node_modules/flag-icons/flags/4x3/${flagAliases[country] ?? country.toLowerCase()}.svg`],
        }
    }).sort((a, b) => a.name.localeCompare(b.name, locale.value))
})
</script>

<template>
    <Multiselect
        v-model="model"
        :id="selectId"
        searchable
        open-direction="top"
        :can-clear="false"
        :can-deselect="false"
        :options="options"
        :placeholder="placeholder || t('auth.register.phoneCode')"
        :aria="{ 'aria-label': t('auth.register.phoneCode') }"
        class="phone-country-select"
    >
        <template #singlelabel="{ value }">
            <div class="multiselect-single-label gap-1.5" :title="`${value.name} (${selectedCode || value.code})`">
                <img :src="value.flag" alt="" class="h-3 w-4 shrink-0 object-contain" />
                <span dir="ltr">{{ selectedCode || value.code }}</span>
            </div>
        </template>
        <template #option="{ option }">
            <div class="flex w-full min-w-0 items-center gap-2">
                <img :src="option.flag" alt="" loading="lazy" class="h-4 w-5 shrink-0 object-contain" />
                <span class="flex-1">{{ option.name }}</span>
                <span class="shrink-0" dir="ltr">{{ option.code }}</span>
            </div>
        </template>
    </Multiselect>
</template>

<style scoped>
.phone-country-select {
    width: 7.5rem;
    flex: none;
    margin: 0;
    font-size: 0.875rem;
    --ms-radius: 0.375rem 0 0 0.375rem;
    --ms-px: 0.5rem;
    --ms-option-font-size: 0.875rem;
    --ms-border-color: #d1d5db;
    --ms-bg: #f9fafb;
    --ms-ring-color: rgb(89 151 172 / 0.3);
}

.phone-country-select :deep(.multiselect-dropdown) {
    right: auto;
    left: auto;
    inset-inline-start: 0;
    width: min(18rem, 75vw);
}

[dir='rtl'] .phone-country-select {
    --ms-radius: 0 0.375rem 0.375rem 0;
}
</style>
