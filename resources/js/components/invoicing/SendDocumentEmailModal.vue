<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
    role="dialog"
    aria-modal="true"
    @click.self="close"
  >
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
      <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-gray-900">{{ t('invoicing.send_email_title') }}</h2>
        <button type="button" class="text-gray-400 hover:text-gray-700 text-xl leading-none" :disabled="sending" @click="close">×</button>
      </div>

      <form class="p-5 space-y-4" @submit.prevent="send">
        <div v-if="loadingPreview" class="text-sm text-gray-500">{{ t('common.loading') }}</div>

        <template v-else>
          <div>
            <label class="invoicing-sf-label">{{ t('invoicing.send_email_to') }} *</label>
            <input
              v-model="toInput"
              type="text"
              class="invoicing-sf-input"
              :placeholder="t('invoicing.send_email_to_placeholder')"
              required
            />
          </div>
          <div>
            <label class="invoicing-sf-label">{{ t('invoicing.send_email_cc') }}</label>
            <input v-model="ccInput" type="text" class="invoicing-sf-input" />
          </div>
          <div>
            <label class="invoicing-sf-label">{{ t('invoicing.send_email_bcc') }}</label>
            <input v-model="bccInput" type="text" class="invoicing-sf-input" />
          </div>
          <div v-if="showLanguages">
            <label :for="languageId" class="invoicing-sf-label">{{ t('common.language') }}</label>
            <select :id="languageId" v-model="selectedDraft" class="invoicing-sf-input">
              <option v-if="drafts.company" value="company">{{ t('invoicing.send_email_company_template') }}</option>
              <option v-for="code in availableLanguages" :key="code" :value="code" :lang="code">{{ languageNames[code] }}</option>
            </select>
          </div>
          <div>
            <label class="invoicing-sf-label">{{ t('invoicing.send_email_subject') }}</label>
            <input v-model="draft.subject" type="text" class="invoicing-sf-input" required />
          </div>
          <div>
            <label class="invoicing-sf-label">{{ t('invoicing.send_email_body') }}</label>
            <textarea v-model="draft.body" rows="10" class="invoicing-sf-input font-mono text-sm" required />
          </div>
          <p v-if="attachmentName" class="text-xs text-gray-500">
            {{ t('invoicing.send_email_attachment') }}: {{ attachmentName }}
          </p>
        </template>

        <p v-if="error" class="text-sm text-red-600">{{ error }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="invoicing-btn-secondary" :disabled="sending" @click="close">
            {{ t('common.cancel') }}
          </button>
          <button type="submit" class="invoicing-btn-primary" :disabled="sending || loadingPreview">
            {{ sending ? t('invoicing.send_email_sending') : t('invoicing.send_email_submit') }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SupportedLocale } from '../../i18n';
import type { EmailTemplate } from '../../composables/useCompanyEmailSettings';
import { companyShareRoutingKey } from '../../evolu/companyShareRegistry';
import { withTimeout } from '../../evolu/asyncTimeout';
import { EMAIL_ATTENTION_TIMEOUT_MS, recordLocalEmailFailure, recordLocalEmailSent, type DocumentEmailDelivery } from '../../evolu/localEmailAttention';
import { invoicingApi } from '../../services/api';
import {
  previewEphemeralEmail,
  sendEphemeralEmail,
  type DocumentEmailPreview,
  type EphemeralSnapshotPayload,
} from '../../evolu/ephemeralBridge';

const props = defineProps<{
  open: boolean;
  companyId: string;
  documentId: string;
  ephemeralSnapshot?: EphemeralSnapshotPayload | null;
  bridgeCompanyId?: string | null;
}>();

const emit = defineEmits<{
  close: [];
  sent: [delivery: DocumentEmailDelivery];
}>();

const { t } = useI18n();

const loadingPreview = ref(false);
const sending = ref(false);
const error = ref('');
const toInput = ref('');
const ccInput = ref('');
const bccInput = ref('');
const languageId = useId();
const languageNames: Record<SupportedLocale, string> = {
  en: 'English', sk: 'Slovenčina', cs: 'Čeština', de: 'Deutsch', es: 'Español',
};
type DraftChoice = SupportedLocale | 'company';
const selectedDraft = ref<DraftChoice>('company');
const drafts = ref<Partial<Record<DraftChoice, EmailTemplate>>>({});
const draft = computed(() => drafts.value[selectedDraft.value]!);
const availableLanguages = computed(() =>
  (Object.keys(languageNames) as SupportedLocale[]).filter(code => drafts.value[code]),
);
const showLanguages = ref(false);
let draftSession = 0;
const attachmentName = ref('');

function extractError(e: unknown): string {
  if (e instanceof Error && e.message) {
    return e.message;
  }
  const err = e as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } };
  const fieldErrors = err?.response?.data?.errors;
  if (fieldErrors && typeof fieldErrors === 'object') {
    for (const messages of Object.values(fieldErrors)) {
      if (Array.isArray(messages) && messages[0]) {
        return String(messages[0]);
      }
    }
  }
  return (
    err?.response?.data?.message
    ?? err?.response?.data?.errors?.status?.[0]
    ?? t('common.error_generic')
  );
}

