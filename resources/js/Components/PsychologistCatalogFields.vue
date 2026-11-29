<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Multiselect from '@vueform/multiselect'
import InputError from '@/Components/InputError.vue'
import InputLabel from '@/Components/InputLabel.vue'
import TextInput from '@/Components/TextInput.vue'
import { catalogLabel, catalogOtherSelected } from '@/utils/psychologistCatalog'

const props = defineProps({
  form: { type: Object, required: true },
  specialisations: { type: Array, required: true },
  expertises: { type: Array, required: true },
  proposals: { type: Array, default: () => [] },
  expertiseLimit: { type: Number, required: true },
})

const { t, locale } = useI18n()

const specialisationOptions = computed(() =>
  props.specialisations.map(item => ({ value: item.id, label: catalogLabel(item, locale.value) }))
)

const expertiseGroups = computed(() =>
  ['assessment', 'therapy', 'development', 'mentalHealth', 'schoolWork', 'legacy', 'other']
    .map(key => ({ key, items: props.expertises.filter(item => (item.family || 'legacy') === key) }))
    .filter(group => group.items.length)
)

function otherSelected(kind) {
  const options = kind === 'specialisation' ? props.specialisations : props.expertises
  return catalogOtherSelected(props.form[kind + '_ids'], options)
}

function selectionError(field) {
  const errors = props.form.errors
  return errors[field] || Object.entries(errors).find(([key]) => key.startsWith(field + '.'))?.[1]
}

function currentProposal(kind) {
  return props.proposals.find(item => item.kind === kind && item.name === props.form['other_' + kind].trim())
}
</script>

<template>
  <div class="space-y-5">
    <section class="space-y-2">
      <InputLabel for="specialisation_ids" :value="t('catalog.specialisations')" required />
      <p id="specialisation-help" class="text-sm text-gray-600">{{ t('catalog.specialisationHelp') }}</p>
      <Multiselect
        id="specialisation_ids"
        v-model="form.specialisation_ids"
        :options="specialisationOptions"
        mode="tags"
        :close-on-select="false"
        :searchable="true"
        :attrs="{ 'aria-describedby': 'specialisation-help' }"
        :placeholder="t('auth.register.searchAndSelect')"
      />
      <InputError :message="selectionError('specialisation_ids')" />
      <div v-if="otherSelected('specialisation')" class="space-y-1">
        <InputLabel for="other_specialisation" :value="t('catalog.otherSpecialisation')" required />
        <TextInput id="other_specialisation" v-model="form.other_specialisation" class="w-full" maxlength="255" required />
        <p class="text-sm text-gray-600">{{ t('catalog.' + (currentProposal('specialisation')?.status || 'reviewHelp')) }}</p>
        <InputError :message="form.errors.other_specialisation" />
      </div>
    </section>

    <fieldset class="space-y-3" aria-describedby="expertise-help expertise-limit">
      <legend class="text-sm font-medium text-gray-700">{{ t('catalog.expertises') }}</legend>
      <p id="expertise-help" class="text-sm text-gray-600">{{ t('catalog.expertiseHelp') }}</p>
      <p id="expertise-limit" class="text-sm text-gray-600">{{ t('catalog.expertiseLimit', { count: form.expertise_ids.length, max: expertiseLimit }) }}</p>
      <div class="grid gap-3 sm:grid-cols-2">
        <fieldset v-for="group in expertiseGroups" :key="group.key" class="space-y-2 rounded-lg border border-gray-200 px-3 pb-3">
          <legend class="px-1 text-sm font-medium text-gray-700">{{ t('catalog.families.' + group.key) }}</legend>
          <label v-for="item in group.items" :key="item.id" class="flex items-start gap-2 text-sm text-gray-700">
            <input
              v-model="form.expertise_ids"
              type="checkbox"
              :value="item.id"
              :disabled="form.expertise_ids.length >= expertiseLimit && !form.expertise_ids.includes(item.id)"
              class="mt-0.5 rounded border-gray-300 text-[#5997ac] focus:ring-[#5997ac]"
            />
            {{ catalogLabel(item, locale) }}
          </label>
        </fieldset>
      </div>
      <InputError :message="selectionError('expertise_ids')" />
      <div v-if="otherSelected('expertise')" class="space-y-1">
        <InputLabel for="other_expertise" :value="t('catalog.otherExpertise')" required />
        <TextInput id="other_expertise" v-model="form.other_expertise" class="w-full" maxlength="255" required />
        <p class="text-sm text-gray-600">{{ t('catalog.' + (currentProposal('expertise')?.status || 'reviewHelp')) }}</p>
        <InputError :message="form.errors.other_expertise" />
      </div>
    </fieldset>
  </div>
</template>
