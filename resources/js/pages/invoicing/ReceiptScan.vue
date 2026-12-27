<template>
  <InvoicingPageShell :title="t('invoicing.receipt_scan_title')" :subtitle="t('invoicing.receipt_scan_subtitle')">
    <template #header>
      <InvoicingAppHeader :show-filter-bar="false" />
    </template>
    <template #toolbar>
      <RouterLink :to="listTo" class="invoicing-back mb-0">← {{ t('invoicing.main_nav_expenses') }}</RouterLink>
    </template>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] items-start">
      <section class="invoicing-card-pad space-y-5">
        <ReceiptPhoneLink :url="inbox.url.value" :hidden="inbox.hidden.value" :opening="inbox.opening.value" :failed="inbox.failed.value" @open="inbox.open" @close="inbox.close" />
        <p v-if="inbox.elsewhere.value.length" class="text-sm text-amber-800">
          {{ t('invoicing.receipt_phone_elsewhere', { count: inbox.elsewhere.value.length }) }}
          <button type="button" class="font-medium underline" @click="discardElsewhere">{{ t('invoicing.receipt_phone_elsewhere_remove') }}</button>
        </p>

        <div>
          <QrCameraScanner @decoded="onCode($event)">
            <label class="invoicing-btn-secondary cursor-pointer gap-2" :class="{ 'opacity-60': readingPhotos }">
              <InvoicingIcons name="photo" />
              {{ readingPhotos ? t('common.loading') : t('invoicing.receipt_scan_photo') }}
              <input type="file" class="sr-only" accept="image/*" multiple :disabled="readingPhotos" @change="onPhotos" />
            </label>
          </QrCameraScanner>
          <p class="mt-1 text-xs text-gray-500">{{ t('invoicing.receipt_scan_photo_hint') }}</p>
        </div>

        <form @submit.prevent="onTyped">
          <label for="receipt-code" class="invoicing-sf-label">{{ t('invoicing.receipt_scan_code_label') }}</label>
          <div class="flex gap-2">
            <input id="receipt-code" v-model="typed" type="text" class="invoicing-sf-input" autocomplete="off" spellcheck="false" />
            <button type="submit" class="invoicing-btn-secondary shrink-0" :disabled="!typed.trim()">
              {{ t('invoicing.receipt_scan_code_add') }}
            </button>
          </div>
          <p class="mt-1 text-xs text-gray-500">{{ t('invoicing.receipt_scan_code_hint') }}</p>
        </form>

        <p v-if="notice" role="status" class="text-sm" :class="notice.warning ? 'text-amber-800' : 'text-green-700'">{{ notice.text }}</p>
        <p class="text-xs text-gray-500">{{ t('invoicing.receipt_scan_privacy') }}</p>
      </section>

      <section class="space-y-3">
        <p v-if="!entries.length" class="invoicing-card-pad text-center text-gray-600">{{ t('invoicing.receipt_scan_empty') }}</p>

        <article v-for="entry in entries" :key="entry.key" class="invoicing-card-pad" :aria-busy="entry.lookup === 'waiting' || entry.state === 'saving'">
          <div class="flex items-start gap-3">
            <input
              v-model="entry.selected"
              type="checkbox"
              class="mt-1"
              :aria-label="t('invoicing.receipt_scan_select')"
              :disabled="!canSave(entry)"
            />
            <div class="min-w-0 flex-1 space-y-3">
              <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span class="font-medium" :class="status(entry).class">{{ status(entry).text }}</span>
                <button v-if="!saving" type="button" class="invoicing-link text-sm" :disabled="removing.has(entry)" @click="discard(entry)">
                  {{ t('invoicing.receipt_scan_remove') }}
                </button>
              </div>

              <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem_8rem]">
                <label class="block">
                  <span class="invoicing-sf-label">{{ t('invoicing.receipt_scan_supplier') }}</span>
                  <input v-model="entry.supplierName" type="text" maxlength="255" class="invoicing-sf-input" :disabled="!editable(entry)" />
                </label>
                <label class="block">
                  <span class="invoicing-sf-label">{{ t('invoicing.receipt_scan_date') }}</span>
                  <input v-model="entry.issueDate" type="date" class="invoicing-sf-input" :disabled="!editable(entry)" />
                </label>
                <label class="block">
                  <span class="invoicing-sf-label">{{ t('invoicing.receipt_scan_total') }}</span>
                  <input v-model="entry.total" type="number" step="0.01" class="invoicing-sf-input" :disabled="!editable(entry)" />
                </label>
              </div>
              <p class="break-all text-xs text-gray-500">{{ receiptNumber(entry) }}</p>

              <p v-if="related(entry)" class="text-sm text-amber-800">
                {{ t(`invoicing.${related(entry)!.key}`) }}
                <RouterLink :to="showTo(related(entry)!.row.id)" target="_blank" rel="opener" class="font-medium underline">
                  {{ related(entry)!.row.internalNumber }}
                </RouterLink>
              </p>
              <p v-if="entry.errorKey" role="alert" class="text-sm text-red-700">{{ t(entry.errorKey) }}</p>

              <ReceiptPhoto v-if="entry.photo && photoOpen(entry)" :file="entry.photo" />

              <div class="flex flex-wrap items-center gap-3 text-sm">
                <button v-if="(entry.lookup === 'unavailable' || (entry.lookup === 'not_found' && !receiptIdentified(entry))) && entry.state === 'review'" type="button" class="invoicing-btn-secondary" :disabled="saving" @click="lookUp(entry)">
                  {{ t('invoicing.receipt_scan_verify_again') }}
                </button>
                <template v-if="photoOpen(entry) && !savedBefore(entry)">
                  <span v-if="entry.photo" class="break-all text-gray-600">{{ t('invoicing.receipt_scan_photo_kept', { file: entry.photo.name }) }}</span>
                  <label class="invoicing-link cursor-pointer">
                    {{ t(entry.photo ? 'invoicing.receipt_scan_change_photo' : 'invoicing.receipt_scan_attach_photo') }}
                    <input type="file" class="sr-only" accept="image/*" @change="onEntryPhoto(entry, $event)" />
                  </label>
                </template>
                <button v-if="entry.state === 'photo_failed' && entry.photo" type="button" class="invoicing-btn-secondary" :disabled="saving || removing.has(entry)" @click="retryPhoto(entry)">
                  {{ t('invoicing.receipt_scan_save_photo') }}
                </button>
                <RouterLink v-if="entry.expenseId" :to="showTo(entry.expenseId)" target="_blank" rel="opener" class="invoicing-link">
                  {{ t('invoicing.receipt_scan_open_expense') }}
                </RouterLink>
              </div>
            </div>
          </div>
        </article>

        <div v-if="entries.length" class="flex flex-wrap items-center justify-end gap-3">
          <span v-if="quota && !quota.unlimited" class="text-sm" :class="quota.can_extract ? 'text-gray-600' : 'text-amber-800'">
            {{ t('invoicing.receipt_scan_quota', { count: quota.free_remaining + quota.purchased_credits }) }}
          </span>
          <button type="button" class="invoicing-btn-primary" :disabled="saving || !chosen.length" @click="saveChosen">
            {{ saving ? t('common.loading') : t('invoicing.receipt_scan_save', { count: chosen.length }) }}
          </button>
        </div>
      </section>
    </div>
  </InvoicingPageShell>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRouter } from 'vue-router';
