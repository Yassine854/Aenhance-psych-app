<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { rowFields, toggleChoice, clinicalText } from './dossierSchema'
const { t } = useI18n()
const text = value => clinicalText(t, value)
const props = defineProps({ field: Object, modelValue: null, readonly: Boolean, review: Boolean, otherAnswer: String })
const emit = defineEmits(['update:modelValue'])
const rows = computed(() => Array.isArray(props.modelValue) ? props.modelValue : [])
function updateRow(index, key, value) { emit('update:modelValue', rows.value.map((row, i) => i === index ? { ...row, [key]: value } : row)) }
const control = 'w-full rounded-lg border-gray-300 text-sm focus:border-[#5997ac] focus:ring-[#5997ac] disabled:bg-gray-100'
</script>

<template>
  <fieldset class="min-w-0 rounded-xl border border-slate-200 bg-white p-4" :disabled="readonly">
    <legend class="px-1 text-sm font-semibold text-[#40778b]">{{ text(field.label) }}</legend>
    <template v-if="review">
      <ul v-if="field.type === 'multi'" class="flex flex-wrap gap-2">
        <li v-for="answer in modelValue" :key="answer" class="rounded-md bg-[#e7f2f5] px-2.5 py-1 text-sm font-medium text-[#285363]">
          {{ text(answer) }}
        </li>
      </ul>
      <div v-else-if="rowFields[field.type]" class="space-y-2">
        <dl v-for="(row, index) in rows" :key="index" class="grid gap-3 rounded-lg bg-slate-50 p-3 sm:grid-cols-2">
          <template v-for="[key, label, type] in rowFields[field.type]" :key="key">
            <div v-if="row[key] != null && row[key] !== ''">
              <dt class="text-xs font-medium text-slate-500">{{ text(label) }}</dt>
              <dd class="whitespace-pre-wrap break-words text-sm text-slate-900">{{ type?.includes('|') ? text(row[key]) : row[key] }}</dd>
            </div>
          </template>
        </dl>
      </div>
      <p v-else class="whitespace-pre-wrap break-words text-sm text-slate-900">{{ field.type === 'select' ? text(modelValue) : modelValue }}</p>
      <p v-if="otherAnswer" class="mt-2 whitespace-pre-wrap break-words text-sm text-slate-700">{{ otherAnswer }}</p>
    </template>
    <template v-else-if="field.type === 'multi'">
      <div class="grid gap-2 sm:grid-cols-2">
        <label v-for="option in field.options" :key="option" class="flex cursor-pointer items-start gap-2 rounded-lg p-2 text-sm hover:bg-[#5997ac]/5" :class="(modelValue || []).includes(option) ? 'bg-[#5997ac]/10 text-[#40778b]' : 'text-slate-600'">
          <input type="checkbox" class="mt-0.5 rounded border-gray-300 text-[#5997ac] focus:ring-[#5997ac]" :checked="(modelValue || []).includes(option)" @change="emit('update:modelValue', toggleChoice(modelValue, option))" />
          {{ text(option) }}
        </label>
      </div>
    </template>
    <select v-else-if="field.type === 'select'" :aria-label="text(field.label)" :class="control" :value="modelValue || ''" @change="emit('update:modelValue', $event.target.value)">
      <option value="">{{ t('patientRecord.ui.selectAnswer') }}</option>
      <option v-for="option in field.options" :key="option" :value="option">{{ text(option) }}</option>
    </select>
    <textarea v-else-if="field.type === 'textarea'" :aria-label="text(field.label)" :class="control" rows="3" maxlength="15000" :value="modelValue || ''" @input="emit('update:modelValue', $event.target.value)" />
    <div v-else-if="rowFields[field.type]" class="space-y-3">
      <div v-for="(row, index) in rows" :key="index" class="rounded-lg bg-slate-50 p-3">
        <div class="grid gap-3 sm:grid-cols-2">
          <label v-for="[key, label, type] in rowFields[field.type]" :key="key" class="space-y-1 text-xs font-medium text-slate-600">
            <span>{{ text(label) }}</span>
            <select v-if="type && type.includes('|')" :class="control" :value="row[key] || ''" @change="updateRow(index, key, $event.target.value)">
              <option value="">{{ t('patientRecord.ui.select') }}</option><option v-for="choice in type.split('|')" :key="choice" :value="choice">{{ text(choice) }}</option>
            </select>
            <input v-else :class="control" :type="type || 'text'" maxlength="2000" :value="row[key] || ''" @input="updateRow(index, key, $event.target.value)" />
          </label>
        </div>
        <button v-if="!readonly" type="button" class="mt-3 text-xs font-medium text-rose-700" @click="emit('update:modelValue', rows.filter((_, i) => i !== index))">{{ t('patientRecord.ui.removeEntry') }}</button>
      </div>
      <p v-if="!rows.length" class="text-sm text-slate-500">{{ t('patientRecord.ui.noEntries') }}</p>
      <button v-if="!readonly && (field.type !== 'goals' || rows.length < 3)" type="button" class="rounded-lg border border-[#5997ac] px-3 py-2 text-sm font-medium text-[#40778b]" @click="emit('update:modelValue', [...rows, {}])">{{ t('patientRecord.ui.addEntry') }}</button>
    </div>
    <input v-else :type="field.type" :aria-label="text(field.label)" :class="control" maxlength="2000" :min="field.type === 'number' ? 0 : undefined" :value="modelValue || ''" @input="emit('update:modelValue', $event.target.value)" />
  </fieldset>
</template>
