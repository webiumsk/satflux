<template>
  <button type="button" class="block max-w-full" :aria-expanded="large" @click="large = !large">
    <img
      :src="url"
      :alt="t('invoicing.receipt_scan_photo_alt')"
      class="max-w-full rounded border border-gray-200 bg-white object-contain"
      :class="large ? 'cursor-zoom-out' : 'max-h-48 cursor-zoom-in'"
    />
  </button>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

/** The photo that would be saved with the expense. A phone can send any picture, so the user has to see it first. */
const props = defineProps<{ file: File }>();
const { t } = useI18n();
const large = ref(false);
const url = ref('');
watch(() => props.file, (file, _previous, onCleanup) => {
  const shown = URL.createObjectURL(file);
  url.value = shown;
  large.value = false;
  onCleanup(() => URL.revokeObjectURL(shown));
}, { immediate: true });
</script>