import InvoicingAppHeader from '../../components/invoicing/InvoicingAppHeader.vue';
import InvoicingPageShell from '../../components/invoicing/InvoicingPageShell.vue';
import InvoicingIcons from '../../components/invoicing/icons/InvoicingIcons.vue';
import QrCameraScanner from '../../components/invoicing/QrCameraScanner.vue';
import ReceiptPhoneLink from '../../components/invoicing/ReceiptPhoneLink.vue';
import ReceiptPhoto from '../../components/invoicing/ReceiptPhoto.vue';
import { useInvoicingExpenses } from '../../composables/useInvoicingExpenses';
import { useInvoicingLayout } from '../../composables/useInvoicingLayout';
import { useReceiptInbox } from '../../composables/useReceiptInbox';
import { receiptEdited, receiptIdentified, receiptNeedsPhoto, receiptReady, useReceiptScan, type ScannedReceipt } from '../../composables/useReceiptScan';
import type { EvoluExpenseRow } from '../../evolu/expenseMap';
import { isInvoicingLocalFirst } from '../../evolu/flags';
import { hasCompleteExpenseAttachment, saveManualExpenseAttachmentArchive } from '../../evolu/manualExpenseAttachment';
import { toAppRows } from '../../evolu/queryLoad';
import {
  findPaidInvoiceExpense, findReceiptExpense, findSimilarExpense, isLiveExpense, receiptAttachmentId, receiptScanId,
  saveReceiptExpense,
} from '../../evolu/receiptExpenseImport';
import type { CompanyId, ExpenseId } from '../../evolu/schema';
import { invoicingApi } from '../../services/api';
import type { SentReceipt } from '../../services/receiptScanLink';
import { parseEkasaCode } from '../../utils/ekasaReceipt';
import { expenseMutationErrorKey, extractionQuotaExceeded } from '../../utils/expenseError';
import { receiptExpensePayload, receiptNumber, receiptNumbers } from '../../utils/receiptExpensePayload';
import { compactReceiptPhoto, readPhotoCodes } from '../../utils/receiptPhoto';

