<template>
  <div
    v-if="open"
    ref="dialogRoot"
    tabindex="-1"
    :aria-labelledby="dialogTitleId"
    @keydown="onDialogKeydown"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50"
    role="dialog"
    aria-modal="true"
    @click.self="requestClose"
  >
    <div class="bg-white rounded-lg shadow-xl w-full max-w-xl p-6 relative max-h-[90vh] overflow-y-auto">
      <button
        type="button"
        class="absolute top-3 right-3 text-gray-400 hover:text-gray-700 text-2xl leading-none"
        :aria-label="t('common.close')"
        :disabled="extracting"
        @click="requestClose"
      >
        ×
      </button>

      <h3 :id="dialogTitleId" class="text-lg font-semibold text-gray-900 pr-8">{{ t(source === 'pdf_text' ? 'invoicing.expense_pdf_text_detected_title' : source === 'facturx' ? 'invoicing.expense_facturx_detected_title' : source === 'einvoice' ? 'invoicing.expense_einvoice_detected_title' : 'invoicing.expense_isdoc_detected_title') }}</h3>
      <p class="mt-3 text-sm text-gray-600 leading-relaxed">
        {{ bodyText }}
      </p>

      <p v-if="source === 'pdf_text'" class="mt-2 text-sm text-amber-800">{{ t('invoicing.expense_pdf_text_review_notice') }}</p>
      <p v-else-if="source === 'facturx'" class="mt-2 text-sm text-amber-800">{{ t('invoicing.expense_facturx_review_notice') }}</p>
      <p v-else-if="source === 'einvoice'" class="mt-2 text-sm text-amber-800">{{ t('invoicing.expense_einvoice_review_notice') }}</p>

      <p v-if="quotaHint" class="mt-2 text-xs text-gray-500">
        {{ quotaHint }}
        <template v-if="showTopupLink">
          <span aria-hidden="true"> · </span>
          <button
            type="button"
            class="text-indigo-700 hover:text-indigo-900 hover:underline font-medium"
            @click="showPacks = !showPacks"
          >
            {{ showPacks ? t('invoicing.expense_isdoc_topup_hide') : t('invoicing.expense_isdoc_topup_link') }}
          </button>
        </template>
      </p>
      <p v-else-if="showTopupLink" class="mt-2 text-sm">
        <button
          type="button"
          class="text-indigo-700 hover:text-indigo-900 hover:underline font-medium"
          @click="showPacks = !showPacks"
        >
          {{ showPacks ? t('invoicing.expense_isdoc_topup_hide') : t('invoicing.expense_isdoc_topup_link') }}
        </button>
      </p>

      <div v-if="showPacksSection" class="mt-5 space-y-3">
        <p class="text-sm font-medium text-gray-800">{{ t('invoicing.expense_isdoc_packs_title') }}</p>
        <p class="text-xs text-gray-500">{{ t('invoicing.expense_isdoc_packs_vat') }}</p>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <button
            v-for="pack in packs"
            :key="pack.credits"
            type="button"
            class="rounded-lg border border-gray-200 p-3 text-center hover:border-indigo-400 hover:bg-indigo-50 transition-colors"
            :disabled="purchasing"
            @click="$emit('purchase', pack.credits)"
          >
            <span class="block text-lg font-semibold text-gray-900">{{ pack.credits }}</span>
            <span class="block text-xs text-gray-500">{{ t('invoicing.expense_isdoc_pack_docs') }}</span>
            <span class="block text-sm font-medium text-indigo-700 mt-1">{{ formatEur(pack.price_eur) }}</span>
          </button>
        </div>
        <p class="text-xs text-gray-500">{{ t('invoicing.expense_isdoc_packs_pay_btcpay') }}</p>
      </div>

      <div class="mt-6 flex flex-col sm:flex-row gap-3 justify-end">
        <button type="button" class="invoicing-btn-secondary" :disabled="extracting" @click="requestSkip">
          {{ t('invoicing.expense_isdoc_extract_skip') }}
        </button>
        <button
          v-if="canExtract"
          type="button"
          class="invoicing-btn-primary"
          :disabled="extracting"
          @click="$emit('confirm')"
        >
          {{ extracting ? t('common.loading') : t('invoicing.expense_isdoc_extract_confirm') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import type { ExpenseExtractionSource } from "@/composables/useExpenseIsdocAttachment";
import { useDialogFocus } from "@/composables/useDialogFocus";
import { useId } from "vue";
import { useEffectiveAccess } from "@/composables/useEffectiveAccess";
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

export type IsdocPack = { credits: number; price_eur: number };

export type IsdocExtractQuota = {
  unlimited: boolean;
  can_extract: boolean;
  free_remaining?: number;
  free_limit?: number;
  purchased_credits?: number;
  packs?: IsdocPack[];
  used?: number;
  limit?: number | null;
  remaining?: number | null;
};

const props = defineProps<{
  open: boolean;
  source?: ExpenseExtractionSource | null;
  extracting?: boolean;
  purchasing?: boolean;
  quota: IsdocExtractQuota | null;
  allowPurchases?: boolean;
}>();

const emit = defineEmits<{
  close: [];
  skip: [];
  confirm: [];
  purchase: [credits: number];
}>();

const dialogRoot = ref<HTMLElement | null>(null);
const dialogTitleId = useId();
const { onDialogKeydown } = useDialogFocus(dialogRoot, () => props.open, requestClose);

function requestClose() {
  if (!props.extracting) emit('close');
}

function requestSkip() {
  if (!props.extracting) emit('skip');
}

const { t } = useI18n();
const { purchases } = useEffectiveAccess();

const showPacks = ref(false);

const canExtract = computed(() => props.quota?.can_extract ?? true);

const packs = computed(() => props.allowPurchases !== false && purchases.value.isdoc_packs ? props.quota?.packs ?? [] : []);

const showTopupLink = computed(
  () => !props.quota?.unlimited && packs.value.length > 0 && canExtract.value,
);

const showPacksSection = computed(
  () => packs.value.length > 0 && (!canExtract.value || showPacks.value),
);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      showPacks.value = false;
      return;
    }
    if (!canExtract.value && packs.value.length > 0) {
      showPacks.value = true;
    }
  },
);

