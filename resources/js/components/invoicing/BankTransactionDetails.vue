<template>
  <div class="min-w-0" @mouseenter="open" @mouseleave="scheduleClose">
    <template v-if="rows.length">
      <button
        ref="trigger"
        type="button"
        class="block max-w-full truncate text-left cursor-help rounded-sm decoration-dotted decoration-gray-400 underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        :class="triggerClass"
        :aria-expanded="visible"
        :aria-describedby="visible ? panelId : undefined"
        @focus="open"
        @blur="scheduleClose"
        @click.stop="open"
        @keydown.esc="close"
        @keydown.enter.stop
        @keydown.space.stop
      >
        {{ label }}
      </button>
      <Teleport to="body">
        <div
          v-if="visible"
          :id="panelId"
          ref="panel"
          role="tooltip"
          class="fixed z-[60] w-80 max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain rounded-md border border-gray-200 bg-white p-3 text-sm text-gray-800 shadow-lg"
          :style="position"
          @mouseenter="open"
          @mouseleave="scheduleClose"
        >
          <p class="font-semibold tabular-nums">{{ summary }}</p>
          <dl class="mt-2 space-y-2">
            <div v-for="row in rows" :key="row.label">
              <dt class="text-xs uppercase tracking-wide text-gray-500">{{ row.label }}</dt>
              <dd class="break-words whitespace-pre-line select-text">{{ row.value }}</dd>
            </div>
          </dl>
        </div>
      </Teleport>
    </template>
    <div v-else class="truncate" :class="triggerClass">{{ label }}</div>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import type { BankTxApiRow } from '../../evolu/bankMap';

/** Full bank-movement text for a truncated list cell, on hover, keyboard focus or tap. */
const props = defineProps<{
  transaction: BankTxApiRow;
  /** Truncated text shown in the list. */
  label: string;
  /** Amount and booking date already formatted by the list. */
  summary: string;
  triggerClass?: string;
}>();
const { t } = useI18n();
const panelId = `bank-tx-details-${useId()}`;
const trigger = ref<HTMLElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const visible = ref(false);
const position = ref<Record<string, string>>({});
let closeTimer: number | null = null;

const rows = computed(() => [
  { label: t('invoicing.bank_col_counterparty'), value: props.transaction.counterparty_name?.trim() },
  { label: t('invoicing.bank_detail_reference'), value: props.transaction.reference?.trim() },
  { label: t('invoicing.bank_detail_counterparty_iban'), value: props.transaction.counterparty_iban?.trim() },
  { label: t('invoicing.bank_col_vs'), value: props.transaction.variable_symbol?.trim() },
].filter((row): row is { label: string; value: string } => Boolean(row.value)));

/**
 * Anchor to the viewport so the surrounding scrollable table cannot clip the panel.
 * The panel takes the roomier side of the trigger and scrolls inside whatever height is left there.
 */
function place() {
  const rect = trigger.value?.getBoundingClientRect();
  if (!rect) return;
  const left = `${Math.max(8, Math.min(rect.left, window.innerWidth - 328))}px`;
  const below = window.innerHeight - rect.bottom;
  const above = below < 240 && rect.top > below;
  const maxHeight = `${Math.max(96, (above ? rect.top : below) - 14)}px`;
  position.value = above
    ? { left, maxHeight, bottom: `${window.innerHeight - rect.top + 6}px` }
    : { left, maxHeight, top: `${rect.bottom + 6}px` };
}

function cancelClose() {
  if (closeTimer !== null) window.clearTimeout(closeTimer);
  closeTimer = null;
}

function open() {
  cancelClose();
  if (visible.value || !rows.value.length) return;
  place();
  visible.value = true;
  window.addEventListener('scroll', closeFromOutside, { capture: true, passive: true });
  window.addEventListener('resize', close);
  document.addEventListener('pointerdown', closeFromOutside);
}

/**
 * Touch devices have no hover or reliable blur, so a tap elsewhere dismisses the panel, and so does
 * scrolling the page, which would detach the panel from its trigger. Scrolling the panel's own text does not.
 */
function closeFromOutside(event: Event) {
  const target = event.target instanceof Node ? event.target : null;
  if (!target || (!trigger.value?.contains(target) && !panel.value?.contains(target))) close();
}

function close() {
  cancelClose();
  visible.value = false;
  window.removeEventListener('scroll', closeFromOutside, { capture: true });
  window.removeEventListener('resize', close);
  document.removeEventListener('pointerdown', closeFromOutside);
}

/** A short grace period lets the pointer travel into the panel to select and copy text. */
function scheduleClose() {
  cancelClose();
  closeTimer = window.setTimeout(close, 150);
}

onBeforeUnmount(close);
</script>