const { t } = useI18n();
const router = useRouter();
const { companyId, rememberCompany } = useInvoicingLayout();
const localFirst = isInvoicingLocalFirst();
const resource = useInvoicingExpenses(companyId);
const rows = computed(() => toAppRows<EvoluExpenseRow>(resource.expenseRows.value));
const { entries, unsaved, add, remove, lookUp } = useReceiptScan();
const inbox = useReceiptInbox(companyId, onSent);

const typed = ref('');
const readingPhotos = ref(false);
const saving = ref(false);
/** Receipts whose copy on the server is being deleted. */
const removing = ref(new Set<ScannedReceipt>());
/** Copies on the server with a photo that the page does not show, because the receipt already had one. */
const unseen = new Set<number>();
type ScanQuota = { unlimited: boolean; free_remaining: number; purchased_credits: number; can_extract: boolean };
const quota = ref<ScanQuota | null>(null);
const notice = ref<{ text: string; warning: boolean } | null>(null);

const listTo = computed(() => ({ name: 'invoicing-expenses', params: { companyId: companyId.value } }));
/** Opened in a new tab with rel="opener": only such a tab gets the recovery phrase of this one, others ask for it. */
const showTo = (id: string) => ({ name: 'invoicing-expense-show', params: { companyId: companyId.value, expenseId: id } });

const editable = (entry: ScannedReceipt) => !saving.value && !removing.value.has(entry) && entry.lookup !== 'waiting' && (entry.state === 'review' || entry.state === 'failed')
  && entry.receipt?.kind !== 'unusable' && receiptIdentified(entry);
/** Whether the photo of the receipt is still to be reviewed and saved. */
const photoOpen = (entry: ScannedReceipt) => receiptNeedsPhoto(entry)
  && (editable(entry) || (entry.state === 'photo_failed' && !saving.value && !removing.value.has(entry)));
const savedBefore = (entry: ScannedReceipt) => entry.expenseId ? null
  : findReceiptExpense(rows.value, companyId.value, receiptNumbers(entry));
const canSave = (entry: ScannedReceipt) => editable(entry) && receiptReady(entry) && !savedBefore(entry);
const chosen = computed(() => entries.value.filter((entry) => entry.selected && canSave(entry)));

function status(entry: ScannedReceipt): { text: string; class: string } {
  const say = (key: string, tone: string) => ({ text: t(`invoicing.${key}`), class: tone });
  if (entry.state === 'saved') return say('receipt_scan_status_saved', 'text-green-700');
  if (entry.state === 'photo_failed') return say('receipt_scan_status_photo_failed', 'text-amber-800');
  if (entry.state === 'saving') return say('receipt_scan_status_saving', 'text-gray-600');
  if (entry.lookup === 'waiting') return say('receipt_scan_status_waiting', 'text-gray-600');
  if (!receiptIdentified(entry)) return say('receipt_scan_status_unidentified', 'text-amber-800');
  if (entry.lookup === 'not_found') return say('receipt_scan_status_not_found', 'text-amber-800');
  if (entry.lookup === 'unavailable') return say('receipt_scan_status_unavailable', 'text-amber-800');
  if (entry.receipt?.kind === 'unusable') return say('receipt_scan_status_unusable', 'text-red-700');
  if (entry.receipt?.kind === 'invoice_payment') return say('receipt_scan_status_invoice_payment', 'text-amber-800');
  if (receiptEdited(entry)) return say('receipt_scan_status_edited', 'text-amber-800');
  return say('receipt_scan_status_found', 'text-green-700');
}

