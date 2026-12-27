<template>
  <div>
    <div :id="elementId" class="overflow-hidden rounded-lg bg-black" :class="running ? '' : 'hidden'"></div>
    <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
    <div class="flex flex-wrap items-center gap-2" :class="{ 'mt-3': running || error }">
      <button type="button" class="invoicing-btn-secondary gap-2" :disabled="changing" @click="running ? stop() : start()">
        <InvoicingIcons name="video" />
        {{ running ? t('invoicing.receipt_scan_camera_stop') : t('invoicing.receipt_scan_camera_start') }}
      </button>
      <select
        v-if="running && cameras.length > 1"
        v-model="cameraId"
        class="invoicing-sf-input w-auto max-w-full"
        :aria-label="t('invoicing.receipt_scan_camera_select')"
        :disabled="changing"
        @change="restart"
      >
        <option v-for="camera in cameras" :key="camera.id" :value="camera.id">{{ camera.label || camera.id }}</option>
      </select>
      <!-- Other ways to add a code, next to the button of the camera. -->
      <slot />
    </div>
  </div>
</template>

<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Html5Qrcode } from 'html5-qrcode';
import InvoicingIcons from './icons/InvoicingIcons.vue';

/** Reads QR codes from a camera of this device. The picture stays in the browser. */
const emit = defineEmits<{ decoded: [text: string] }>();
const { t } = useI18n();

const elementId = 'receipt-qr-camera';
const running = ref(false);
const changing = ref(false);
const error = ref('');
const cameras = ref<{ id: string; label: string }[]>([]);
const cameraId = ref('');
let scanner: Html5Qrcode | null = null;
let disposed = false;
let lastText = '';
let lastSeenAt = 0;

/** A code in front of the camera is read many times a second; report it once until it has been away for a while. */
function onDecoded(text: string) {
  const now = Date.now();
  const repeated = text === lastText && now - lastSeenAt < 2500;
  lastText = text;
  lastSeenAt = now;
  if (!repeated) emit('decoded', text);
}

async function release() {
  const current = scanner;
  scanner = null;
  if (!current) return;
  try {
    await current.stop();
    current.clear();
  } catch { /* The camera was already released. */ }
}

async function start() {
  if (changing.value || disposed) return;
  changing.value = true;
  error.value = '';
  running.value = true;
  try {
    const { Html5Qrcode, Html5QrcodeSupportedFormats } = await import('html5-qrcode');
    await nextTick();
    if (disposed) return;
    scanner = new Html5Qrcode(elementId, { formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE], verbose: false });
    await scanner.start(
      cameraId.value || { facingMode: 'environment' },
      {
        fps: 10,
        qrbox: (width: number, height: number) => {
          const side = Math.max(120, Math.floor(Math.min(width, height) * 0.8));
          return { width: side, height: side };
        },
      },
      onDecoded,
      () => { /* No code in this frame. */ },
    );
    if (disposed) return void await release();
    // Names of the cameras are available only after the permission was given.
    cameras.value = await Html5Qrcode.getCameras().catch(() => []);
    cameraId.value ||= scanner.getRunningTrackSettings().deviceId ?? '';
  } catch {
    await release();
    running.value = false;
    error.value = t('invoicing.receipt_scan_camera_failed');
  } finally {
    changing.value = false;
  }
}

async function stop() {
  if (changing.value) return;
  changing.value = true;
  await release();
  running.value = false;
  changing.value = false;
}

async function restart() {
  await stop();
  await start();
}

onBeforeUnmount(() => {
  disposed = true;
  // A camera that is still starting cannot be stopped yet; start() releases it.
  if (!changing.value) void release();
});
</script>
