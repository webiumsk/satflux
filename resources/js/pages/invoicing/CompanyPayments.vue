<template>
  <InvoicingPageShell content-class="pb-8">
    <template #header>
      <InvoicingAppHeader ref="appHeaderRef"
        :show-filter-bar="false"
        :show-mobile-filters="activeTab === 'transactions' && hasBankAccount"
        :mobile-filter-active-count="mobileFilterActiveCount"
        @mobile-filter-apply="onMobileFilterApply"
        @mobile-filter-clear="clearFilters"
      >
        <template #mobile-filters>
          <InvoicingRecordFilterBar
            ref="mobileFiltersRef" kind="bank" layout="drawer"
            :container-class="INVOICING_CONTAINER_CLASS" :status-filters="statusFilters"
            :active-filter="matchFilter" :issue-period="issuePeriod"
            :advanced-draft="advancedDraft" :has-active-advanced="hasActiveAdvanced"
            @filter-change="setMatchFilter" @period-change="applyPeriod"
            @advanced-open="resetAdvancedDraft" @advanced-apply="applyAdvanced"
          />
        </template>
        <template #mobile-actions>
          <button
            type="button"
            class="invoicing-btn-secondary w-full"
            @click="activeTab = 'import'"
          >
            {{ t("invoicing.bank_tab_import") }}
          </button>
        </template>
      </InvoicingAppHeader>
    </template>
    <template #subheader>
      <InvoicingRecordFilterBar
        v-if="activeTab === 'transactions' && hasBankAccount"
        ref="desktopFiltersRef" kind="bank" :container-class="INVOICING_CONTAINER_CLASS"
        :status-filters="statusFilters" :active-filter="matchFilter" :issue-period="issuePeriod"
        :advanced-draft="advancedDraft" :has-active-advanced="hasActiveAdvanced"
        @filter-change="setMatchFilter" @period-change="applyPeriod"
        @advanced-open="resetAdvancedDraft" @advanced-apply="applyAdvanced"
      >
        <template #actions>
          <button v-if="hasActiveFilters" type="button" class="invoicing-btn-secondary" @click="clearFilters">
            {{ t('invoicing.filter_clear') }}
          </button>
          <button type="button" class="invoicing-btn-secondary" @click="activeTab = 'import'">
            {{ t('invoicing.bank_tab_import') }}
          </button>
        </template>
      </InvoicingRecordFilterBar>
    </template>

    <div v-if="!summaryLoaded" class="invoicing-muted py-8">
      {{ t("common.loading") }}
    </div>

    <div v-else-if="!hasBankAccount" class="invoicing-card-pad max-w-xl">
      <h1 class="invoicing-title mb-2">
        {{ t("invoicing.main_nav_payments") }}
      </h1>
      <p class="text-sm text-gray-600 mb-4">
        {{ t("invoicing.bank_no_bank_account") }}
      </p>
      <RouterLink
        :to="{ name: 'invoicing-company', params: { companyId: companyId } }"
        class="invoicing-btn-primary inline-flex"
      >
        {{ t("invoicing.bank_setup_bank_account") }}
      </RouterLink>
    </div>

    <template v-else>
      <h1 class="invoicing-title mb-4">
        {{ t("invoicing.main_nav_payments") }}
      </h1>

      <div
        class="flex gap-2 mb-4 border-b border-gray-200 overflow-x-auto flex-nowrap md:flex-wrap"
      >
        <button
          type="button"
          class="px-3 py-2 text-sm font-medium"
          :class="
            activeTab === 'transactions'
              ? 'border-b-2 border-indigo-600 text-indigo-700'
              : 'text-gray-600'
          "
          @click="activeTab = 'transactions'"
        >
          {{ t("invoicing.bank_tab_transactions") }}
        </button>
        <button
          type="button"
          class="px-3 py-2 text-sm font-medium"
          :class="
            activeTab === 'import'
              ? 'border-b-2 border-indigo-600 text-indigo-700'
              : 'text-gray-600'
          "
          @click="activeTab = 'import'"
        >
          {{ t("invoicing.bank_tab_import") }}
        </button>
      </div>

      <div
        v-if="activeTab === 'import'"
        class="invoicing-card-pad space-y-4 max-w-xl"
      >
        <p class="text-sm text-gray-600">
          {{ t("invoicing.bank_import_help") }}
        </p>
        <form class="space-y-3" @submit.prevent="upload">
          <input
            type="file"
            accept=".csv,.txt,.xml"
            class="block w-full text-sm"
            @change="onFile"
          />
          <select v-model="importFormat" class="invoicing-sf-input w-full">
            <option value="">{{ t("invoicing.bank_format_auto") }}</option>
            <option value="csv">CSV</option>
            <option value="wise">Wise CSV</option>
            <option value="camt053">CAMT.053 XML</option>
          </select>
          <button
            type="submit"
            class="invoicing-btn-primary"
            :disabled="!importFile || importing"
          >
            {{
              importing
                ? t("common.loading")
                : t("invoicing.bank_import_submit")
            }}
          </button>
        </form>
        <div v-if="hasBankAccount" class="text-sm border-t pt-4">
          <p class="font-medium text-gray-800">
            {{ t("invoicing.bank_inbound_title") }}
          </p>
          <p v-if="bank.localFirst" class="text-gray-600 text-xs mt-1">
            {{ t("invoicing.bank_inbound_local_first_hint") }}
          </p>
          <p v-if="inboundBridgeMissing" class="text-amber-700 text-xs mt-2">
            {{ t("invoicing.bank_inbound_bridge_missing") }}
          </p>
          <template v-else-if="inboundEmail">
            <p class="text-gray-600 mt-1">
              {{
                t("invoicing.bank_inbound_help", {
                  max: inboundMaxLength || 50,
                })
              }}
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
              <code
                class="flex-1 min-w-0 p-2 bg-gray-100 rounded text-xs break-all"
                >{{ inboundEmail }}</code
              >
              <button
                type="button"
                class="invoicing-btn-secondary text-xs shrink-0"
                @click="copyInboundEmail"
              >
                <span aria-live="polite" aria-atomic="true">
                  {{
                    inboundCopied
                      ? t("invoicing.bank_inbound_copied")
                      : t("invoicing.bank_inbound_copy")
                  }}
                </span>
              </button>
            </div>
            <p v-if="inboundMaxLength" class="text-gray-500 text-xs mt-1">
              {{
                t("invoicing.bank_inbound_length", {
                  current: inboundLength,
                  max: inboundMaxLength,
                })
              }}
            </p>
            <p v-if="!inboundEnabled" class="text-amber-700 text-xs mt-1">
              {{ t("invoicing.bank_inbound_disabled") }}
            </p>
          </template>
        </div>
        <div v-if="hasBankAccount" class="text-sm border-t pt-4 space-y-3">
          <p class="font-medium text-gray-800">
            {{ t("invoicing.bank_wise_title") }}
          </p>
          <p class="text-gray-600 text-xs">
            {{ t("invoicing.bank_wise_help") }}
          </p>
          <p v-if="bank.localFirst" class="text-gray-600 text-xs">
            {{ t("invoicing.bank_wise_local_first_hint") }}
          </p>
          <p v-if="wiseBridgeMissing" class="text-amber-700 text-xs">
            {{ t("invoicing.bank_wise_bridge_missing") }}
          </p>
          <template v-else>
            <div v-if="wiseConnectionCheckFailed" class="space-y-2" role="status">
              <p class="text-amber-700 text-xs">
                {{ t("invoicing.bank_wise_connection_check_failed") }}
              </p>
              <button
                type="button"
                class="invoicing-btn-secondary text-xs"
                :disabled="wiseStatusRefreshing"
                @click="refreshWiseStatus"
              >
                {{ wiseStatusRefreshing ? t("common.loading") : t("common.retry") }}
              </button>
            </div>
            <p v-if="wiseStatus?.connected && !wiseConnectionCheckFailed" class="text-green-700 text-xs">
              {{ t("invoicing.bank_wise_connected") }}
              <span v-if="wiseStatus?.last_sync_at">
                ·
                {{
                  t("invoicing.bank_wise_last_sync", {
                    at: formatWiseSyncAt(wiseStatus.last_sync_at),
                  })
                }}
              </span>
            </p>
            <form
              v-if="!wiseStatus?.connected && !wiseConnectionCheckFailed"
              class="space-y-2"
              @submit.prevent="connectWise"
            >
              <label class="block text-xs text-gray-600" for="wise-api-token">
                {{ t("invoicing.bank_wise_token_label") }}
              </label>
              <input
                id="wise-api-token"
                v-model="wiseToken"
                type="password"
                autocomplete="off"
                class="invoicing-sf-input w-full"
                :placeholder="t('invoicing.bank_wise_token_placeholder')"
              />
              <p class="text-gray-500 text-xs">
                {{ t("invoicing.bank_wise_token_hint") }}
              </p>
              <button
                type="submit"
                class="invoicing-btn-secondary text-xs"
                :disabled="!wiseToken.trim() || wiseConnecting"
              >
                {{
                  wiseConnecting
                    ? t("common.loading")
                    : t("invoicing.bank_wise_connect")
                }}
              </button>
            </form>
            <div v-else-if="!wiseConnectionCheckFailed" class="flex flex-wrap gap-2">
              <button
                type="button"
                class="invoicing-btn-primary text-xs"
                :disabled="wiseSyncing"
                @click="syncWise"
              >
                {{
                  wiseSyncing
                    ? t("common.loading")
                    : t("invoicing.bank_wise_sync")
                }}
              </button>
              <button
                type="button"
                class="invoicing-btn-secondary text-xs"
                :disabled="wiseConnecting"
                @click="showWiseReconnect = true"
              >
                {{ t("invoicing.bank_wise_reconnect") }}
              </button>
            </div>
            <form
              v-if="showWiseReconnect && !wiseConnectionCheckFailed"
              class="space-y-2 border-t pt-3"
              @submit.prevent="connectWise"
            >
              <input
                v-model="wiseToken"
                type="password"
                autocomplete="off"
                class="invoicing-sf-input w-full"
                :placeholder="t('invoicing.bank_wise_token_placeholder')"
              />
              <button
                type="submit"
                class="invoicing-btn-secondary text-xs"
                :disabled="!wiseToken.trim() || wiseConnecting"
              >
                {{
                  wiseConnecting
                    ? t("common.loading")
                    : t("invoicing.bank_wise_connect")
                }}
              </button>
            </form>
            <p v-if="wiseSyncResult && !wiseConnectionCheckFailed" class="text-green-700 text-xs">
              {{ t("invoicing.bank_import_result", wiseSyncResult) }}
            </p>
          </template>
        </div>
        <ul v-if="batches.length" class="text-sm space-y-2 border-t pt-4">
          <li
            v-for="b in batches"
            :key="b.id"
            class="flex justify-between gap-2"
          >
            <span
              >{{ b.filename || b.source }} · {{ b.imported_count }}/{{
                b.row_count
              }}</span
            >
            <button
              v-if="b.can_auto_match ?? b.imported_count > 0"
              type="button"
              class="text-indigo-600 hover:underline"
              @click="autoMatchBatch(b.id)"
            >
              {{ t("invoicing.bank_auto_match_batch") }}
            </button>
          </li>
        </ul>
        <p v-if="importResult" class="text-sm text-green-700">
          {{ t("invoicing.bank_import_result", importResult) }}
        </p>
      </div>

      <div v-else>
        <div v-if="loading" class="invoicing-muted py-8">
          {{ t("common.loading") }}
        </div>
        <template v-else>
          <div
            v-if="transactions.length === 0"
            class="invoicing-card-pad text-center text-gray-600 mb-6"
          >
            <p>{{ t(hasActiveFilters ? 'invoicing.filter_no_results' : 'invoicing.bank_no_transactions') }}</p>
            <button v-if="hasActiveFilters" type="button" class="invoicing-btn-secondary mt-3" @click="clearFilters">
              {{ t('invoicing.filter_clear') }}
            </button>
          </div>
          <div v-else class="invoicing-card overflow-hidden mb-6">
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-sm bank-movements-table">
                <thead
                  class="bg-gray-50 border-b text-gray-600 text-xs uppercase tracking-wide"
                >
                  <tr>
                    <th class="w-3 p-0"></th>
                    <th class="text-left p-3">
                      {{ t("invoicing.bank_col_amount_date") }}
                    </th>
                    <th class="text-left p-3">
                      {{ t("invoicing.bank_col_vs") }}
                    </th>
                    <th class="text-left p-3">
                      {{ t("invoicing.bank_col_account") }}
                    </th>
                    <th class="text-left p-3">
                      {{ t("invoicing.bank_col_counterparty") }}
                    </th>
                    <th class="text-left p-3">
                      {{ t("invoicing.bank_col_document") }}
                    </th>
                    <th class="p-3 text-right">
                      {{ t("invoicing.bank_col_actions") }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="tx in transactions"
                    :key="tx.id"
                    class="border-b hover:bg-gray-50 bank-movement-row"
                    :class="
                      tx.direction === 'credit'
                        ? 'bank-movement-row--credit'
                        : 'bank-movement-row--debit'
                    "
                  >
                    <td class="relative w-3 p-0 align-stretch">
                      <span
                        class="status-corner"
                        :class="pairingCornerClass(tx)"
                      ></span>
                    </td>
                    <td class="p-3 whitespace-nowrap">
                      <div
                        class="font-semibold tabular-nums"
                        :class="
                          tx.direction === 'credit'
                            ? 'text-emerald-700'
                            : 'text-red-600'
                        "
                      >
                        {{ formatSignedAmount(tx) }}
                      </div>
                      <div class="text-xs text-gray-500 mt-0.5">
                        {{ formatDate(tx.booked_at) }}
                      </div>
                    </td>
                    <td class="p-3">{{ tx.variable_symbol || "-" }}</td>
                    <td class="p-3 whitespace-nowrap text-gray-600">
                      {{ bankAccountLabel || "-" }}
                    </td>
                    <td class="p-3 max-w-[240px]">
                      <BankTransactionDetails
                        :transaction="tx"
                        :label="counterpartyDisplay(tx)"
                        :summary="`${formatSignedAmount(tx)} · ${formatDate(tx.booked_at)}`"
                      />
                      <div
                        v-if="counterpartySubtext(tx)"
                        class="text-xs text-gray-500 truncate mt-0.5"
                      >
                        {{ counterpartySubtext(tx) }}
                      </div>
                    </td>
                    <td class="p-3">
                      <RouterLink
                        v-if="linkedDocument(tx)"
                        :to="documentShowTo(linkedDocument(tx)!)"
                        class="text-indigo-600 hover:text-indigo-800 hover:underline inline-flex items-center gap-1"
                      >
                        {{ linkedDocument(tx)!.number }}
                        <span aria-hidden="true">↗</span>
                      </RouterLink>
                      <RouterLink
                        v-else-if="linkedExpense(tx)"
                        :to="{
                          name: 'invoicing-expense-show',
                          params: {
                            companyId,
                            expenseId: linkedExpense(tx)!.id,
                          },
                        }"
                        class="text-indigo-600 hover:text-indigo-800 hover:underline inline-flex items-center gap-1"
                      >
                        {{ linkedExpense(tx)!.internal_number }}
                        <span aria-hidden="true">↗</span>
                      </RouterLink>
                      <span
                        v-else-if="tx.match_status === 'ignored'"
                        class="text-gray-500"
                      >
                        {{ t("invoicing.bank_status_ignored") }}
                      </span>
                      <span v-else class="text-gray-400">-</span>
                      <p v-if="tx.bank_match_conflict" class="text-xs text-amber-800 mt-1 whitespace-normal" role="status">
                        {{ t('invoicing.bank_expense_match_conflict') }}
                      </p>
                    </td>
                    <td class="p-3 text-right space-x-2 whitespace-nowrap">
                      <template v-if="tx.match_status === 'unmatched' && !tx.bank_match_conflict">
                        <button
                          type="button"
                          class="bank-action-link"
                          @click="ignoreTx(tx)"
                        >
                          {{ t("invoicing.bank_ignore") }}
                        </button>
                        <button
                          v-if="canMatchExistingExpense(tx)"
                          type="button"
                          class="bank-action-link bank-action-link--primary"
                          @click="openExpenseMatch(tx)"
                        >
                          {{ t("invoicing.bank_match_expense") }}
                        </button>
                        <button
                          v-if="tx.direction === 'debit'"
                          type="button"
                          class="bank-action-link"
                          @click="openCreateExpense(tx)"
                        >
                          {{ t("invoicing.bank_create_expense") }}
                        </button>
                        <button
                          v-if="tx.direction === 'credit'"
                          type="button"
                          class="bank-action-link bank-action-link--primary"
                          @click="openMatch(tx)"
                        >
                          {{ t("invoicing.bank_match") }}
                        </button>
                      </template>
                      <button
                        v-else-if="tx.match_status === 'matched' || tx.bank_match_conflict"
                        type="button"
                        class="bank-action-link"
                        @click="unmatchTx(tx)"
                      >
                        {{ t("invoicing.bank_unmatch") }}
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="md:hidden divide-y divide-gray-100">
              <InvoicingMobileCard v-for="tx in transactions" :key="tx.id">
                <div class="relative pl-3">
                  <span
                    class="status-corner absolute left-0 top-0"
                    :class="pairingCornerClass(tx)"
                  />
                  <div class="flex justify-between gap-2">
                    <div class="min-w-0">
                      <p
                        class="font-semibold tabular-nums"
                        :class="
                          tx.direction === 'credit'
                            ? 'text-emerald-700'
                            : 'text-red-600'
                        "
                      >
                        {{ formatSignedAmount(tx) }}
                      </p>
                      <p class="text-xs text-gray-500">
                        {{ formatDate(tx.booked_at) }}
                      </p>
                      <BankTransactionDetails
                        class="mt-1"
                        trigger-class="text-sm text-gray-700"
                        :transaction="tx"
                        :label="counterpartyDisplay(tx)"
                        :summary="`${formatSignedAmount(tx)} · ${formatDate(tx.booked_at)}`"
                      />
                      <p v-if="tx.bank_match_conflict" class="text-xs text-amber-800 mt-1" role="status">
                        {{ t('invoicing.bank_expense_match_conflict') }}
                      </p>
                    </div>
                  </div>
                </div>
                <template #actions>
                  <InvoicingRowActionsMenu>
                    <button
                      v-if="tx.match_status === 'unmatched' && !tx.bank_match_conflict"
                      type="button"
                      class="invoicing-dropdown-item"
                      @click="ignoreTx(tx)"
                    >
                      {{ t("invoicing.bank_ignore") }}
                    </button>
                    <button
                      v-if="
                        tx.match_status === 'unmatched' && !tx.bank_match_conflict &&
                        tx.direction === 'credit'
                      "
                      type="button"
                      class="invoicing-dropdown-item"
                      @click="openMatch(tx)"
                    >
                      {{ t("invoicing.bank_match") }}
                    </button>
                    <button
                      v-if="canMatchExistingExpense(tx)"
                      type="button"
                      class="invoicing-dropdown-item"
                      @click="openExpenseMatch(tx)"
                    >
                      {{ t("invoicing.bank_match_expense") }}
                    </button>
                    <button
                      v-if="
                        tx.match_status === 'unmatched' && !tx.bank_match_conflict &&
                        tx.direction === 'debit'
                      "
                      type="button"
                      class="invoicing-dropdown-item"
                      @click="openCreateExpense(tx)"
                    >
                      {{ t("invoicing.bank_create_expense") }}
                    </button>
                    <button
                      v-if="tx.match_status === 'matched' || tx.bank_match_conflict"
                      type="button"
                      class="invoicing-dropdown-item"
                      @click="unmatchTx(tx)"
                    >
                      {{ t("invoicing.bank_unmatch") }}
                    </button>
                  </InvoicingRowActionsMenu>
                </template>
              </InvoicingMobileCard>
            </div>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="invoicing-card-pad">
              <p class="text-xs text-gray-600 mb-3">{{ t('invoicing.bank_filter_summary_scope') }}</p>
              <h3
                class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3"
              >
                {{ t("invoicing.legend_title") }}
              </h3>
              <ul class="space-y-2 text-sm text-gray-700">
                <li
                  v-for="item in legendItems"
                  :key="item.kind"
                  class="flex items-center gap-3"
                >
                  <span
                    class="status-corner shrink-0 static"
                    :class="`status-corner--${item.kind}`"
                  ></span>
                  <span>{{ item.label }}</span>
                </li>
              </ul>
            </div>

            <div class="invoicing-card-pad">
              <h3
                v-if="bankAccountLabel && summarySections.length <= 1"
                class="text-sm font-semibold text-gray-800 mb-3"
              >
                {{ bankAccountLabel }}
              </h3>
              <div
                v-for="(section, index) in summarySections"
                :key="section.currency"
                :class="{ 'mt-4 pt-4 border-t': index > 0 }"
              >
                <h4
                  v-if="summarySections.length > 1"
                  class="text-sm font-semibold text-gray-800 mb-2"
                >
                  {{
                    bankAccountLabel
                      ? `${bankAccountLabel} · ${section.currency}`
                      : section.currency
                  }}
                </h4>
                <dl class="space-y-2 text-sm">
                  <div class="flex justify-between gap-4">
                    <dt class="text-gray-600">
                      {{ t("invoicing.bank_summary_credit") }}
                    </dt>
                    <dd
                      class="text-emerald-700 font-medium tabular-nums text-right"
                    >
                      {{ section.credit_count }}
                      ({{
                        formatSummaryAmount(
                          section.credit_total,
                          section.currency,
                        )
                      }})
                    </dd>
                  </div>
                  <div class="flex justify-between gap-4">
                    <dt class="text-gray-600">
                      {{ t("invoicing.bank_summary_debit") }}
                    </dt>
                    <dd
                      class="text-red-600 font-medium tabular-nums text-right"
                    >
                      {{ section.debit_count }}
                      ({{
                        formatSummaryAmount(
                          section.debit_total,
                          section.currency,
                          true,
                        )
                      }})
                    </dd>
                  </div>
                  <div class="flex justify-between gap-4 border-t pt-2">
                    <dt class="text-gray-800 font-medium">
                      {{ t("invoicing.bank_summary_balance") }}
                    </dt>
                    <dd
                      class="font-semibold tabular-nums text-right"
                      :class="
                        parseFloat(section.balance) >= 0
                          ? 'text-emerald-700'
                          : 'text-red-600'
                      "
                    >
                      {{
                        formatSummaryAmount(
                          section.balance,
                          section.currency,
                          parseFloat(section.balance) < 0,
                        )
                      }}
                    </dd>
                  </div>
                  <div
                    v-if="accountBalanceFor(section.currency)"
                    class="flex justify-between gap-4 border-t pt-2"
                  >
                    <dt class="text-gray-800 font-medium">
                      {{ t("invoicing.bank_summary_account_balance") }}
                    </dt>
                    <dd
                      class="font-semibold tabular-nums text-right text-gray-900"
                    >
                      {{
                        formatSummaryAmount(
                          accountBalanceFor(section.currency)!.amount,
                          section.currency,
                        )
                      }}
                      <span class="block text-xs font-normal text-gray-500">
                        {{
                          formatDate(accountBalanceFor(section.currency)!.as_of)
                        }}
                      </span>
                    </dd>
                  </div>
                </dl>
              </div>
            </div>
          </div>
        </template>
      </div>
    </template>

    <BankExpenseMatchModal
      :transaction="expenseMatchTx"
      :suggestions="expenseSuggestions"
      :loading="expenseSuggestionsLoading"
      :saving="matchingExpense"
      :error="expenseMatchError"
      @close="closeExpenseMatch"
      @confirm="confirmExpenseMatch"
    />

    <BankCreateExpenseModal
      :open="!!expenseModalTx"
      :currency="expenseModalTx?.currency || 'EUR'"
      :initial="expenseDraft"
      :saving="creatingExpense"
      :error="expenseError"
      @close="closeCreateExpense"
      @submit="submitCreateExpense"
    />

    <div
      v-if="matchModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      @click.self="matchModal = null"
    >
      <div class="bg-white rounded-lg shadow-xl max-w-lg w-full p-4 space-y-3">
        <h3 class="font-semibold">{{ t("invoicing.bank_match_title") }}</h3>
        <p class="text-sm text-gray-600">
          VS {{ matchModal.variable_symbol || "-" }} ·
          {{ formatSignedAmount(matchModal) }}
        </p>
        <div v-if="suggestionsLoading" class="text-sm">
          {{ t("common.loading") }}
        </div>
        <ul v-else class="max-h-60 overflow-y-auto space-y-2 text-sm">
          <li
            v-for="s in suggestions"
            :key="s.document.id"
            class="flex justify-between gap-2 border rounded p-2"
          >
            <span>
              {{ s.document.number }} ·
              {{ formatMoney(s.document.total, s.document.currency) }}
              <span
                v-if="s.reason !== 'variable_symbol'"
                class="text-amber-600 text-xs"
                >({{ s.reason }})</span
              >
            </span>
            <button
              type="button"
              class="text-indigo-600 shrink-0"
              @click="confirmMatch(s.document.id)"
            >
              {{ t("invoicing.bank_match_confirm") }}
            </button>
          </li>
        </ul>
        <p
          v-if="!suggestionsLoading && suggestions.length === 0"
          class="text-sm text-gray-500"
        >
          {{ t("invoicing.bank_no_suggestions") }}
        </p>
        <button
          type="button"
          class="invoicing-btn-secondary w-full"
          @click="matchModal = null"
        >
          {{ t("common.cancel") }}
        </button>
      </div>
    </div>
  </InvoicingPageShell>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { useI18n } from "vue-i18n";