/** An existing expense the user should see before adding this receipt. */
function related(entry: ScannedReceipt): { key: string; row: EvoluExpenseRow } | null {
  if (entry.expenseId || entry.lookup === 'waiting') return null;
  const saved = savedBefore(entry);
  if (saved) return { key: 'receipt_scan_already_saved', row: saved };
  const paid = findPaidInvoiceExpense(rows.value, companyId.value, entry.receipt?.invoiceNumber ?? null);
  if (paid) return { key: 'receipt_scan_pays_expense', row: paid };
  const similar = receiptReady(entry) ? findSimilarExpense(rows.value, companyId.value, receiptExpensePayload(entry, t)) : null;
  return similar ? { key: 'receipt_scan_similar', row: similar } : null;
}

function onCode(text: string, photo: File | null = null): boolean {
  const outcome = add(text, photo);
  if (outcome.status === 'unknown') notice.value = { text: t('invoicing.receipt_scan_not_receipt'), warning: true };
  else if (outcome.status === 'repeated') notice.value = { text: t('invoicing.receipt_scan_repeated'), warning: true };
  else notice.value = { text: t('invoicing.receipt_scan_added'), warning: false };
  return outcome.status !== 'unknown';
}

/** A receipt from a phone. Its copy on the server is kept until the receipt is saved or removed here. */
function onSent({ code, photo }: SentReceipt, id: number) {
  const file = photo && new File([photo as BlobPart], 'receipt.jpg', { type: 'image/jpeg' });
  const outcome = add(code, file);
  if (outcome.status === 'unknown') return void inbox.discard([id]);
  const { entry } = outcome;
  entry.sentIds.push(id);
  if (file && entry.photo && entry.photo !== file) unseen.add(id);
  if (outcome.status === 'added') return void (notice.value = { text: t('invoicing.receipt_phone_received'), warning: false });
  if (file && !entry.photo && entry.expenseId && receiptNeedsPhoto(entry)) {
    // The expense was saved before its photo arrived. Whoever has the QR code can send one, so the user decides.
    // Also during a removal: if that fails, the photo must be offered, or removing again would delete it unseen.
    entry.photo = file;
    entry.state = 'photo_failed';
  } else if (entry.state === 'saved') settle(entry);
}

/**
 * The receipt is saved, so the copies that a phone sent are no longer needed. One that could not be deleted comes
 * back on the next visit as a receipt that is already saved, and so does another photo that the user has not seen.
 */
function settle(entry: ScannedReceipt) {
  // A removal in progress deletes them itself and reports a failure.
  if (removing.value.has(entry)) return;
  const kept = receiptNeedsPhoto(entry) ? entry.sentIds.filter((id) => unseen.has(id)) : [];
  void inbox.discard(entry.sentIds.filter((id) => !kept.includes(id)));
  entry.sentIds = kept;
}

/** A removed receipt would come back on the next visit, so it stays listed until its copies are deleted. */
async function discard(entry: ScannedReceipt) {
  removing.value.add(entry);
  entry.errorKey = null;
  // The photo of the receipt can arrive in the meantime.
  while (entry.sentIds.length && !entry.errorKey) {
    const failed = await inbox.discard(entry.sentIds.splice(0));
    entry.sentIds.unshift(...failed);
    if (failed.length) entry.errorKey = 'invoicing.receipt_phone_remove_failed';
  }
  removing.value.delete(entry);
  if (!entry.errorKey) remove(entry);
}

async function discardElsewhere() {
  if (!window.confirm(t('invoicing.receipt_phone_elsewhere_confirm', { count: inbox.elsewhere.value.length }))) return;
  if (!await inbox.discardElsewhere()) notice.value = { text: t('invoicing.receipt_phone_remove_failed'), warning: true };
}

function onTyped() {
  // A handheld reader sends one code after another, so a read code makes room for the next one.
  if (onCode(typed.value)) typed.value = '';
}

