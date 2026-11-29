<script setup>
import { ref } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  profileId: { type: Number, required: true },
  proposals: { type: Array, required: true },
})
const emit = defineEmits(['reviewed'])
const { t } = useI18n()
const saving = ref(null)
const error = ref(false)

async function review(proposal, status) {
  saving.value = proposal.id
  error.value = false

  try {
    const { data } = await axios.patch(route('psychologist-profiles.catalog-proposals.review', {
      psychologist_profile: props.profileId,
      proposal: proposal.id,
    }), { status })
    emit('reviewed', data)
  } catch {
    error.value = true
  } finally {
    saving.value = null
  }
}
</script>

<template>
  <section v-if="proposals.length" class="space-y-3 rounded-lg border border-gray-200 p-4">
    <h3 class="font-semibold text-gray-900">{{ t('catalog.reviewTitle') }}</h3>
    <div v-for="proposal in proposals" :key="proposal.id" class="flex flex-wrap items-center justify-between gap-2">
      <div class="min-w-0">
        <p class="text-sm text-gray-600">{{ t(proposal.kind === 'specialisation' ? 'catalog.specialisations' : 'catalog.expertises') }}</p>
        <p class="break-words font-medium">{{ proposal.name }}</p>
        <p class="text-sm text-gray-600">{{ t('catalog.' + proposal.status) }}</p>
      </div>
      <div v-if="proposal.status === 'pending'" class="flex gap-2">
        <button type="button" class="rounded-md bg-green-700 px-3 py-1.5 text-sm text-white disabled:opacity-50" :disabled="saving !== null" @click="review(proposal, 'accepted')">
          {{ t('catalog.accept') }}
        </button>
        <button type="button" class="rounded-md border border-red-700 px-3 py-1.5 text-sm text-red-700 disabled:opacity-50" :disabled="saving !== null" @click="review(proposal, 'rejected')">
          {{ t('catalog.reject') }}
        </button>
      </div>
    </div>
    <p v-if="error" role="alert" class="text-sm text-red-700">{{ t('catalog.reviewError') }}</p>
  </section>
</template>