import InvoicingPageShell from "../../components/invoicing/InvoicingPageShell.vue";
import InvoicingAppHeader from "../../components/invoicing/InvoicingAppHeader.vue";
import InvoicingRecordFilterBar from "../../components/invoicing/InvoicingRecordFilterBar.vue";
import { resolveIssuePeriodRange, type IssuePeriodState } from "../../composables/useInvoicingIssuePeriod";
import { normalizeBankListFilters, type BankListFilterOptions } from "../../evolu/bankListFilters";
import InvoicingMobileCard from "../../components/invoicing/InvoicingMobileCard.vue";
import InvoicingRowActionsMenu from "../../components/invoicing/InvoicingRowActionsMenu.vue";
import BankExpenseMatchModal from "../../components/invoicing/BankExpenseMatchModal.vue";
import BankTransactionDetails from "../../components/invoicing/BankTransactionDetails.vue";
import type { BankExpenseMatchSuggestion } from "../../evolu/bankExpenseManualMatching";
import BankCreateExpenseModal, {
  type BankExpenseDraft,
} from "../../components/invoicing/BankCreateExpenseModal.vue";
import { INVOICING_CONTAINER_CLASS, useInvoicingLayout } from "../../composables/useInvoicingLayout";
import { useInvoicingCompanySummary } from "../../composables/useInvoicingCompanySummary";
import { useInvoicingBankPayments } from "../../composables/useInvoicingBankPayments";
import { invoicingDocumentRoutesForType } from "../../composables/useInvoicingDocumentRoutes";
import { useFlashStore } from "../../store/flash";
import { expenseMutationErrorKey } from "../../utils/expenseError";
import { invoicingApi } from "../../services/api";
import { ensureBridgeCompanyIdForLocalCompany } from "../../evolu/bridgeCompanyEnsure";