function takeFiles(event: Event): File[] {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files ?? []);
  input.value = '';
  return files;
}

async function onPhotos(event: Event) {
  const files = takeFiles(event);
  const company = companyId.value;
  readingPhotos.value = true;
  notice.value = null;
  const unread: string[] = [];
  try {
    for (const file of files) {
      try {
        const codes = await readPhotoCodes(file, (text) => parseEkasaCode(text) !== null);
        if (companyId.value !== company) return;
        if (!codes.length) { unread.push(file.name); continue; }
        // A photo of several receipts documents each of them.
        for (const code of codes) onCode(code, file);
      } catch {
        unread.push(file.name);
      }
    }
  } finally {
    readingPhotos.value = false;
  }
  if (unread.length) notice.value = { text: t('invoicing.receipt_scan_photo_unread', { files: unread.join(', ') }), warning: true };
}

function onEntryPhoto(entry: ScannedReceipt, event: Event) {
  const [file] = takeFiles(event);
  // Saved with the expense, or by its own button: the user sees every photo first.
  if (file) entry.photo = file;
}

/** An expense saved from this receipt in an earlier visit, when eKasa does not confirm what it states. */
function savedUnconfirmed(entry: ScannedReceipt): EvoluExpenseRow | null {
  if (entry.state !== 'review' && entry.state !== 'failed') return null;
  const row = savedBefore(entry);
  if (!row || entry.lookup === 'not_found') return row;
  // Without an answer from eKasa it is not known whether the photo is needed.
  return entry.receipt && (row.issueDate !== entry.receipt.issueDate || Number(row.total) !== Number(entry.receipt.total)) ? row : null;
}

/** The visit that saved the expense may have ended before its photo was stored, so scanning the receipt again offers to add it. */
const photoChecked = new WeakSet<ScannedReceipt>();
watch(() => entries.value.filter(savedUnconfirmed), (found) => found.forEach(async (entry) => {
  if (photoChecked.has(entry)) return;
  photoChecked.add(entry);
  const company = companyId.value;
  const row = savedUnconfirmed(entry)!;
  try {
    if (await hasCompleteExpenseAttachment(resource.evolu!, company, row.id)) return;
  } catch {
    return;
  }
  if (companyId.value !== company || savedUnconfirmed(entry)?.id !== row.id) return;
  Object.assign(entry, {
    expenseId: row.id, supplierName: row.supplierName ?? '', issueDate: row.issueDate ?? '', total: row.total ?? '',
    selected: false, state: 'photo_failed', errorKey: null,
  });
}));

/** A photo waiting for an expense that was cancelled in the meantime: the receipt is reviewed again, or belongs to its replacement. */
watch(() => saving.value ? [] : entries.value.filter((entry) => entry.state === 'photo_failed'
  && rows.value.some((row) => row.id === entry.expenseId && !isLiveExpense(row, companyId.value))), (found) => found.forEach((entry) => {
  photoChecked.delete(entry);
  Object.assign(entry, { expenseId: null, state: 'review', errorKey: null });
}));

/** Stores the photo that the user saw. One that a phone sent since then waits for the user to select it. */
async function savePhoto(entry: ScannedReceipt, company: string, reviewed: File | null) {
  if (!entry.photo || !receiptNeedsPhoto(entry)) {
    entry.state = 'saved';
    return settle(entry);
  }
  if (entry.photo !== reviewed) return void (entry.state = 'photo_failed');
  try {
    const file = await compactReceiptPhoto(entry.photo, `blocek-${entry.issueDate}.jpg`);
    await saveManualExpenseAttachmentArchive(resource.evolu!, {
      companyId: company, expenseId: entry.expenseId as ExpenseId, attachmentId: receiptAttachmentId(entry.expenseId!, entry.photo), file,
      assertCurrent: (expense) => {
        if (companyId.value !== company || (expense && !isLiveExpense(expense, company))) throw new Error('expense_unavailable');
      },
    });
    entry.state = 'saved';
    entry.errorKey = null;
    settle(entry);
  } catch (error) {
    entry.state = 'photo_failed';
    entry.errorKey = expenseMutationErrorKey(error);
  }
}