const bodyText = computed(() => {
  if (props.quota?.unlimited) {
    return t('invoicing.expense_isdoc_detected_body_unlimited');
  }
  if (!canExtract.value) {
    return t(props.allowPurchases === false
      ? 'invoicing.expense_isdoc_quota_exceeded_local'
      : 'invoicing.expense_isdoc_quota_exceeded');
  }
  const freeRemaining = props.quota?.free_remaining ?? props.quota?.remaining ?? 0;
  const freeLimit = props.quota?.free_limit ?? props.quota?.limit ?? 20;
  const purchased = props.quota?.purchased_credits ?? 0;
  if (purchased > 0 && freeRemaining > 0) {
    return t('invoicing.expense_isdoc_detected_body_mixed', {
      freeRemaining,
      freeLimit,
      purchased,
    });
  }
  if (purchased > 0) {
    return t('invoicing.expense_isdoc_detected_body_purchased', { purchased });
  }
  return t('invoicing.expense_isdoc_detected_body', { remaining: freeRemaining, limit: freeLimit });
});

const quotaHint = computed(() => {
  if (props.quota?.unlimited) return '';
  const parts: string[] = [];
  const freeRem = props.quota?.free_remaining ?? 0;
  const purchased = props.quota?.purchased_credits ?? 0;
  if (freeRem > 0) parts.push(t('invoicing.expense_isdoc_hint_free', { count: freeRem }));
  if (purchased > 0) parts.push(t('invoicing.expense_isdoc_hint_purchased', { count: purchased }));
  return parts.join(' · ');
});

function formatEur(amount: number) {
  return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'EUR' }).format(amount);
}
</script>