// One row type for the whole page: the local duplicate drifted from the
// API shape and tripped exactOptionalPropertyTypes at every call site.
type BankTx = import("@/evolu/bankMap").BankTxApiRow;
type LinkedDocument = NonNullable<NonNullable<BankTx["match"]>["document"]>;
type LinkedExpense = NonNullable<BankTx["expense"]>;

const { t, locale } = useI18n();
const route = useRoute();
const { rememberCompany } = useInvoicingLayout();
const { hasBankAccount, summaryLoaded, bankAccountLabel, defaultCurrency } =
  useInvoicingCompanySummary();
const flashStore = useFlashStore();

const companyId = computed(() => route.params.companyId as string);
const bank = useInvoicingBankPayments(companyId, defaultCurrency);

const loading = bank.loading;
const transactions = bank.transactions;
const summary = bank.summary;
const batches = bank.batches;
const matchFilter = ref(route.query?.match_status === "unmatched" ? "unmatched" : "all");

const issuePeriod = reactive<IssuePeriodState>({ preset: "all", customFrom: "", customTo: "" });
const defaultBankAdvanced = () => ({ search: "", amountMin: "", amountMax: "", direction: "all" });
const advancedApplied = ref(defaultBankAdvanced());
const advancedDraft = reactive(defaultBankAdvanced());
const appHeaderRef = ref<InstanceType<typeof InvoicingAppHeader> | null>(null);
const desktopFiltersRef = ref<InstanceType<typeof InvoicingRecordFilterBar> | null>(null);
const mobileFiltersRef = ref<InstanceType<typeof InvoicingRecordFilterBar> | null>(null);
const statusFilters = computed(() => [
  { id: "all", label: t("invoicing.bank_filter_all") },
  { id: "unmatched", label: t("invoicing.bank_filter_unmatched") },
  { id: "matched", label: t("invoicing.bank_filter_matched") },
  { id: "ignored", label: t("invoicing.bank_filter_ignored") },
]);
const hasActiveAdvanced = computed(() => advancedApplied.value.direction !== "all"
  || Boolean(advancedApplied.value.search.trim()) || advancedApplied.value.amountMin !== "" || advancedApplied.value.amountMax !== "");