/** Details that eKasa filled in use one extraction, exactly like details read from a file. */
async function countScan(entry: ScannedReceipt, company: string): Promise<boolean> {
  if (!entry.receipt) return true;
  try {
    quota.value = await invoicingApi.expenses.ephemeral.countReceiptScan<ScanQuota>(await receiptScanId(resource.evolu!, company, receiptNumbers(entry)[0]));
    return true;
  } catch (error) {
    entry.state = 'failed';
    const exhausted = extractionQuotaExceeded(error);
    if (exhausted) quota.value = { unlimited: false, free_remaining: 0, purchased_credits: 0, can_extract: false };
    entry.errorKey = exhausted ? 'invoicing.receipt_scan_quota_exceeded' : 'invoicing.receipt_scan_count_failed';
    return false;
  }
}

async function saveEntry(entry: ScannedReceipt, company: string, reviewed: File | null) {
  try {
    const result = await saveReceiptExpense(resource.evolu!, company as CompanyId, receiptExpensePayload(entry, t), receiptNumbers(entry));
    if (!result.ok) {
      entry.state = 'failed';
      entry.selected = false;
      entry.errorKey = result.error === 'duplicate' ? 'invoicing.receipt_scan_duplicate' : 'errors.generic';
      return;
    }
    entry.expenseId = result.expenseId;
    entry.selected = false;
  } catch (error) {
    entry.state = 'failed';
    entry.errorKey = expenseMutationErrorKey(error) ?? 'errors.generic';
    return;
  }
  await savePhoto(entry, company, reviewed);
}

async function saveChosen() {
  if (saving.value || !resource.evolu) return;
  // Internal numbers follow the dates of the purchases, not the order of scanning.
  const batch = chosen.value.slice().reverse().sort((a, b) => a.issueDate.localeCompare(b.issueDate));
  const photos = batch.map((entry) => entry.photo);
  const company = companyId.value;
  saving.value = true;
  notice.value = null;
  try {
    // An exhausted limit does not end the batch: receipts filled in by hand need no extraction, and only the
    // server knows which of the others were already counted.
    for (const [index, entry] of batch.entries()) {
      entry.state = 'saving';
      entry.errorKey = null;
      if (await countScan(entry, company)) await saveEntry(entry, company, photos[index]!);
    }
    const count = batch.filter((entry) => entry.expenseId).length;
    if (count) notice.value = { text: t('invoicing.receipt_scan_saved', { count }), warning: false };
  } finally {
    saving.value = false;
  }
}

async function retryPhoto(entry: ScannedReceipt) {
  if (saving.value || removing.value.has(entry)) return;
  saving.value = true;
  try { await savePhoto(entry, companyId.value, entry.photo); }
  finally { saving.value = false; }
}

// Scanned receipts live only on this page. Leaving it loads a new document, which would ask a second time.
let leaving = false;
// A receipt from a phone comes back on the next visit, unless something was filled in here.
const comesBack = (entry: ScannedReceipt) => entry.sentIds.length > 0 && entry.receipt !== null && !receiptEdited(entry)
  && entry.supplierName === (entry.receipt.supplierName ?? '');
const wouldLose = () => unsaved.value.some((entry) => entry.state === 'photo_failed' ? entry.photo !== null : !savedBefore(entry) && !comesBack(entry));
function onBeforeUnload(event: BeforeUnloadEvent) {
  if (!leaving && wouldLose()) event.preventDefault();
}
const mayLeave = () => !saving.value && (!wouldLose() || window.confirm(t('invoicing.receipt_scan_leave')));
onBeforeRouteLeave(() => leaving = mayLeave());
// Switching the company keeps this page, but the receipts were reviewed for the previous company.
onBeforeRouteUpdate((to, from) => {
  if (to.params.companyId === from.params.companyId) return true;
  if (!mayLeave()) return false;
  entries.value = [];
  notice.value = null;
  return true;
});

onMounted(() => {
  if (!localFirst) return void router.replace(listTo.value);
  rememberCompany(companyId.value);
  window.addEventListener('beforeunload', onBeforeUnload);
  void resource.refresh();
  void inbox.poll();
  // Only informs; saving checks the limit itself.
  invoicingApi.expenses.ephemeral.isdocQuota<ScanQuota>().then((value) => { quota.value ??= value; }, () => {});
});
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload));
</script>
