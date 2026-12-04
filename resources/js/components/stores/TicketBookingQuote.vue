<template>
  <div aria-live="polite" class="space-y-3 rounded-xl border border-gray-600 bg-gray-900 p-4">
    <h4 class="font-semibold text-white">{{ t('tickets.booking.result') }}</h4>
    <div v-for="line in quote.lines" :key="line.ticketTypeId" class="flex flex-wrap justify-between gap-2 text-sm text-gray-200">
      <div class="min-w-0 break-words">
        <p>{{ line.quantity }} × {{ names.get(line.ticketTypeId) }}</p>
        <p v-if="line.discountedQuantity > 0" class="text-green-300">
          {{ t('tickets.booking.discount', { count: line.discountedQuantity, amount: money(line.discount) }) }}
          <template v-if="line.freeQuantity > 0"> · {{ t('tickets.booking.free', { count: line.freeQuantity }) }}</template>
        </p>
      </div>
      <span>{{ money(line.total) }}</span>
    </div>
    <p class="flex flex-wrap justify-between gap-2 border-t border-gray-700 pt-3 font-semibold text-white">
      <span>{{ t('tickets.booking.total') }}</span><span>{{ quote.totalText }} {{ quote.currency }}</span>
    </p>
  </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { BookingQuote } from './ticketBookingEditor';
const props = defineProps<{ quote: BookingQuote; names: Map<string, string> }>();
const { t, locale } = useI18n();
function money(value: number) {
  return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 20 }).format(value) + ' ' + props.quote.currency;
}
</script>