const hasActiveFilters = computed(() => matchFilter.value !== "all" || issuePeriod.preset !== "all" || hasActiveAdvanced.value);
const mobileFilterActiveCount = computed(() => Number(matchFilter.value !== "all") + Number(issuePeriod.preset !== "all") + Number(hasActiveAdvanced.value));

function filterOptions(period = issuePeriod, advanced = advancedApplied.value): BankListFilterOptions {
  const range = resolveIssuePeriodRange(period);
  if (advanced.direction !== "all" && advanced.direction !== "credit" && advanced.direction !== "debit") throw new Error("bank_filters_invalid");
  return normalizeBankListFilters({
    ...(range.from ? { from: range.from } : {}), ...(range.to ? { to: range.to } : {}),
    ...(advanced.direction === "credit" || advanced.direction === "debit" ? { direction: advanced.direction } : {}),
    ...(advanced.amountMin !== "" ? { amount_min: advanced.amountMin } : {}),
    ...(advanced.amountMax !== "" ? { amount_max: advanced.amountMax } : {}),
    ...(advanced.search.trim() ? { search: advanced.search.trim() } : {}),
  });
}
function resetAdvancedDraft() { Object.assign(advancedDraft, advancedApplied.value); }
function onMobileFilterApply() {
  if (mobileFiltersRef.value?.applyAdvanced() === false) appHeaderRef.value?.openFilterDrawer();
}
function setMatchFilter(value: string) {
  if (!["all", "unmatched", "matched", "ignored"].includes(value)) return;
  matchFilter.value = value;
  void load();
}
function applyPeriod(next: IssuePeriodState) {
  try { filterOptions(next); } catch { flashStore.error(t("invoicing.filter_invalid_range")); return; }
  Object.assign(issuePeriod, next);
  void load();
}
function applyAdvanced(next: IssuePeriodState) {
  const candidate = { ...advancedDraft };
  try { filterOptions(next, candidate); } catch { flashStore.error(t("invoicing.filter_invalid_range")); return; }
  Object.assign(issuePeriod, next);
  advancedApplied.value = candidate;
  void load();
}
function resetFilters() {
  matchFilter.value = "all";
  Object.assign(issuePeriod, { preset: "all", customFrom: "", customTo: "" });
  advancedApplied.value = defaultBankAdvanced();
  Object.assign(advancedDraft, defaultBankAdvanced());
  desktopFiltersRef.value?.resetDraft();
  mobileFiltersRef.value?.resetDraft();
}
function clearFilters() { resetFilters(); void load(); }

