<script setup>
defineProps({
    value: {
        type: String,
    },
    required: Boolean,
});
</script>

<template>
    <label class="block font-medium text-sm text-gray-700">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
        <span v-if="required" class="ms-1 text-red-600" aria-hidden="true">*</span>
    </label>
</template>
