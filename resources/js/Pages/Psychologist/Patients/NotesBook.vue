<script setup>
import PatientDossier from './PatientDossier.vue'

defineProps({ patient: { type: Object, required: true }, forAppointment: Boolean })
const emit = defineEmits(['close'])
</script>

<template>
  <PatientDossier :patient="patient" followups-only :for-appointment="forAppointment" @close="emit('close')" />
</template>