const wiseStatus = computed(() => bank.wiseStatus.value);
const wiseBridgeMissing = computed(() => bank.wiseBridgeMissing.value);
const bridgeLookupFailed = computed(() => bank.bridgeLookupFailed.value);
const wiseStatusFailed = computed(() => bank.wiseStatusFailed.value);
const wiseConnectionCheckFailed = computed(() => bridgeLookupFailed.value || wiseStatusFailed.value);
const activeTab = ref<"transactions" | "import">(route.query?.tab === "import" ? "import" : "transactions");
const importFile = ref<File | null>(null);
const importFormat = ref("");
const importing = ref(false);
const importResult = ref<{ imported: number; auto_matched: number } | null>(
  null,
);
const wiseToken = ref("");
const wiseConnecting = ref(false);
const wiseSyncing = ref(false);
const wiseStatusRefreshing = ref(false);
const showWiseReconnect = ref(false);
const wiseSyncResult = ref<{ imported: number; auto_matched: number } | null>(
  null,
);
const inboundEmail = ref("");
const inboundEnabled = ref(false);
const inboundLength = ref(0);
const inboundMaxLength = ref(0);
const inboundCopied = ref(false);
const inboundBridgeChecked = ref(false);
const inboundBridgeCompanyId = ref<string | null>(null);
let inboundRequest = 0;
let inboundController: AbortController | null = null;
let bankLoadRequest = 0;
let bankBatchesRequest = 0;
let wiseStatusRequest = 0;
let bridgeContextGeneration = 0;
onBeforeUnmount(() => {
  inboundRequest += 1;
  bankLoadRequest += 1;
  bankBatchesRequest += 1;
  wiseStatusRequest += 1;
  bridgeContextGeneration += 1;
  inboundController?.abort();
});
const inboundBridgeMissing = computed(
  () =>
    bank.localFirst &&
    inboundBridgeChecked.value &&
    !inboundBridgeCompanyId.value,
);
const matchModal = ref<BankTx | null>(null);
const suggestions = ref<
  {
    document: { id: string; number?: string; total: string; currency: string };
    reason: string;
  }[]
>([]);
const suggestionsLoading = ref(false);
const expenseMatchTx = ref<BankTx | null>(null);
const expenseSuggestions = ref<BankExpenseMatchSuggestion[]>([]);
const expenseSuggestionsLoading = ref(false);
const matchingExpense = ref(false);
const expenseMatchError = ref('');
let expenseMatchRequest = 0;
const expenseModalTx = ref<BankTx | null>(null);
const creatingExpense = ref(false);
const expenseError = ref("");
watch([companyId, bank.bridgeRoutingKey], ([cid], [previousCid]) => {
  if (cid === previousCid && matchingExpense.value) return;
  expenseMatchRequest++;
  expenseMatchTx.value = null;
  expenseSuggestions.value = [];
  expenseSuggestionsLoading.value = false;
  matchingExpense.value = false;
  expenseMatchError.value = '';
}, { flush: 'sync' });
onBeforeUnmount(() => { expenseMatchRequest++; });

