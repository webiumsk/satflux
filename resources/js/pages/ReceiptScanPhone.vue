<template>
  <div class="min-h-screen bg-gray-50 text-gray-900">
    <header class="border-b border-gray-200 bg-white px-4 py-3">
      <h1 class="mx-auto max-w-md text-lg font-semibold">{{ t('invoicing.receipt_scan_title') }}</h1>
    </header>

    <main class="mx-auto max-w-md space-y-4 p-4">
      <p v-if="!target || stopped === 'expired'" role="alert" class="invoicing-card-pad text-amber-800">
        {{ t(target ? 'invoicing.receipt_phone_expired' : 'invoicing.receipt_phone_no_code') }}
      </p>

      <section v-else class="invoicing-card-pad space-y-4">
        <QrCameraScanner @decoded="onCode($event)">
          <!-- Without "capture" the phone opens the gallery, with it the gallery cannot be reached. -->
          <label class="invoicing-btn-secondary cursor-pointer gap-2" :class="{ 'opacity-60': readingPhoto }">
            <InvoicingIcons name="camera" />
            {{ readingPhoto ? t('common.loading') : t('invoicing.receipt_phone_photo') }}
            <input type="file" class="sr-only" accept="image/*" capture="environment" :disabled="readingPhoto" @change="onPhotos" />
          </label>
          <label class="invoicing-btn-secondary cursor-pointer gap-2" :class="{ 'opacity-60': readingPhoto }">
            <InvoicingIcons name="photo" />
            {{ t('invoicing.receipt_scan_photo') }}
            <input type="file" class="sr-only" accept="image/*" multiple :disabled="readingPhoto" @change="onPhotos" />
          </label>
        </QrCameraScanner>
        <p v-if="notice" role="status" class="text-sm" :class="notice.warning ? 'text-amber-800' : 'text-green-700'">{{ notice.text }}</p>
      </section>

      <div v-if="stopped === 'full'" role="alert" class="invoicing-card-pad space-y-3 text-amber-800">
        <p>{{ t('invoicing.receipt_phone_full') }}</p>
        <button type="button" class="invoicing-btn-secondary" @click="resume">{{ t('common.retry') }}</button>
      </div>
      <p v-if="offline" role="status" class="text-sm text-amber-800">{{ t('invoicing.receipt_phone_offline') }}</p>

      <ul v-if="entries.length" class="space-y-3">
        <li v-for="entry in entries" :key="entry.key" class="invoicing-card-pad space-y-1 text-sm">
          <div class="flex items-baseline justify-between gap-3">
            <span class="min-w-0 break-words font-medium">{{ entry.receipt?.supplierName || entry.key.slice(0, 14) + '…' }}</span>
            <span v-if="entry.total" class="shrink-0">{{ entry.total }} EUR</span>
          </div>
          <p :class="sent[stateOf(entry.key)].class">{{ t(sent[stateOf(entry.key)].text) }}</p>
          <template v-if="receiptNeedsPhoto(entry) && !entry.photo">
            <p class="text-amber-800">{{ t('invoicing.receipt_phone_unverified') }}</p>
            <label v-if="target && !stopped" class="invoicing-btn-secondary mt-2 cursor-pointer gap-2">
              <InvoicingIcons name="camera" />
              {{ t('invoicing.receipt_phone_add_photo') }}
              <input type="file" class="sr-only" accept="image/*" capture="environment" @change="onEntryPhoto(entry, $event)" />
            </label>
          </template>
          <p v-else-if="entry.receipt?.kind === 'unusable'" class="text-red-700">{{ t('invoicing.receipt_scan_status_unusable') }}</p>
        </li>
      </ul>
      <p class="text-xs text-gray-500">{{ t('invoicing.receipt_phone_privacy') }}</p>
    </main>
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import InvoicingIcons from '../components/invoicing/icons/InvoicingIcons.vue';
import QrCameraScanner from '../components/invoicing/QrCameraScanner.vue';
import { receiptNeedsPhoto, useReceiptScan, type ScannedReceipt } from '../composables/useReceiptScan';
import { useReceiptUpload } from '../composables/useReceiptUpload';
import { parseReceiptScanFragment } from '../services/receiptScanLink';
import { parseEkasaCode } from '../utils/ekasaReceipt';
import { readPhotoCodes } from '../utils/receiptPhoto';

/** Opened from the QR code of the scanning page. Needs no account: the link only allows adding receipts. */
const { t } = useI18n();
const target = parseReceiptScanFragment(window.location.hash);
const { entries, add } = useReceiptScan();
const { stopped, offline, unsent, send, resume, check, stateOf } = useReceiptUpload(target);

const readingPhoto = ref(false);
const notice = ref<{ text: string; warning: boolean } | null>(null);
/** The code as it was read, by the key of the receipt; a later photo is sent with it. */
const codes = new Map<string, string>();
const sent = {
  waiting: { text: 'invoicing.receipt_phone_sending', class: 'text-gray-600' },
  sent: { text: 'invoicing.receipt_phone_sent', class: 'text-green-700' },
  failed: { text: 'invoicing.receipt_phone_send_failed', class: 'text-red-700' },
};

function onCode(text: string, photo: File | null = null) {
  const outcome = add(text, photo);
  if (outcome.status === 'unknown') return void (notice.value = { text: t('invoicing.receipt_scan_not_receipt'), warning: true });
  // The receipt was scanned by camera first, and this is its first photo.
  const addsPhoto = outcome.status === 'repeated' && photo !== null && outcome.entry.photo === photo;
  if (outcome.status === 'repeated' && !addsPhoto) return void (notice.value = { text: t('invoicing.receipt_scan_repeated'), warning: true });
  // The details shown here only inform; the computer verifies the receipt itself.
  codes.set(outcome.entry.key, text);
  send(outcome.entry.key, text, photo);
  notice.value = { text: t('invoicing.receipt_scan_added'), warning: false };
  navigator.vibrate?.(60);
}

function takeFiles(event: Event): File[] {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files ?? []);
  input.value = '';
  return files;
}

async function onPhotos(event: Event) {
  const files = takeFiles(event);
  readingPhoto.value = true;
  notice.value = null;
  let unread = false;
  try {
    for (const file of files) {
      const codes = await readPhotoCodes(file, (text) => parseEkasaCode(text) !== null).catch(() => []);
      unread ||= !codes.length;
      for (const code of codes) onCode(code, file);
    }
  } finally {
    readingPhoto.value = false;
  }
  if (unread) notice.value = { text: t('invoicing.receipt_phone_photo_unread'), warning: true };
}

function onEntryPhoto(entry: ScannedReceipt, event: Event) {
  const [file] = takeFiles(event);
  if (!file) return;
  entry.photo = file;
  send(entry.key, codes.get(entry.key)!, file);
}

function onBeforeUnload(event: BeforeUnloadEvent) {
  if (unsent.value) event.preventDefault();
}

// Scanning another code in the same tab changes only the fragment, which does not load the page again.
const reload = () => window.location.reload();
onMounted(() => {
  window.addEventListener('beforeunload', onBeforeUnload);
  window.addEventListener('hashchange', reload);
  if (target) void check();
});
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', onBeforeUnload);
  window.removeEventListener('hashchange', reload);
});
</script>