function applyPreview(data: DocumentEmailPreview) {
  toInput.value = data.to ?? '';
  attachmentName.value = data.attachment_filename ?? '';
  const initial = { subject: data.subject ?? '', body: data.body ?? '' };
  const stock = data.locale && data.variants?.[data.locale];
  if (!stock || !data.locale) {
    drafts.value = { company: initial };
    return;
  }

  drafts.value = { ...data.variants };
  if (stock.subject === initial.subject && stock.body === initial.body) {
    selectedDraft.value = data.locale;
  } else {
    drafts.value.company = initial;
  }
  showLanguages.value = true;
}

async function send() {
  if (sending.value || loadingPreview.value || !props.open) return;
  const session = draftSession;
  const attemptCompanyId = props.companyId;
  const attemptDocumentId = props.documentId;
  const attemptStartedAt = new Date().toISOString();
  const localRouting = props.ephemeralSnapshot ? companyShareRoutingKey(attemptCompanyId) : null;
  sending.value = true;
  error.value = '';
  try {
    const fields = {
      to: toInput.value,
      cc: ccInput.value || undefined,
      bcc: bccInput.value || undefined,
      subject: draft.value.subject,
      body: draft.value.body,
    };
    const result = props.ephemeralSnapshot
      ? await sendEphemeralEmail(props.ephemeralSnapshot, fields, props.bridgeCompanyId)
      : await invoicingApi.documents.sendEmail<{ email_sent_at?: string }>(props.companyId, props.documentId, fields);
    const delivery = {
      companyId: attemptCompanyId,
      documentId: attemptDocumentId,
      email_sent_at: result?.email_sent_at ?? new Date().toISOString(),
    };
    if (localRouting !== null) {
      // A stalled local worker can finish tracking the delivery after the dialog closes.
      await withTimeout(recordLocalEmailSent(delivery, localRouting), EMAIL_ATTENTION_TIMEOUT_MS).catch(() => undefined);
    }
    if (session === draftSession) {
      emit('sent', delivery);
      emit('close');
    }
  } catch (e: unknown) {
    if (session === draftSession) error.value = extractError(e);
    if (localRouting !== null) {
      void recordLocalEmailFailure(attemptCompanyId, attemptDocumentId, attemptStartedAt);
    }
  } finally {
    sending.value = false;
  }
}

function close() {
  if (!sending.value) emit('close');
}

watch(
  [
    () => props.open,
    () => props.companyId,
    () => props.documentId,
    () => props.bridgeCompanyId,
    // A local delivery timestamp can rebuild the signed invoice's identical API payload.
    () => props.open && props.ephemeralSnapshot ? JSON.stringify(props.ephemeralSnapshot) : null,
  ] as const,
  async ([open, companyId, documentId, bridgeCompanyId], _, onCleanup) => {
    const snapshot = props.ephemeralSnapshot;
    const session = draftSession;
    onCleanup(() => { draftSession++; });
    drafts.value = { company: { subject: '', body: '' } };
    selectedDraft.value = 'company';
    showLanguages.value = false;
    toInput.value = '';
    ccInput.value = '';
    bccInput.value = '';
    attachmentName.value = '';
    error.value = '';
    loadingPreview.value = false;
    if (!open || (!documentId && !snapshot)) return;

    loadingPreview.value = true;
    try {
      const data = snapshot
        ? await previewEphemeralEmail(snapshot, bridgeCompanyId)
        : await invoicingApi.documents.emailPreview<DocumentEmailPreview>(companyId, documentId);
      if (session === draftSession) applyPreview(data);
    } catch (e: unknown) {
      if (session === draftSession) error.value = extractError(e);
    } finally {
      if (session === draftSession) loadingPreview.value = false;
    }
  },
  { immediate: true },
);
</script>