const expenseDraft = ref<BankExpenseDraft>({
  title: "",
  total: 0,
  variable_symbol: "",
  supplier: "",
  category: "",
  internal_note: "",
  issue_date: "",
});

type BankSummarySection = {
  currency: string;
  credit_count: number;
  credit_total: string;
  debit_count: number;
  debit_total: string;
  balance: string;
};

type AccountBalance = {
  amount: string;
  currency: string;
  as_of: string;
};

const summarySections = computed((): BankSummarySection[] => {
  if (summary.value.by_currency.length > 0) {
    return summary.value.by_currency;
  }

  return [
    {
      currency: summary.value.currency || defaultCurrency.value,
      credit_count: summary.value.credit_count,
      credit_total: summary.value.credit_total || "0.00",
      debit_count: summary.value.debit_count,
      debit_total: summary.value.debit_total || "0.00",
      balance: summary.value.balance || "0.00",
    },
  ];
});

function accountBalanceFor(currency: string): AccountBalance | null {
  const balance = summary.value.account_balance;
  if (!balance || balance.currency !== currency) {
    return null;
  }

  return balance;
}

const legendItems = computed(() => [
  { kind: "matched", label: t("invoicing.bank_legend_with_document") },
  { kind: "unmatched", label: t("invoicing.bank_legend_without_document") },
  { kind: "ignored", label: t("invoicing.bank_legend_do_not_pair") },
  { kind: "duplicate", label: t("invoicing.bank_legend_duplicate") },
]);

onMounted(async () => {
  rememberCompany(companyId.value);
  await Promise.all([load(), loadBatches(), loadInbound(), refreshWiseStatus()]);
});

let selectedCompany = companyId.value;
watch(bank.bridgeRoutingKey, () => {
  bridgeContextGeneration += 1;
  wiseConnecting.value = false;
  wiseSyncing.value = false;
  wiseSyncResult.value = null;
  if (companyId.value !== selectedCompany) {
    selectedCompany = companyId.value;
    resetFilters();
    void loadBatches();
  }
  void load();
  loadInbound();
  void refreshWiseStatus();
}, { flush: "sync" });

watch(activeTab, (tab) => {
  if (tab === "transactions") load();
});

watch(() => route.query?.match_status, (value) => {
  const next = value === "unmatched" ? "unmatched" : "all";
  if (next !== matchFilter.value) {
    matchFilter.value = next;
    void load();
  }
});

watch(() => route.query?.tab, (value) => {
  activeTab.value = value === "import" ? "import" : "transactions";
});

function linkedDocument(tx: BankTx): LinkedDocument | null {
  return tx.match?.document?.id ? tx.match.document : null;
}

function linkedExpense(tx: BankTx): LinkedExpense | null {
  return tx.expense?.id ? tx.expense : null;
}

function documentShowTo(doc: LinkedDocument) {
  const routes = invoicingDocumentRoutesForType(doc.type || "invoice");
  return {
    name: routes.show,
    params: { companyId: companyId.value, documentId: doc.id },
  };
}

function pairingCornerClass(tx: BankTx): string {
  if (tx.bank_match_conflict) return "status-corner--unmatched";
  if (tx.match_status === "ignored") {
    return "status-corner--ignored";
  }
  if (
    tx.match_status === "matched" ||
    linkedDocument(tx) ||
    linkedExpense(tx)
  ) {
    return "status-corner--matched";
  }

  return "status-corner--unmatched";
}

function counterpartyDisplay(tx: BankTx): string {
  const name = tx.counterparty_name?.trim();
  if (name) return name;

  const reference = tx.reference?.trim();
  if (reference)
    return reference.replace(/\s*\(ID=[^)]+\)\s*/gi, "").trim() || reference;

  return "-";
}

function counterpartySubtext(tx: BankTx): string {
  const name = tx.counterparty_name?.trim();
  const reference = tx.reference?.trim();
  if (!name || !reference || reference === name) return "";

  return reference;
}

/** Report refresh failures only in the company that initiated this page load. */
async function load() {
  const request = ++bankLoadRequest;
  if (!hasBankAccount.value) return;
  const requestedCompany = companyId.value;
  try {
    await bank.load(matchFilter.value, { skipErrorFlash: true, filters: filterOptions() });
  } catch (error: unknown) {
    if (companyId.value === requestedCompany && request === bankLoadRequest) {
      flashStore.error(t(reconciliationErrorKey(error) || expenseMutationErrorKey(error) || "common.error"));
    }
  }
}

async function loadAfterBankAction() {
  if (!hasBankAccount.value) return;
  await bank.load(matchFilter.value, { skipErrorFlash: true, filters: filterOptions() });
}

/** Keep batch refresh errors local to the current page instead of an unscoped API flash. */
async function loadBatches() {
  const request = ++bankBatchesRequest;
  if (!hasBankAccount.value) return;
  const requestedCompany = companyId.value;
  try {
    await bank.loadBatches({ skipErrorFlash: true });
  } catch (error: unknown) {
    if (companyId.value === requestedCompany && request === bankBatchesRequest) flashStore.error(t("common.error"));
  }
}

function isCurrentInboundRequest(request: number, localCompanyId: string, routingKey: string): boolean {
  return request === inboundRequest && companyId.value === localCompanyId
    && bank.bridgeRoutingKey.value === routingKey;
}

async function resolveInboundCompanyId(localCompanyId: string, request: number, routingKey: string, signal: AbortSignal): Promise<string | null> {
  if (!bank.localFirst) {
    return localCompanyId || null;
  }
  // Use the same trusted shared binding or private legal identity as bank sync.
  const requestOptions = () => {
    if (signal.aborted || !isCurrentInboundRequest(request, localCompanyId, routingKey)) {
      throw new Error("bank_inbound_address_stale");
    }
    return { signal, timeout: 10_000, skipErrorFlash: true };
  };
  const result = await ensureBridgeCompanyIdForLocalCompany(localCompanyId, requestOptions, { preferRecordedBridgeId: true });
  if (!isCurrentInboundRequest(request, localCompanyId, routingKey)) return null;
  if (!result.ok) {
    // Transient failure - do not claim the bridge is missing; leaving the
    // check unfinished lets the next loadInbound() run retry.
    inboundBridgeChecked.value = false;
    return null;
  }
  inboundBridgeCompanyId.value = result.bridgeCompanyId;
  inboundBridgeChecked.value = true;
  return result.bridgeCompanyId;
}

