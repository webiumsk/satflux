<template>
  <div class="border-b border-gray-200 pb-5">
    <template v-if="url">
      <img v-if="image" :src="image" :alt="t('invoicing.receipt_phone_qr_alt')" width="240" height="240" class="mx-auto block h-auto max-w-full" />
      <p class="mt-2 text-sm text-gray-700">{{ t('invoicing.receipt_phone_qr_hint') }}</p>
      <button type="button" class="invoicing-btn-secondary mt-3" @click="emit('close')">{{ t('invoicing.receipt_phone_stop') }}</button>
    </template>
    <template v-else>
      <button type="button" class="invoicing-btn-secondary gap-2" :disabled="opening" @click="emit('open')">
        <InvoicingIcons name="phone" />
        {{ opening ? t('common.loading') : t('invoicing.receipt_phone_start') }}
      </button>
      <p class="mt-1 text-xs text-gray-500">{{ t('invoicing.receipt_phone_start_hint') }}</p>
      <p v-if="hidden && !opening" class="mt-3 text-sm text-amber-800">
        {{ t('invoicing.receipt_phone_hidden') }}
        <button type="button" class="font-medium underline" @click="emit('close')">{{ t('invoicing.receipt_phone_stop') }}</button>
      </p>
    </template>
    <p v-if="failed" role="alert" class="mt-2 text-sm text-red-700">{{ t(failed === 'stop' ? 'invoicing.receipt_phone_stop_failed' : 'invoicing.receipt_phone_failed') }}</p>
  </div>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import QRCode from 'qrcode';
import InvoicingIcons from './icons/InvoicingIcons.vue';

/** The QR code that a phone scans to send receipts to this page. A hidden one works, but was shown elsewhere or earlier. */
const props = defineProps<{ url: string | null; hidden: boolean; opening: boolean; failed: 'open' | 'stop' | null }>();
const emit = defineEmits<{ open: []; close: [] }>();
const { t } = useI18n();
const image = ref('');

watch(() => props.url, async (url) => {
  image.value = '';
  if (!url) return;
  const drawn = await QRCode.toDataURL(url, { width: 480, margin: 2 });
  if (url === props.url) image.value = drawn;
}, { immediate: true });
</script>