async function loadInbound() {
  const request = ++inboundRequest;
  inboundController?.abort();
  const controller = new AbortController();
  inboundController = controller;
  const localCompanyId = companyId.value;
  const routingKey = bank.bridgeRoutingKey.value;
  inboundEmail.value = "";
  inboundEnabled.value = false;
  inboundLength.value = 0;
  inboundMaxLength.value = 0;
  inboundCopied.value = false;
  inboundBridgeCompanyId.value = null;
  inboundBridgeChecked.value = false;
  if (!hasBankAccount.value) return;
  const cid = await resolveInboundCompanyId(localCompanyId, request, routingKey, controller.signal);
  if (!cid || !isCurrentInboundRequest(request, localCompanyId, routingKey)) return;
  try {
    const inbound = await invoicingApi.bankTransactions.inboundEmail<{
      address?: string;
      enabled?: boolean;
      length?: number;
      max_length?: number;
    }>(cid, { signal: controller.signal });
    if (!isCurrentInboundRequest(request, localCompanyId, routingKey)) return;
    inboundEmail.value = inbound?.address || "";
    inboundEnabled.value = !!inbound?.enabled;
    inboundLength.value = inbound?.length ?? inboundEmail.value.length;
    inboundMaxLength.value = inbound?.max_length ?? 50;
    inboundCopied.value = false;
  } catch {
    if (!isCurrentInboundRequest(request, localCompanyId, routingKey)) return;
    inboundEmail.value = "";
    inboundLength.value = 0;
    inboundMaxLength.value = 0;
  }
}

async function copyInboundEmail() {
  if (!inboundEmail.value) return;
  try {
    await navigator.clipboard.writeText(inboundEmail.value);
    inboundCopied.value = true;
    window.setTimeout(() => {
      inboundCopied.value = false;
    }, 2000);
  } catch (err) {
    console.error("Failed to copy b-mail address:", err);
    flashStore.error(t("invoicing.bank_inbound_copy_failed"));
  }
}

function formatWiseSyncAt(iso: string): string {
  try {
    return new Date(iso).toLocaleString(locale.value);
  } catch {
    return iso;
  }
}

/** Keep explicit status retries and their errors in the latest mounted company scope. */
async function refreshWiseStatus() {
  const request = ++wiseStatusRequest;
  const cid = companyId.value;
  wiseStatusRefreshing.value = true;
  try {
    await bank.fetchWiseStatus();
  } catch {
    if (request === wiseStatusRequest && companyId.value === cid) {
      flashStore.error(t("invoicing.bank_wise_connection_check_failed"));
    }
  } finally {
    if (request === wiseStatusRequest) wiseStatusRefreshing.value = false;
  }
}

/** Preserve the pasted token on failure and publish connection results only in their original context. */
async function connectWise() {
  if (wiseConnecting.value) return;
  const token = wiseToken.value.trim();
  if (!token) return;
  const context = bridgeContextGeneration;
  const cid = companyId.value;
  const isCurrent = () => context === bridgeContextGeneration && companyId.value === cid;
  wiseConnecting.value = true;
  try {
    await bank.connectWise(token);
    if (!isCurrent()) return;
    wiseToken.value = "";
    showWiseReconnect.value = false;
    flashStore.success(t("invoicing.bank_wise_connect_success"));
  } catch (err: unknown) {
    if (!isCurrent()) return;
    const message =
      (err as { response?: { data?: { message?: string } } })?.response?.data
        ?.message || t("invoicing.bank_wise_connect_failed");
    flashStore.error(message);
  } finally {
    if (isCurrent()) wiseConnecting.value = false;
  }
}

/** Await financial completion while keeping its UI result and refresh in the initiating context. */
async function syncWise() {
  if (wiseSyncing.value) return;
  const context = bridgeContextGeneration;
  const cid = companyId.value;
  const isCurrent = () => context === bridgeContextGeneration && companyId.value === cid;
  wiseSyncing.value = true;
  wiseSyncResult.value = null;
  try {
    const result = await bank.syncWise();
    if (!isCurrent()) return;
    wiseSyncResult.value = {
      imported: result.imported,
      auto_matched: result.auto_matched,
    };
    await load();
    if (!isCurrent()) return;
    await loadBatches();
  } catch (err: unknown) {
    if (!isCurrent()) return;
    const recoveryKey = reconciliationErrorKey(err) || expenseMutationErrorKey(err);
    const message =
      (recoveryKey ? t(recoveryKey) : undefined) ||
      (err as { response?: { data?: { message?: string } } })?.response?.data
        ?.message || t("invoicing.bank_wise_sync_failed");
    flashStore.error(message);
  } finally {
    if (isCurrent()) wiseSyncing.value = false;
  }
}

function onFile(e: Event) {
  const input = e.target as HTMLInputElement;
  importFile.value = input.files?.[0] ?? null;
}

watch(hasBankAccount, (value) => {
  if (value) {
    load();
    loadBatches();
    loadInbound();
    void refreshWiseStatus();
  }
});

async function upload() {
  if (!importFile.value) return;
  importing.value = true;
  importResult.value = null;
  try {
    const result = await bank.importFile(
      importFile.value,
      importFormat.value || undefined,
    );
    importResult.value = result;
    importFile.value = null;
    activeTab.value = "transactions";
    await load();
  } catch (e: unknown) {
    const err = e as {
      response?: { data?: { message?: string } };
      message?: string;
    };
    const importErrorKey = reconciliationErrorKey(e);
    alert(importErrorKey ? t(importErrorKey) : err?.response?.data?.message || err?.message || t("common.error"));
  } finally {
    importing.value = false;
  }
}

async function autoMatchBatch(batchId: string) {
  const requestedCompany = companyId.value;
  try {
    await bank.autoMatchBatch(batchId);
  } catch (err: unknown) {
    if (companyId.value === requestedCompany) {
      flashStore.error(t(reconciliationErrorKey(err) || expenseMutationErrorKey(err) || "invoicing.bank_auto_match_failed"));
    }
    return;
  }
  if (companyId.value !== requestedCompany) return;
  try {
    await loadAfterBankAction();
  } catch (error: unknown) {
    if (companyId.value === requestedCompany) {
      flashStore.error(t(reconciliationErrorKey(error) || expenseMutationErrorKey(error) || "invoicing.bank_matching_refresh_failed"));
    }
  }
}

function reconciliationErrorKey(error: unknown): string | null {
  if (!(error instanceof Error)) return null;
  switch (error.message) {
    case "bank_reconciliation_wait_timed_out": return "invoicing.bank_matching_busy";
    case "bank_reconciliation_outcome_unknown": return "invoicing.bank_matching_unknown";
    case "bank_import_row_batch_rejected": return "invoicing.bank_import_failed";
    case "bank_sync_page_incomplete": return "invoicing.bank_sync_incomplete";
    case "bank_sync_checkpoint_unavailable": return "invoicing.bank_sync_checkpoint_unavailable";
    case "bank_sync_protocol_unavailable": return "invoicing.bank_sync_protocol_unavailable";
    default: return null;
  }
}

/** The new financial action uses recorded evidence; only older payloads may fall back to display direction. */
function canMatchExistingExpense(tx: BankTx): boolean {
  const direction = tx.recorded_direction === undefined ? tx.direction : tx.recorded_direction;
  return !tx.bank_match_conflict && tx.match_status === 'unmatched' && direction === 'debit';
}

/** Resolve suggestions only into the current company, modal and request generation. */
async function openExpenseMatch(tx: BankTx) {
  if (matchingExpense.value || !canMatchExistingExpense(tx)) return;
  const request = ++expenseMatchRequest;
  const cid = companyId.value;
  expenseMatchTx.value = tx;
  expenseSuggestions.value = [];
  expenseMatchError.value = '';
  expenseSuggestionsLoading.value = true;
  try {
    const rows = await bank.fetchExpenseSuggestions(tx.id);
    if (request === expenseMatchRequest && companyId.value === cid) expenseSuggestions.value = rows;
  } catch {
    if (request === expenseMatchRequest && companyId.value === cid) expenseMatchError.value = t('invoicing.bank_expense_suggestions_failed');
  } finally {
    if (request === expenseMatchRequest) expenseSuggestionsLoading.value = false;
  }
}

function closeExpenseMatch() {
  if (matchingExpense.value) return;
  expenseMatchRequest++;
  expenseMatchTx.value = null;
}

/** Confirmation is explicit; errors retain the dialog and never retry a financial write. */
async function confirmExpenseMatch(expenseId: string) {
  if (!expenseMatchTx.value || matchingExpense.value) return;
  const tx = expenseMatchTx.value;
  const cid = companyId.value;
  const request = expenseMatchRequest;
  matchingExpense.value = true;
  expenseMatchError.value = '';
  try {
    await bank.matchExpense(tx.id, expenseId);
    if (request !== expenseMatchRequest || companyId.value !== cid) return;
    expenseMatchTx.value = null;
    await refreshBankAction();
  } catch (error: unknown) {
    if (request === expenseMatchRequest && companyId.value === cid) {
      expenseMatchError.value = t(reconciliationErrorKey(error) || expenseMutationErrorKey(error) || 'invoicing.bank_expense_match_failed');
    }
  } finally {
    if (request === expenseMatchRequest) matchingExpense.value = false;
  }
}

async function openMatch(tx: BankTx) {
  matchModal.value = tx;
  suggestionsLoading.value = true;
  suggestions.value = [];
  try {
    suggestions.value = await bank.fetchSuggestions(tx.id);
  } finally {
    suggestionsLoading.value = false;
  }
}

async function confirmMatch(documentId: string) {
  if (!matchModal.value) return;
  const transactionId = matchModal.value.id;
  if (!await runBankAction(() => bank.matchTransaction(transactionId, documentId))) return;
  if (matchModal.value?.id !== transactionId) return;
  matchModal.value = null;
  await refreshBankAction();
}

async function ignoreTx(tx: BankTx) {
  if (await runBankAction(() => bank.ignoreTransaction(tx.id))) await refreshBankAction();
}

async function unmatchTx(tx: BankTx) {
  if ((tx.bank_match_conflict || linkedExpense(tx)) && !window.confirm(t(
    tx.bank_match_conflict ? 'invoicing.bank_unlink_expense_conflict_confirm' : 'invoicing.bank_unlink_expense_confirm',
  ))) return;
  const unlink = () => tx.bank_match_claim === undefined
    ? bank.unmatchTransaction(tx.id)
    : bank.unmatchTransaction(tx.id, tx.bank_match_claim);
  if (await runBankAction(unlink)) await refreshBankAction();
}

async function runBankAction(action: () => Promise<void>): Promise<boolean> {
  const requestedCompany = companyId.value;
  try {
    await action();
    return companyId.value === requestedCompany;
  } catch (error: unknown) {
    if (companyId.value === requestedCompany) flashStore.error(t(expenseMutationErrorKey(error) || "common.error"));
    return false;
  }
}

async function refreshBankAction() {
  const requestedCompany = companyId.value;
  try {
    await loadAfterBankAction();
  } catch (error: unknown) {
    if (companyId.value === requestedCompany) {
      flashStore.error(t(reconciliationErrorKey(error) || expenseMutationErrorKey(error) || "invoicing.bank_action_refresh_failed"));
    }
  }
}

function openCreateExpense(tx: BankTx) {
  const amount = Math.abs(parseFloat(tx.amount));
  const booked =
    tx.booked_at?.slice(0, 10) || new Date().toISOString().slice(0, 10);
  const supplier = tx.counterparty_name?.trim() || "";
  expenseDraft.value = {
    title: supplier || tx.reference?.trim() || "",
    total: Number.isFinite(amount) ? amount : 0,
    variable_symbol: tx.variable_symbol || "",
    supplier,
    category: "",
    internal_note: tx.reference?.trim() || "",
    issue_date: booked,
  };
  expenseError.value = "";
  expenseModalTx.value = tx;
}

function closeCreateExpense() {
  expenseModalTx.value = null;
  expenseError.value = "";
}

async function submitCreateExpense(draft: BankExpenseDraft) {
  if (!expenseModalTx.value) return;
  creatingExpense.value = true;
  expenseError.value = "";
  try {
    await bank.createExpenseFromTransaction(expenseModalTx.value.id, draft);
    closeCreateExpense();
    await load();
  } catch (e: unknown) {
    const err = e as {
      response?: { data?: { message?: string } };
      message?: string;
    };
    const mutationErrorKey = expenseMutationErrorKey(e);
    expenseError.value = mutationErrorKey ? t(mutationErrorKey) :
      err?.response?.data?.message || err?.message || t("common.error");
  } finally {
    creatingExpense.value = false;
  }
}

function formatDate(iso: string) {
  try {
    return new Date(iso).toLocaleDateString(locale.value, {
      day: "2-digit",
      month: "2-digit",
      year: "numeric",
    });
  } catch {
    return iso;
  }
}

function formatMoney(amount: string | number, currency: string) {
  const n = typeof amount === "string" ? parseFloat(amount) : amount;
  return `${n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
}

function formatSignedAmount(tx: BankTx) {
  const n = Math.abs(parseFloat(tx.amount));
  const formatted = n.toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  const sign = tx.direction === "credit" ? "+" : "-";
  return `${sign}${formatted} ${tx.currency}`;
}

function formatSummaryAmount(
  amount: string,
  currency: string,
  forceNegative = false,
) {
  const n = Math.abs(parseFloat(amount));
  const formatted = n.toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  const prefix = forceNegative ? "-" : "";

  return `${prefix}${formatted} ${currency}`;
}
</script>

<style scoped>
.status-corner {
  position: absolute;
  top: 0;
  left: 0;
  width: 14px;
  height: 14px;
  clip-path: polygon(0 0, 100% 0, 0 100%);
}

.status-corner.static {
  position: static;
  display: inline-block;
  vertical-align: middle;
}

.status-corner--matched {
  background-color: #22c55e;
}

.status-corner--unmatched {
  background-color: #ef4444;
}

.status-corner--ignored {
  background-color: #6b7280;
}

.status-corner--duplicate {
  background-color: #eab308;
}

.bank-action-link {
  @apply text-sm text-gray-600 hover:text-indigo-700 hover:underline;
}

.bank-action-link--primary {
  @apply text-indigo-600 font-medium;
}
</style>
