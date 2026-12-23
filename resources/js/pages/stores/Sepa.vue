<template>
  <RafflesPageLayout
    :store="store"
    :apps="apps"
    :error="error"
    @retry="loadStore"
    @show-settings="goSettings"
    @show-section="goSection"
  >
    <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
      <div class="sticky top-0 z-20 bg-gray-900/80 backdrop-blur-md border-b border-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 lg:py-6">
          <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h1 class="text-2xl font-bold text-white mb-1">{{ t("sepa.title") }}</h1>
              <p class="text-sm text-gray-400">
                {{ t("sepa.settings_for") }}
                <span class="text-indigo-400">{{ store?.name || "" }}</span>
              </p>
            </div>
            <span
              v-if="!pageLoading && !pluginUnavailable"
              class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium"
              :class="savedBackend === 'manual'
                ? 'bg-gray-700 text-gray-300'
                : 'bg-green-500/15 text-green-300 border border-green-500/30'"
            >
              {{ t("sepa.active_backend_label") }}: {{ backendLabel(savedBackend) }}
            </span>
          </div>
        </div>
      </div>

      <AppScrollPane show-footer>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <p class="text-sm text-gray-400 max-w-3xl">{{ t("sepa.subtitle") }}</p>

        <div v-if="pageLoading" class="text-center py-12">
          <p class="text-gray-400">{{ t("common.loading") }}</p>
        </div>

        <div
          v-else-if="pluginUnavailable"
          class="bg-amber-500/10 border border-amber-500/30 rounded-xl p-4 text-sm text-amber-300"
        >
          <p>{{ t("sepa.plugin_unavailable") }}</p>
          <button
            type="button"
            class="mt-2 text-indigo-400 hover:text-indigo-300"
            @click="reload(true)"
          >
            {{ t("common.retry") }}
          </button>
        </div>

        <template v-else>
          <!-- Settings -->
          <form
            class="bg-gray-800/50 border border-gray-700 rounded-xl p-6 space-y-5"
            @submit.prevent="saveSettings"
          >
            <h2 class="text-lg font-semibold text-white">
              {{ t("sepa.settings_title") }}
            </h2>

            <label class="flex items-center gap-3 text-sm text-gray-300">
              <input
                v-model="form.enabled"
                type="checkbox"
                class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-indigo-500 focus:ring-indigo-500"
              />
              {{ t("sepa.enabled_label") }}
            </label>

            <div>
              <label for="sepa-profile" class="block text-sm font-medium text-gray-300 mb-1">
                {{ t("sepa.country_profile") }}
              </label>
              <select
                id="sepa-profile"
                v-model="form.country_profile"
                class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
              >
                <option value="SK">{{ t("sepa.profile_sk") }}</option>
                <option value="CZ">{{ t("sepa.profile_cz") }}</option>
                <option value="EU">{{ t("sepa.profile_eu") }}</option>
              </select>
              <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.country_profile_help") }}</p>
            </div>

            <div v-if="form.country_profile === 'SK'">
              <label for="sepa-variant" class="block text-sm font-medium text-gray-300 mb-1">
                {{ t("sepa.sk_qr_variant") }}
              </label>
              <select
                id="sepa-variant"
                v-model="form.sk_qr_variant"
                class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
              >
                <option value="payme">{{ t("sepa.variant_payme") }}</option>
                <option value="bysquare">{{ t("sepa.variant_bysquare") }}</option>
              </select>
              <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.sk_qr_variant_help") }}</p>
            </div>

            <div>
              <label for="sepa-iban" class="block text-sm font-medium text-gray-300 mb-1">
                {{ t("sepa.iban") }} <span class="text-red-400">*</span>
              </label>
              <input
                id="sepa-iban"
                v-model="form.iban"
                type="text"
                required
                placeholder="SK68 0720 0002 8919 8742 6353"
                class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"
              />
              <p v-if="fieldErrors.iban" class="mt-1 text-sm text-red-400">{{ fieldErrors.iban }}</p>
            </div>

            <div>
              <label for="sepa-beneficiary" class="block text-sm font-medium text-gray-300 mb-1">
                {{ t("sepa.beneficiary") }} <span class="text-red-400">*</span>
              </label>
              <input
                id="sepa-beneficiary"
                v-model="form.beneficiary"
                type="text"
                required
                maxlength="70"
                class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
              />
              <p v-if="fieldErrors.beneficiary" class="mt-1 text-sm text-red-400">{{ fieldErrors.beneficiary }}</p>
            </div>

            <div class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-4">
              <label class="flex items-start gap-3 text-sm text-gray-300">
                <input
                  id="sepa-checkout-confirm"
                  v-model="form.checkout_confirm_enabled"
                  type="checkbox"
                  class="mt-0.5 h-4 w-4 rounded border-gray-600 bg-gray-700 text-indigo-500 focus:ring-indigo-500"
                />
                <span>
                  {{ t("sepa.checkout_confirm_label") }}
                  <span class="block mt-1 text-xs text-amber-400">{{ t("sepa.checkout_confirm_warning") }}</span>
                </span>
              </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label for="sepa-bic" class="block text-sm font-medium text-gray-300 mb-1">
                  {{ t("sepa.bic") }}
                </label>
                <input
                  id="sepa-bic"
                  v-model="form.bic"
                  type="text"
                  maxlength="11"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"
                />
              </div>
              <div>
                <label for="sepa-tolerance" class="block text-sm font-medium text-gray-300 mb-1">
                  {{ t("sepa.amount_tolerance") }}
                </label>
                <input
                  id="sepa-tolerance"
                  v-model.number="form.amount_tolerance"
                  type="number"
                  step="0.01"
                  min="0"
                  max="10"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                />
                <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.amount_tolerance_help") }}</p>
              </div>
            </div>

            <div>
              <label for="sepa-message" class="block text-sm font-medium text-gray-300 mb-1">
                {{ t("sepa.message") }}
              </label>
              <input
                id="sepa-message"
                v-model="form.message"
                type="text"
                maxlength="60"
                :placeholder="t('sepa.message_placeholder')"
                class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
              />
            </div>

            <div>
              <label for="sepa-backend" class="block text-sm font-medium text-gray-300 mb-1">
                {{ t("sepa.confirmation_backend") }}
              </label>
              <select
                id="sepa-backend"
                v-model="form.confirmation_backend"
                class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
              >
                <option value="manual">{{ t("sepa.backend_manual") }}</option>
                <option value="fio">{{ t("sepa.backend_fio") }}</option>
                <option v-if="revolutSupported" value="revolut">{{ t("sepa.backend_revolut") }}</option>
                <option v-if="wiseSupported" value="wise">{{ t("sepa.backend_wise") }}</option>
                <option value="nop-mqtt">{{ t("sepa.backend_nop_mqtt") }}</option>
                <option value="nop-rest">{{ t("sepa.backend_nop_rest") }}</option>
              </select>
              <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.confirmation_backend_help") }}</p>
              <p v-if="fieldErrors.confirmation_backend" class="mt-1 text-sm text-red-400">
                {{ fieldErrors.confirmation_backend }}
              </p>
              <p v-if="backendDirty" class="mt-1.5 text-xs text-amber-400">
                {{ t("sepa.unsaved_backend_hint") }}
              </p>
            </div>

            <!-- Fio section - only when the Fio backend is selected -->
            <div
              v-if="form.confirmation_backend === 'fio'"
              class="rounded-xl border border-indigo-500/30 bg-indigo-500/5 p-4 space-y-3"
            >
              <h3 class="text-sm font-semibold text-white">{{ t("sepa.fio_title") }}</h3>
              <div
                v-if="settings?.fioTokenSet"
                class="bg-green-500/10 border border-green-500/30 rounded-xl p-3 text-sm text-green-300"
              >
                <p>{{ t("sepa.fio_token_stored") }}</p>
                <button
                  type="button"
                  :disabled="fioWorking"
                  class="mt-1 text-red-400 hover:text-red-300 disabled:opacity-60"
                  @click="clearFioToken"
                >
                  {{ t("sepa.fio_token_clear") }}
                </button>
              </div>
              <p v-else class="text-xs text-gray-400">{{ t("sepa.fio_hint") }}</p>
              <div>
                <label for="sepa-fio-token" class="sr-only">{{ t("sepa.fio_title") }}</label>
                <input
                  id="sepa-fio-token"
                  v-model="fioToken"
                  type="password"
                  autocomplete="new-password"
                  :placeholder="settings?.fioTokenSet ? t('sepa.fio_token_replace_placeholder') : t('sepa.fio_token_placeholder')"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"
                />
                <p v-if="fieldErrors.fio_token" class="mt-1 text-sm text-red-400">{{ fieldErrors.fio_token }}</p>
                <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.fio_token_saved_with_settings") }}</p>
              </div>
            </div>

            <!-- Revolut Business section - only when Revolut backend is selected -->
            <div
              v-if="form.confirmation_backend === 'revolut'"
              class="rounded-xl border border-indigo-500/30 bg-indigo-500/5 p-4 space-y-4"
            >
              <h3 class="text-sm font-semibold text-white">{{ t("sepa.revolut_title") }}</h3>
              <p class="text-xs text-gray-400">{{ t("sepa.revolut_hint") }}</p>

              <div
                v-if="settings?.revolutApiKeySet"
                class="bg-green-500/10 border border-green-500/30 rounded-xl p-3 text-sm text-green-300"
              >
                <p>{{ t("sepa.revolut_api_key_stored") }}</p>
                <button
                  type="button"
                  :disabled="revolutWorking"
                  class="mt-1 text-red-400 hover:text-red-300 disabled:opacity-60"
                  @click="clearRevolutCredentials"
                >
                  {{ t("sepa.revolut_credentials_clear") }}
                </button>
              </div>

              <div>
                <label for="sepa-revolut-env" class="block text-sm font-medium text-gray-300 mb-1">
                  {{ t("sepa.revolut_environment") }}
                </label>
                <select
                  id="sepa-revolut-env"
                  v-model="revolutForm.environment"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                >
                  <option value="PROD">{{ t("sepa.revolut_env_prod") }}</option>
                  <option value="SANDBOX">{{ t("sepa.revolut_env_sandbox") }}</option>
                </select>
              </div>

              <div>
                <label for="sepa-revolut-api-key" class="block text-sm font-medium text-gray-300 mb-1">
                  {{ t("sepa.revolut_api_key") }}
                </label>
                <input
                  id="sepa-revolut-api-key"
                  v-model="revolutForm.api_key"
                  type="password"
                  autocomplete="new-password"
                  :placeholder="settings?.revolutApiKeySet ? t('sepa.revolut_api_key_replace_placeholder') : t('sepa.revolut_api_key_placeholder')"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"
                />
                <p v-if="fieldErrors.revolut_api_key" class="mt-1 text-sm text-red-400">
                  {{ fieldErrors.revolut_api_key }}
                </p>
                <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.revolut_api_key_saved_with_settings") }}</p>
              </div>

              <!-- Optional Ed25519 request signing key -->
              <div class="border-t border-gray-700/70 pt-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-300">
                    {{ t("sepa.revolut_signing_title") }}
                  </h4>
                  <button
                    type="button"
                    :disabled="revolutWorking || !settings?.configured"
                    class="px-3 py-1.5 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium disabled:opacity-60"
                    @click="generateRevolutSigningKey"
                  >
                    {{ settings?.revolutSigningKeySet ? t("sepa.revolut_signing_regenerate") : t("sepa.revolut_signing_generate") }}
                  </button>
                </div>
                <p class="text-xs text-gray-400">{{ t("sepa.revolut_signing_hint") }}</p>
                <div v-if="settings?.revolutPublicKeyPem" class="space-y-2">
                  <textarea
                    id="sepa-revolut-public-key"
                    :value="settings.revolutPublicKeyPem"
                    readonly
                    rows="3"
                    class="block w-full rounded-lg bg-gray-900 border border-gray-700 px-3 py-2 font-mono text-xs text-sky-300"
                  />
                  <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium"
                    @click="copyRevolutPublicKey"
                  >
                    {{ revolutPublicKeyCopied ? t("sepa.bmail_copied") : t("sepa.revolut_signing_copy_public") }}
                  </button>
                </div>
              </div>

              <!-- Real-time webhook setup (with 60 s polling fallback) -->
              <div class="border-t border-gray-700/70 pt-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-300">
                    {{ t("sepa.revolut_webhook_title") }}
                  </h4>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      :disabled="revolutWorking || !settings?.revolutApiKeySet"
                      class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium disabled:opacity-60"
                      @click="registerRevolutWebhook"
                    >
                      {{ t("sepa.revolut_webhook_register") }}
                    </button>
                    <button
                      v-if="settings?.revolutWebhookRegistered"
                      type="button"
                      :disabled="revolutWorking"
                      class="px-3 py-1.5 rounded-lg border border-red-500/40 text-red-400 hover:bg-red-500/10 text-xs font-medium disabled:opacity-60"
                      @click="deleteRevolutWebhook"
                    >
                      {{ t("sepa.revolut_webhook_delete") }}
                    </button>
                  </div>
                </div>
                <p class="text-xs text-gray-400">{{ t("sepa.revolut_webhook_hint") }}</p>
                <p v-if="settings?.revolutWebhookRegistered" class="text-xs text-green-300">
                  {{ t("sepa.revolut_webhook_active") }}
                </p>
                <div v-if="settings?.revolutWebhookUrl" class="flex flex-wrap items-center gap-2">
                  <code class="rounded-lg bg-gray-900 border border-gray-700 px-3 py-2 font-mono text-xs text-sky-300 break-all">{{ settings.revolutWebhookUrl }}</code>
                  <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium"
                    @click="copyRevolutWebhookUrl"
                  >
                    {{ revolutWebhookCopied ? t("sepa.bmail_copied") : t("sepa.revolut_webhook_copy_url") }}
                  </button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                  <input
                    id="sepa-revolut-webhook-secret"
                    v-model="revolutForm.webhook_secret"
                    type="password"
                    autocomplete="new-password"
                    :placeholder="t('sepa.revolut_webhook_secret_placeholder')"
                    class="flex-1 min-w-[200px] px-3 py-2 rounded-lg border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 font-mono text-xs"
                  />
                  <button
                    type="button"
                    :disabled="revolutWorking || !settings?.configured || !revolutForm.webhook_secret.trim()"
                    class="px-3 py-2 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium disabled:opacity-60"
                    @click="saveRevolutWebhookSecret"
                  >
                    {{ t("sepa.revolut_webhook_secret_save") }}
                  </button>
                </div>
              </div>
            </div>

            <!-- Wise section - only when Wise backend is selected -->
            <div
              v-if="form.confirmation_backend === 'wise'"
              class="rounded-xl border border-indigo-500/30 bg-indigo-500/5 p-4 space-y-4"
            >
              <h3 class="text-sm font-semibold text-white">{{ t("sepa.wise_title") }}</h3>
              <p class="text-xs text-gray-400">{{ t("sepa.wise_hint") }}</p>

              <!-- Which token does what, and what the stronger one risks -->
              <div
                class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 space-y-2 text-sm text-amber-200"
                role="note"
                data-testid="sepa-wise-token-notice"
              >
                <p class="font-semibold text-amber-300">{{ t("sepa.wise_token_notice_title") }}</p>
                <p>{{ t("sepa.wise_token_notice_readonly") }}</p>
                <p>{{ t("sepa.wise_token_notice_full") }}</p>
                <p class="font-semibold text-amber-300">{{ t("sepa.wise_token_notice_warning") }}</p>
              </div>

              <div
                v-if="settings?.wiseApiTokenSet"
                class="bg-green-500/10 border border-green-500/30 rounded-xl p-3 text-sm text-green-300"
              >
                <p>
                  {{ t("sepa.wise_api_token_stored") }}
                  <span v-if="settings?.wiseProfileId" class="ml-1 text-xs text-green-200">
                    ({{ t("sepa.wise_profile_id_short", { id: settings.wiseProfileId }) }})
                  </span>
                </p>
                <button
                  type="button"
                  :disabled="wiseWorking"
                  class="mt-1 text-red-400 hover:text-red-300 disabled:opacity-60"
                  @click="clearWiseCredentials"
                >
                  {{ t("sepa.wise_credentials_clear") }}
                </button>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label for="sepa-wise-env" class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("sepa.wise_environment") }}
                  </label>
                  <select
                    id="sepa-wise-env"
                    v-model="wiseForm.environment"
                    class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                  >
                    <option value="PROD">{{ t("sepa.wise_env_prod") }}</option>
                    <option value="SANDBOX">{{ t("sepa.wise_env_sandbox") }}</option>
                  </select>
                </div>
                <div>
                  <label for="sepa-wise-profile-id" class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("sepa.wise_profile_id") }}
                  </label>
                  <input
                    id="sepa-wise-profile-id"
                    v-model="wiseForm.profile_id"
                    type="number"
                    min="1"
                    :placeholder="t('sepa.wise_profile_id_placeholder')"
                    class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"
                  />
                  <p v-if="fieldErrors.profile_id" class="mt-1 text-sm text-red-400">
                    {{ fieldErrors.profile_id }}
                  </p>
                </div>
              </div>

              <div>
                <label for="sepa-wise-api-token" class="block text-sm font-medium text-gray-300 mb-1">
                  {{ t("sepa.wise_api_token") }}
                </label>
                <input
                  id="sepa-wise-api-token"
                  v-model="wiseForm.api_token"
                  type="password"
                  autocomplete="new-password"
                  :placeholder="settings?.wiseApiTokenSet ? t('sepa.wise_api_token_replace_placeholder') : t('sepa.wise_api_token_placeholder')"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white placeholder-gray-500 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"
                />
                <p v-if="fieldErrors.wise_api_token" class="mt-1 text-sm text-red-400">
                  {{ fieldErrors.wise_api_token }}
                </p>
                <p class="mt-1.5 text-xs text-gray-500">{{ t("sepa.wise_api_token_saved_with_settings") }}</p>
              </div>

              <!-- EEA/UK PSD2 SCA RSA-2048 signing key -->
              <div class="border-t border-gray-700/70 pt-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-300">
                    {{ t("sepa.wise_sca_title") }}
                  </h4>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      :disabled="wiseWorking || !settings?.configured"
                      class="px-3 py-1.5 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium disabled:opacity-60"
                      @click="generateWiseScaKey"
                    >
                      {{ settings?.wiseScaKeySet ? t("sepa.wise_sca_regenerate") : t("sepa.wise_sca_generate") }}
                    </button>
                    <button
                      v-if="settings?.wiseScaKeySet"
                      type="button"
                      :disabled="wiseWorking"
                      class="px-3 py-1.5 rounded-lg border border-red-500/40 text-red-400 hover:bg-red-500/10 text-xs font-medium disabled:opacity-60"
                      @click="clearWiseScaKey"
                    >
                      {{ t("sepa.wise_sca_clear") }}
                    </button>
                  </div>
                </div>
                <p class="text-xs text-gray-400">{{ t("sepa.wise_sca_hint") }}</p>
                <div v-if="settings?.wiseScaPublicKeyPem" class="space-y-2">
                  <textarea
                    id="sepa-wise-sca-public-key"
                    :value="settings.wiseScaPublicKeyPem"
                    readonly
                    rows="4"
                    class="block w-full rounded-lg bg-gray-900 border border-gray-700 px-3 py-2 font-mono text-xs text-sky-300"
                  />
                  <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium"
                    @click="copyWiseScaPublicKey"
                  >
                    {{ wisePublicKeyCopied ? t("sepa.bmail_copied") : t("sepa.wise_sca_copy_public") }}
                  </button>
                </div>
              </div>

              <!-- Real-time balances#credit webhook (with 60 s polling fallback) -->
              <div class="border-t border-gray-700/70 pt-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-300">
                    {{ t("sepa.wise_webhook_title") }}
                  </h4>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      :disabled="wiseWorking || !settings?.wiseApiTokenSet"
                      class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium disabled:opacity-60"
                      @click="registerWiseWebhook"
                    >
                      {{ t("sepa.wise_webhook_register") }}
                    </button>
                    <button
                      v-if="settings?.wiseWebhookRegistered"
                      type="button"
                      :disabled="wiseWorking"
                      class="px-3 py-1.5 rounded-lg border border-red-500/40 text-red-400 hover:bg-red-500/10 text-xs font-medium disabled:opacity-60"
                      @click="deleteWiseWebhook"
                    >
                      {{ t("sepa.wise_webhook_delete") }}
                    </button>
                  </div>
                </div>
                <p class="text-xs text-gray-400">{{ t("sepa.wise_webhook_hint") }}</p>
                <p v-if="settings?.wiseWebhookRegistered" class="text-xs text-green-300">
                  {{ t("sepa.wise_webhook_active") }}
                </p>
                <div v-if="settings?.wiseWebhookUrl" class="flex flex-wrap items-center gap-2">
                  <code class="rounded-lg bg-gray-900 border border-gray-700 px-3 py-2 font-mono text-xs text-sky-300 break-all">{{ settings.wiseWebhookUrl }}</code>
                  <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium"
                    @click="copyWiseWebhookUrl"
                  >
                    {{ wiseWebhookCopied ? t("sepa.bmail_copied") : t("sepa.wise_webhook_copy_url") }}
                  </button>
                </div>
              </div>
            </div>

            <!-- NOP section - only when a NOP backend is selected -->
            <div
              v-if="isNopBackend"
              class="rounded-xl border border-indigo-500/30 bg-indigo-500/5 p-4 space-y-4"
            >
              <h3 class="text-sm font-semibold text-white">{{ t("sepa.certificate_title") }}</h3>

              <div
                v-if="settings?.nopCertSet"
                class="bg-green-500/10 border border-green-500/30 rounded-xl p-3 text-sm text-green-300"
              >
                <p>
                  {{ t("sepa.certificate_uploaded") }}
                  <span class="font-mono">{{ settings?.nopVatsk }}</span>
                  /
                  <span class="font-mono">POKLADNICA-{{ settings?.nopPokladnica }}</span>
                </p>
                <button
                  type="button"
                  :disabled="certWorking"
                  class="mt-1 text-red-400 hover:text-red-300 disabled:opacity-60"
                  @click="clearCertificate"
                >
                  {{ t("sepa.certificate_clear") }}
                </button>
              </div>
              <div v-else class="space-y-1">
                <p class="text-xs text-amber-400">{{ t("sepa.nop_cert_required_hint") }}</p>
                <p class="text-xs text-gray-400">{{ t("sepa.certificate_hint") }}</p>
              </div>

              <div>
                <label for="sepa-env" class="block text-sm font-medium text-gray-300 mb-1">
                  {{ t("sepa.nop_environment") }}
                </label>
                <select
                  id="sepa-env"
                  v-model="certForm.nop_environment"
                  class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                >
                  <option value="INT">{{ t("sepa.env_int") }}</option>
                  <option value="PROD">{{ t("sepa.env_prod") }}</option>
                </select>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label for="sepa-pfx" class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("sepa.certificate_pfx") }}
                  </label>
                  <input
                    id="sepa-pfx"
                    ref="pfxInput"
                    type="file"
                    accept=".p12,.pfx"
                    class="block w-full text-sm text-gray-300 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-700 file:px-3 file:py-2 file:text-sm file:text-gray-200"
                    @change="onFileChange('pfx', $event)"
                  />
                </div>
                <div>
                  <label for="sepa-pfx-password" class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("sepa.certificate_pfx_password") }}
                  </label>
                  <input
                    id="sepa-pfx-password"
                    v-model="certForm.pfx_password"
                    type="password"
                    autocomplete="new-password"
                    class="block w-full px-4 py-3 rounded-xl border border-gray-600 bg-gray-700/50 text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                  />
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label for="sepa-cert-pem" class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("sepa.certificate_pem") }}
                  </label>
                  <input
                    id="sepa-cert-pem"
                    ref="certPemInput"
                    type="file"
                    accept=".pem,.crt"
                    class="block w-full text-sm text-gray-300 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-700 file:px-3 file:py-2 file:text-sm file:text-gray-200"
                    @change="onFileChange('cert', $event)"
                  />
                </div>
                <div>
                  <label for="sepa-key-pem" class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("sepa.certificate_pem_key") }}
                  </label>
                  <input
                    id="sepa-key-pem"
                    ref="keyPemInput"
                    type="file"
                    accept=".pem,.key"
                    class="block w-full text-sm text-gray-300 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-700 file:px-3 file:py-2 file:text-sm file:text-gray-200"
                    @change="onFileChange('key', $event)"
                  />
                </div>
              </div>

              <div class="flex justify-end">
                <button
                  type="button"
                  :disabled="certWorking || !settings?.configured || (!certFiles.pfx && !(certFiles.cert && certFiles.key))"
                  class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium disabled:opacity-60 disabled:cursor-not-allowed"
                  @click="uploadCertificate"
                >
                  {{ certWorking ? t("common.saving") : t("sepa.certificate_upload") }}
                </button>
              </div>
              <p v-if="!settings?.configured" class="text-xs text-gray-500 text-right">
                {{ t("sepa.certificate_needs_saved_settings") }}
              </p>
            </div>

            <div class="flex justify-end">
              <button
                type="submit"
                :disabled="saving"
                class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium disabled:opacity-60 disabled:cursor-not-allowed"
              >
                {{ saving ? t("common.saving") : t("common.save") }}
              </button>
            </div>
          </form>

          <!-- Backend test - only meaningful for a saved automated backend -->
          <div
            v-if="savedBackend !== 'manual'"
            class="bg-gray-800/50 border border-gray-700 rounded-xl p-6 space-y-4"
          >
            <h2 class="text-lg font-semibold text-white">
              {{ t("sepa.test_title") }} - {{ backendLabel(savedBackend) }}
            </h2>
            <p class="text-sm text-gray-400">{{ t("sepa.test_help") }}</p>
            <p v-if="backendDirty" class="text-xs text-amber-400">{{ t("sepa.test_saved_state_hint") }}</p>
            <div class="flex items-center gap-4">
              <button
                type="button"
                :disabled="testing"
                class="px-5 py-2.5 rounded-xl border border-gray-600 text-gray-200 hover:bg-gray-700 text-sm font-medium disabled:opacity-60"
                @click="runTest"
              >
                {{ testing ? t("sepa.testing") : t("sepa.test_button") }}
              </button>
              <p
                v-if="testResult"
                class="text-sm"
                :class="testResult.ok ? 'text-green-400' : 'text-red-400'"
              >
                {{ testResult.message || (testResult.ok ? t("sepa.test_passed") : t("sepa.test_failed")) }}
              </p>
            </div>
          </div>

          <!-- Bank e-mail (b-mail) confirmations - complementary channel, always available -->
          <div class="bg-gray-800/50 border border-gray-700 rounded-xl p-6 space-y-4">
            <h2 class="text-lg font-semibold text-white">{{ t("sepa.bmail_title") }}</h2>
            <p class="text-sm text-gray-400">{{ t("sepa.bmail_help") }}</p>
            <div v-if="!bmail.enabled" class="text-sm text-amber-400">
              {{ t("sepa.bmail_disabled") }}
            </div>
            <div v-else-if="bmail.address" class="flex flex-wrap items-center gap-3">
              <code class="rounded-lg bg-gray-900 border border-gray-700 px-3 py-2 font-mono text-sm text-sky-300">{{ bmail.address }}</code>
              <button
                type="button"
                class="px-3 py-2 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 text-xs font-medium"
                @click="copyBmailAddress"
              >
                {{ bmailCopied ? t("sepa.bmail_copied") : t("sepa.bmail_copy") }}
              </button>
            </div>
            <p class="text-xs text-gray-500">{{ t("sepa.bmail_setup_hint") }}</p>
            <p class="text-xs text-gray-500">{{ t("sepa.bmail_latency_hint") }}</p>
          </div>

          <!-- Needs review -->
          <div
            v-if="reviewRequests.length > 0"
            class="bg-gray-800/50 border border-amber-500/30 rounded-xl p-6 space-y-4"
          >
            <h2 class="text-lg font-semibold text-white">{{ t("sepa.review_title") }}</h2>
            <p class="text-sm text-gray-400">{{ t("sepa.review_help") }}</p>
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-gray-500">
                  <th class="py-2 pr-4">{{ t("sepa.column_reference") }}</th>
                  <th class="py-2 pr-4">{{ t("sepa.column_due") }}</th>
                  <th class="py-2 pr-4">{{ t("sepa.column_reason") }}</th>
                  <th class="py-2"></th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in reviewRequests"
                  :key="row.reference"
                  class="border-t border-gray-700 text-gray-300"
                >
                  <td class="py-2 pr-4 font-mono text-xs">{{ row.reference }}</td>
                  <td class="py-2 pr-4">{{ formatAmount(row.amountDue) }} {{ row.currency }}</td>
                  <td class="py-2 pr-4">{{ row.reviewReason }}</td>
                  <td class="py-2 text-right whitespace-nowrap">
                    <button
                      v-if="row.reference.startsWith('QR-')"
                      type="button"
                      :disabled="nopHistory.loading"
                      class="px-3 py-1.5 mr-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700/60 text-xs disabled:opacity-60"
                      @click="openNopHistory(row.reference)"
                    >
                      {{ t("sepa.nop_history_button") }}
                    </button>
                    <button
                      type="button"
                      :disabled="confirming === row.reference"
                      class="px-3 py-1.5 rounded-lg border border-green-500/40 text-green-400 hover:bg-green-500/10 text-xs disabled:opacity-60"
                      @click="confirmRequest(row.reference)"
                    >
                      {{ t("sepa.mark_paid") }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Awaiting payment -->
          <div class="bg-gray-800/50 border border-gray-700 rounded-xl p-6 space-y-4">
            <h2 class="text-lg font-semibold text-white">{{ t("sepa.pending_title") }}</h2>
            <p class="text-sm text-gray-400">{{ t("sepa.pending_help") }}</p>
            <p v-if="pendingRequests.length === 0" class="text-sm text-gray-500">
              {{ t("sepa.pending_empty") }}
            </p>
            <table v-else class="w-full text-sm">
              <thead>
                <tr class="text-left text-gray-500">
                  <th class="py-2 pr-4">{{ t("sepa.column_reference") }}</th>
                  <th class="py-2 pr-4">{{ t("sepa.column_due") }}</th>
                  <th class="py-2 pr-4">{{ t("sepa.column_created") }}</th>
                  <th class="py-2"></th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in pendingRequests"
                  :key="row.reference"
                  class="border-t border-gray-700 text-gray-300"
                >
                  <td class="py-2 pr-4 font-mono text-xs">{{ row.reference }}</td>
                  <td class="py-2 pr-4">{{ formatAmount(row.amountDue) }} {{ row.currency }}</td>
                  <td class="py-2 pr-4">{{ formatDate(row.createdAt) }}</td>
                  <td class="py-2 text-right whitespace-nowrap">
                    <button
                      v-if="row.reference.startsWith('QR-')"
                      type="button"
                      :disabled="nopHistory.loading"
                      class="px-3 py-1.5 mr-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700/60 text-xs disabled:opacity-60"
                      @click="openNopHistory(row.reference)"
                    >
                      {{ t("sepa.nop_history_button") }}
                    </button>
                    <button
                      type="button"
                      :disabled="confirming === row.reference"
                      class="px-3 py-1.5 rounded-lg border border-green-500/40 text-green-400 hover:bg-green-500/10 text-xs disabled:opacity-60"
                      @click="confirmRequest(row.reference)"
                    >
                      {{ t("sepa.mark_paid") }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        </div>
      </AppScrollPane>
    </div>

    <!-- Where is my payment (public NOP diagnostics) -->
    <div
      v-if="nopHistory.open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
      data-testid="sepa-nop-history"
      @click.self="closeNopHistory"
    >
      <div class="w-full max-w-lg bg-gray-900 border border-gray-700 rounded-xl p-6 space-y-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h2 class="text-lg font-semibold text-white">{{ t("sepa.nop_history_title") }}</h2>
            <p class="text-xs text-gray-500 font-mono break-all">{{ nopHistory.reference }}</p>
          </div>
          <button type="button" class="text-gray-400 hover:text-white text-sm" @click="closeNopHistory">
            {{ t("sepa.nop_history_close") }}
          </button>
        </div>

        <p v-if="nopHistory.loading" class="text-sm text-gray-400">{{ t("sepa.nop_history_loading") }}</p>
        <p v-else-if="nopHistory.error" class="text-sm text-red-400">{{ nopHistory.error }}</p>
        <template v-else-if="nopHistory.data">
          <p class="text-xs text-gray-500">
            {{ t("sepa.nop_history_intro", { environment: nopHistory.data.environment }) }}
          </p>

          <template v-if="nopHistory.data.status === 'found'">
            <div class="rounded-lg border border-blue-500/30 bg-blue-500/10 p-3 text-sm text-blue-200 space-y-1">
              <p>{{ t("sepa.nop_history_found") }}</p>
              <p v-if="nopHistory.data.amount !== null && nopHistory.data.amount !== undefined">
                {{ t("sepa.nop_history_amount", { amount: formatAmount(nopHistory.data.amount), currency: nopHistory.data.currency ?? "" }) }}
              </p>
              <p v-if="nopHistory.data.organizationName">
                {{ t("sepa.nop_history_org", { name: nopHistory.data.organizationName }) }}
              </p>
            </div>
            <ol class="space-y-2 text-sm">
              <li
                v-for="step in nopHistorySteps"
                :key="step.key"
                class="flex items-start gap-3"
                :class="step.at ? 'text-gray-200' : 'text-gray-500'"
              >
                <span class="mt-0.5">{{ step.at ? "●" : "○" }}</span>
                <span class="flex-1">{{ t(step.label) }}</span>
                <span class="font-mono text-xs">{{ step.at ? formatDate(step.at) : t("sepa.nop_history_pending_step") }}</span>
              </li>
            </ol>
            <p class="text-xs text-gray-500">{{ t("sepa.nop_history_disclaimer") }}</p>
          </template>
          <p v-else-if="nopHistory.data.status === 'not_found'" class="text-sm text-gray-300">
            {{ t("sepa.nop_history_not_found") }}
          </p>
          <p v-else-if="nopHistory.data.status === 'invalid_id'" class="text-sm text-gray-300">
            {{ t("sepa.nop_history_invalid") }}
          </p>
          <p v-else class="text-sm text-amber-300">
            {{ t("sepa.nop_history_unavailable", { message: nopHistory.data.message ?? "" }) }}
          </p>
        </template>
      </div>
    </div>
  </RafflesPageLayout>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from "vue";
import { useI18n } from "vue-i18n";
import RafflesPageLayout from "../../components/stores/RafflesPageLayout.vue";
import AppScrollPane from "../../components/layout/AppScrollPane.vue";
import { useStorePageShell } from "../../composables/useStorePageShell";
import { useAppsStore } from "../../store/apps";
import { useFlashStore } from "../../store/flash";
import { getApiErrorMessage } from "../../composables/useApiError";
import { describeSepaBankFailure } from "../../utils/sepaBankFailure";
import api from "../../services/api";

interface SepaSettings {
  configured: boolean;
  enabled: boolean;
  countryProfile: string;
  iban: string;
  beneficiary: string;
  bic: string | null;
  message: string | null;
  confirmationBackend: string;
  supportedBackends?: string[];
  skQrVariant: string;
  amountTolerance: number;
  nopEnvironment: string;
  nopCertSet: boolean;
  fioTokenSet: boolean;
  revolutEnvironment?: string;
  revolutApiKeySet?: boolean;
  revolutSigningKeySet?: boolean;
  revolutPublicKeyPem?: string | null;
  revolutWebhookRegistered?: boolean;
  revolutWebhookUrl?: string | null;
  wiseEnvironment?: string;
  wiseApiTokenSet?: boolean;
  wiseProfileId?: number | null;
  wiseScaKeySet?: boolean;
  wiseScaPublicKeyPem?: string | null;
  wiseWebhookRegistered?: boolean;
  wiseWebhookUrl?: string | null;
  checkoutConfirmEnabled: boolean;
  nopVatsk: string | null;
  nopPokladnica: string | null;
}

interface SepaPaymentRequest {
  reference: string;
  invoiceId: string;
  state: string;
  amountDue: number;
  currency: string;
  createdAt: string;
  reviewReason: string | null;
}

interface SepaNopHistory {
  reference: string;
  status: "found" | "not_found" | "invalid_id" | "unavailable";
  environment: string;
  message: string | null;
  transactionId?: string | null;
  createdAt?: string | null;
  indexedAt?: string | null;
  matchedAt?: string | null;
  publishedAt?: string | null;
  receivedAt?: string | null;
  organizationName?: string | null;
  nopStatus?: string | null;
  amount?: number | null;
  currency?: string | null;
}

const { t, locale } = useI18n();
const flashStore = useFlashStore();
const appsStore = useAppsStore();
const { storeId, store, error, loadStore, goSettings, goSection } = useStorePageShell();
const apps = computed(() => appsStore.apps);

const pageLoading = ref(true);
const pluginUnavailable = ref(false);
const settings = ref<SepaSettings | null>(null);
const saving = ref(false);
const certWorking = ref(false);
const testing = ref(false);
const testResult = ref<{ ok: boolean; message: string | null } | null>(null);
const confirming = ref<string | null>(null);
const requests = ref<SepaPaymentRequest[]>([]);
const bmail = ref<{ enabled: boolean; address: string | null }>({ enabled: false, address: null });
const bmailCopied = ref(false);
const nopHistory = reactive<{
  open: boolean;
  loading: boolean;
  reference: string;
  data: SepaNopHistory | null;
  error: string | null;
}>({ open: false, loading: false, reference: "", data: null, error: null });
const fieldErrors = reactive<Record<string, string>>({});

const form = reactive({
  enabled: false,
  checkout_confirm_enabled: false,
  country_profile: "SK",
  sk_qr_variant: "payme",
  iban: "",
  beneficiary: "",
  bic: "",
  message: "",
  confirmation_backend: "manual",
  amount_tolerance: 0,
});

const certForm = reactive({ pfx_password: "", nop_environment: "INT" });
const fioToken = ref("");
const fioWorking = ref(false);
const revolutForm = reactive({
  environment: "PROD",
  api_key: "",
  webhook_secret: "",
});
const revolutWorking = ref(false);
const revolutPublicKeyCopied = ref(false);
const revolutWebhookCopied = ref(false);
const wiseForm = reactive({
  environment: "PROD",
  api_token: "",
  profile_id: "",
});
const wiseWorking = ref(false);
const wisePublicKeyCopied = ref(false);
const wiseWebhookCopied = ref(false);
const certFiles = reactive<{ pfx: File | null; cert: File | null; key: File | null }>({
  pfx: null,
  cert: null,
  key: null,
});
const pfxInput = ref<HTMLInputElement | null>(null);
const certPemInput = ref<HTMLInputElement | null>(null);
const keyPemInput = ref<HTMLInputElement | null>(null);

const supportedBackends = computed(
  () => settings.value?.supportedBackends ?? ["manual", "fio", "nop-mqtt", "nop-rest"],
);
const revolutSupported = computed(() => supportedBackends.value.includes("revolut"));
const wiseSupported = computed(() => supportedBackends.value.includes("wise"));
const savedBackend = computed(() => (settings.value?.configured ? settings.value.confirmationBackend : "manual"));
const backendDirty = computed(
  () => !!settings.value?.configured && form.confirmation_backend !== settings.value.confirmationBackend,
);
const isNopBackend = computed(() => form.confirmation_backend.startsWith("nop-"));

function backendLabel(backend: string): string {
  const key =
    backend === "fio" ? "sepa.backend_fio_short"
    : backend === "revolut" ? "sepa.backend_revolut_short"
    : backend === "wise" ? "sepa.backend_wise_short"
    : backend === "nop-mqtt" ? "sepa.backend_nop_mqtt_short"
    : backend === "nop-rest" ? "sepa.backend_nop_rest_short"
    : "sepa.backend_manual_short";
  return t(key);
}

const pendingRequests = computed(() => requests.value.filter((r) => r.state === "PENDING"));
const nopHistorySteps = computed(() => {
  const d = nopHistory.data;
  if (!d) return [];
  return [
    { key: "created", label: "sepa.nop_history_step_created", at: d.createdAt ?? null },
    { key: "indexed", label: "sepa.nop_history_step_indexed", at: d.indexedAt ?? null },
    { key: "matched", label: "sepa.nop_history_step_matched", at: d.matchedAt ?? null },
    { key: "published", label: "sepa.nop_history_step_published", at: d.publishedAt ?? null },
    { key: "received", label: "sepa.nop_history_step_received", at: d.receivedAt ?? null },
  ];
});
const reviewRequests = computed(() => requests.value.filter((r) => r.state === "MANUAL_REVIEW"));

function applySettings(data: SepaSettings) {
  settings.value = data;
  if (!data.configured) return;
  form.enabled = data.enabled;
  form.country_profile = data.countryProfile;
  form.sk_qr_variant = data.skQrVariant;
  form.iban = data.iban;
  form.beneficiary = data.beneficiary;
  form.bic = data.bic ?? "";
  form.message = data.message ?? "";
  form.confirmation_backend = data.confirmationBackend;
  form.amount_tolerance = data.amountTolerance;
  form.checkout_confirm_enabled = data.checkoutConfirmEnabled ?? false;
  certForm.nop_environment = data.nopEnvironment || "INT";
  revolutForm.environment = data.revolutEnvironment || "PROD";
  wiseForm.environment = data.wiseEnvironment || "PROD";
  wiseForm.profile_id = data.wiseProfileId ? String(data.wiseProfileId) : "";
}

/** Update server-side status flags without clobbering unsaved form selections. */
function syncSettingsOnly(data: SepaSettings) {
  settings.value = data;
}

async function reload(refreshProbe = false) {
  pageLoading.value = true;
  pluginUnavailable.value = false;
  try {
    const probe = await api.get(`/stores/${storeId.value}/sepa/status${refreshProbe ? "?refresh=1" : ""}`);
    if (!probe.data?.data?.available) {
      pluginUnavailable.value = true;
      return;
    }
    const [settingsRes, requestsRes, bmailRes] = await Promise.all([
      api.get(`/stores/${storeId.value}/sepa/settings`),
      api.get(`/stores/${storeId.value}/sepa/payment-requests`),
      api.get(`/stores/${storeId.value}/sepa/inbound-email`).catch(() => null),
    ]);
    applySettings(settingsRes.data?.data ?? settingsRes.data);
    requests.value = requestsRes.data?.data ?? [];
    if (bmailRes) {
      bmail.value = bmailRes.data?.data ?? { enabled: false, address: null };
    }
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.loading_failed")));
  } finally {
    pageLoading.value = false;
  }
}

function settingsPayload(backendOverride?: string) {
  const payload: Record<string, unknown> = {
    enabled: form.enabled,
    country_profile: form.country_profile,
    sk_qr_variant: form.sk_qr_variant,
    iban: form.iban,
    beneficiary: form.beneficiary,
    bic: form.bic || null,
    message: form.message || null,
    confirmation_backend: backendOverride ?? form.confirmation_backend,
    checkout_confirm_enabled: form.checkout_confirm_enabled,
    amount_tolerance: form.amount_tolerance || 0,
    nop_environment: certForm.nop_environment,
  };
  if (revolutSupported.value) {
    payload.revolut_environment = revolutForm.environment;
  }
  if (wiseSupported.value) {
    payload.wise_environment = wiseForm.environment;
  }
  return payload;
}

async function saveSettings() {
  Object.keys(fieldErrors).forEach((k) => delete fieldErrors[k]);

  // Capture the selection before any request - intermediate responses must
  // not be allowed to mutate what this Save was asked to persist.
  const chosenBackend = form.confirmation_backend;
  const wantsFio = chosenBackend === "fio";
  const wantsRevolut = chosenBackend === "revolut";
  const wantsWise = chosenBackend === "wise";
  const tokenInput = fioToken.value.trim();
  const revolutKeyInput = revolutForm.api_key.trim();
  const wiseTokenInput = wiseForm.api_token.trim();
  const wiseProfileInput = String(wiseForm.profile_id ?? "").trim();
  // The environments and both settings payloads are part of the same
  // snapshot: an edit made while a request is in flight belongs to the next Save.
  const revolutEnvironment = revolutForm.environment;
  const wiseEnvironment = wiseForm.environment;
  const initPayload = settingsPayload("manual");
  const finalPayload = settingsPayload(chosenBackend);

  if (wantsFio && !settings.value?.fioTokenSet && !tokenInput) {
    fieldErrors.fio_token = t("sepa.fio_token_required");
    flashStore.error(t("sepa.fio_token_required"));
    return;
  }
  if (wantsRevolut && !settings.value?.revolutApiKeySet && !revolutKeyInput) {
    fieldErrors.revolut_api_key = t("sepa.revolut_api_key_required");
    flashStore.error(t("sepa.revolut_api_key_required"));
    return;
  }
  if (wantsWise && !settings.value?.wiseApiTokenSet && !wiseTokenInput) {
    fieldErrors.wise_api_token = t("sepa.wise_api_token_required");
    flashStore.error(t("sepa.wise_api_token_required"));
    return;
  }
  if (chosenBackend.startsWith("nop-") && !settings.value?.nopCertSet) {
    fieldErrors.confirmation_backend = t("sepa.nop_cert_required_hint");
    flashStore.error(t("sepa.nop_cert_required_hint"));
    return;
  }

  saving.value = true;
  try {
    // One Save does the whole Fio/Revolut credential flow: filled credentials
    // are stored first (creating the settings row for a brand-new store when
    // needed) and the settings follow - syncSettingsOnly keeps server flags
    // accurate on partial failure without clobbering unsaved form inputs.
    if (wantsFio && tokenInput) {
      if (!settings.value?.configured) {
        const initRes = await api.put(`/stores/${storeId.value}/sepa/settings`, initPayload);
        syncSettingsOnly(initRes.data?.data ?? initRes.data);
      }
      const fioRes = await api.post(`/stores/${storeId.value}/sepa/fio-token`, { token: tokenInput });
      syncSettingsOnly(fioRes.data?.data ?? fioRes.data);
      if (fioToken.value.trim() === tokenInput) fioToken.value = "";
    }
    if (wantsRevolut && revolutKeyInput) {
      if (!settings.value?.configured) {
        const initRes = await api.put(`/stores/${storeId.value}/sepa/settings`, initPayload);
        syncSettingsOnly(initRes.data?.data ?? initRes.data);
      }
      const revRes = await api.post(`/stores/${storeId.value}/sepa/revolut/credentials`, {
        api_key: revolutKeyInput,
        environment: revolutEnvironment,
      });
      syncSettingsOnly(revRes.data?.data ?? revRes.data);
      if (revolutForm.api_key.trim() === revolutKeyInput) revolutForm.api_key = "";
    }
    if (wantsWise && (wiseTokenInput || wiseProfileInput !== String(settings.value?.wiseProfileId ?? ""))) {
      if (!settings.value?.configured) {
        const initRes = await api.put(`/stores/${storeId.value}/sepa/settings`, initPayload);
        syncSettingsOnly(initRes.data?.data ?? initRes.data);
      }
      const wisePayload: Record<string, unknown> = {
        environment: wiseEnvironment,
      };
      if (wiseTokenInput) {
        wisePayload.api_token = wiseTokenInput;
      }
      if (wiseProfileInput !== "") {
        wisePayload.profile_id = Number(wiseProfileInput);
      } else if (settings.value?.wiseProfileId) {
        wisePayload.clear_profile_id = true;
      }
      const wiseRes = await api.post(`/stores/${storeId.value}/sepa/wise/credentials`, wisePayload);
      syncSettingsOnly(wiseRes.data?.data ?? wiseRes.data);
      if (wiseForm.api_token.trim() === wiseTokenInput) wiseForm.api_token = "";
    }

    const res = await api.put(`/stores/${storeId.value}/sepa/settings`, finalPayload);
    applySettings(res.data?.data ?? res.data);
    flashStore.success(t("sepa.settings_saved"));
  } catch (err: unknown) {
    const response = (err as { response?: { status?: number; data?: { errors?: Record<string, string[]> } } })
      .response;
    if (response?.status === 422 && response.data?.errors) {
      for (const [key, messages] of Object.entries(response.data.errors)) {
        const mappedKey =
          key === "api_key" ? "revolut_api_key"
          : key === "api_token" ? "wise_api_token"
          : key === "token" ? "fio_token"
          : key;
        fieldErrors[mappedKey] = messages[0] ?? "";
      }
    }
    flashStore.error(getApiErrorMessage(err, t("sepa.settings_save_failed")));
  } finally {
    saving.value = false;
  }
}

function onFileChange(kind: "pfx" | "cert" | "key", event: Event) {
  const input = event.target as HTMLInputElement;
  certFiles[kind] = input.files?.[0] ?? null;
}

function resetCertInputs() {
  certFiles.pfx = null;
  certFiles.cert = null;
  certFiles.key = null;
  certForm.pfx_password = "";
  if (pfxInput.value) pfxInput.value.value = "";
  if (certPemInput.value) certPemInput.value.value = "";
  if (keyPemInput.value) keyPemInput.value.value = "";
}

async function uploadCertificate() {
  certWorking.value = true;
  try {
    const formData = new FormData();
    if (certFiles.pfx) {
      formData.append("pfx_file", certFiles.pfx);
      if (certForm.pfx_password) formData.append("pfx_password", certForm.pfx_password);
    } else if (certFiles.cert && certFiles.key) {
      formData.append("cert_pem_file", certFiles.cert);
      formData.append("key_pem_file", certFiles.key);
    }
    formData.append("nop_environment", certForm.nop_environment);
    const res = await api.post(`/stores/${storeId.value}/sepa/certificate`, formData);
    applySettings(res.data?.data ?? res.data);
    resetCertInputs();
    flashStore.success(t("sepa.certificate_uploaded_flash"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.certificate_upload_failed")));
  } finally {
    certWorking.value = false;
  }
}

async function clearFioToken() {
  if (!window.confirm(t("sepa.fio_token_clear_confirm"))) return;
  fioWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/fio-token`);
    applySettings(res.data?.data ?? res.data);
    flashStore.success(t("sepa.fio_token_cleared"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.fio_token_clear_failed")));
  } finally {
    fioWorking.value = false;
  }
}

async function clearRevolutCredentials() {
  if (!window.confirm(t("sepa.revolut_credentials_clear_confirm"))) return;
  revolutWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/revolut/credentials`);
    applySettings(res.data?.data ?? res.data);
    flashStore.success(t("sepa.revolut_credentials_cleared"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.revolut_credentials_clear_failed")));
  } finally {
    revolutWorking.value = false;
  }
}

async function generateRevolutSigningKey() {
  revolutWorking.value = true;
  try {
    const res = await api.post(`/stores/${storeId.value}/sepa/revolut/signing-key/generate`, {});
    syncSettingsOnly(res.data?.data ?? res.data);
    flashStore.success(t("sepa.revolut_signing_generated"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.revolut_signing_generate_failed")));
  } finally {
    revolutWorking.value = false;
  }
}

// A registration the bank refused says why (and what to do about it);
// anything else keeps the message of the response.
function webhookRegisterError(err: unknown, fallback: string): string {
  const failure = describeSepaBankFailure(err);
  return failure ? t(failure.key, failure.params) : getApiErrorMessage(err, fallback);
}

async function registerRevolutWebhook() {
  revolutWorking.value = true;
  try {
    const res = await api.post(`/stores/${storeId.value}/sepa/revolut/webhook/register`, {});
    syncSettingsOnly(res.data?.data ?? res.data);
    flashStore.success(t("sepa.revolut_webhook_registered"));
  } catch (err: unknown) {
    flashStore.error(webhookRegisterError(err, t("sepa.revolut_webhook_register_failed")));
  } finally {
    revolutWorking.value = false;
  }
}

async function saveRevolutWebhookSecret() {
  const secret = revolutForm.webhook_secret.trim();
  if (!secret) return;
  revolutWorking.value = true;
  try {
    const res = await api.post(`/stores/${storeId.value}/sepa/revolut/webhook/secret`, {
      signing_secret: secret,
    });
    syncSettingsOnly(res.data?.data ?? res.data);
    if (revolutForm.webhook_secret.trim() === secret) revolutForm.webhook_secret = "";
    flashStore.success(t("sepa.revolut_webhook_secret_saved"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.revolut_webhook_secret_save_failed")));
  } finally {
    revolutWorking.value = false;
  }
}

async function deleteRevolutWebhook() {
  if (!window.confirm(t("sepa.revolut_webhook_delete_confirm"))) return;
  revolutWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/revolut/webhook`);
    syncSettingsOnly(res.data?.data ?? res.data);
    flashStore.success(t("sepa.revolut_webhook_deleted"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.revolut_webhook_delete_failed")));
  } finally {
    revolutWorking.value = false;
  }
}

async function copyRevolutPublicKey() {
  if (!settings.value?.revolutPublicKeyPem) return;
  try {
    await navigator.clipboard.writeText(settings.value.revolutPublicKeyPem);
    revolutPublicKeyCopied.value = true;
    setTimeout(() => (revolutPublicKeyCopied.value = false), 2000);
  } catch {
    flashStore.error(t("sepa.bmail_copy_failed"));
  }
}

async function copyRevolutWebhookUrl() {
  if (!settings.value?.revolutWebhookUrl) return;
  try {
    await navigator.clipboard.writeText(settings.value.revolutWebhookUrl);
    revolutWebhookCopied.value = true;
    setTimeout(() => (revolutWebhookCopied.value = false), 2000);
  } catch {
    flashStore.error(t("sepa.bmail_copy_failed"));
  }
}

async function clearWiseCredentials() {
  if (!window.confirm(t("sepa.wise_credentials_clear_confirm"))) return;
  wiseWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/wise/credentials`);
    applySettings(res.data?.data ?? res.data);
    flashStore.success(t("sepa.wise_credentials_cleared"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.wise_credentials_clear_failed")));
  } finally {
    wiseWorking.value = false;
  }
}

async function generateWiseScaKey() {
  wiseWorking.value = true;
  try {
    const res = await api.post(`/stores/${storeId.value}/sepa/wise/sca-key/generate`, {});
    syncSettingsOnly(res.data?.data ?? res.data);
    flashStore.success(t("sepa.wise_sca_generated"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.wise_sca_generate_failed")));
  } finally {
    wiseWorking.value = false;
  }
}

async function clearWiseScaKey() {
  if (!window.confirm(t("sepa.wise_sca_clear_confirm"))) return;
  wiseWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/wise/sca-key`);
    syncSettingsOnly(res.data?.data ?? res.data);
    flashStore.success(t("sepa.wise_sca_cleared"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.wise_sca_clear_failed")));
  } finally {
    wiseWorking.value = false;
  }
}

async function registerWiseWebhook() {
  wiseWorking.value = true;
  try {
    const res = await api.post(`/stores/${storeId.value}/sepa/wise/webhook/register`, {});
    const updated: SepaSettings = res.data?.data ?? res.data;
    syncSettingsOnly(updated);
    if (!String(wiseForm.profile_id ?? "").trim() && updated?.wiseProfileId) {
      wiseForm.profile_id = String(updated.wiseProfileId);
    }
    flashStore.success(t("sepa.wise_webhook_registered"));
  } catch (err: unknown) {
    flashStore.error(webhookRegisterError(err, t("sepa.wise_webhook_register_failed")));
  } finally {
    wiseWorking.value = false;
  }
}

async function deleteWiseWebhook() {
  if (!window.confirm(t("sepa.wise_webhook_delete_confirm"))) return;
  wiseWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/wise/webhook`);
    syncSettingsOnly(res.data?.data ?? res.data);
    flashStore.success(t("sepa.wise_webhook_deleted"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.wise_webhook_delete_failed")));
  } finally {
    wiseWorking.value = false;
  }
}

async function copyWiseScaPublicKey() {
  if (!settings.value?.wiseScaPublicKeyPem) return;
  try {
    await navigator.clipboard.writeText(settings.value.wiseScaPublicKeyPem);
    wisePublicKeyCopied.value = true;
    setTimeout(() => (wisePublicKeyCopied.value = false), 2000);
  } catch {
    flashStore.error(t("sepa.bmail_copy_failed"));
  }
}

async function copyWiseWebhookUrl() {
  if (!settings.value?.wiseWebhookUrl) return;
  try {
    await navigator.clipboard.writeText(settings.value.wiseWebhookUrl);
    wiseWebhookCopied.value = true;
    setTimeout(() => (wiseWebhookCopied.value = false), 2000);
  } catch {
    flashStore.error(t("sepa.bmail_copy_failed"));
  }
}

async function clearCertificate() {
  if (!window.confirm(t("sepa.certificate_clear_confirm"))) return;
  certWorking.value = true;
  try {
    const res = await api.delete(`/stores/${storeId.value}/sepa/certificate`);
    applySettings(res.data?.data ?? res.data);
    flashStore.success(t("sepa.certificate_cleared"));
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.certificate_clear_failed")));
  } finally {
    certWorking.value = false;
  }
}

async function runTest() {
  testing.value = true;
  testResult.value = null;
  try {
    const res = await api.post(`/stores/${storeId.value}/sepa/test`, {});
    const data = res.data?.data ?? res.data;
    testResult.value = { ok: !!data.ok, message: data.message ?? null };
  } catch (err: unknown) {
    testResult.value = { ok: false, message: getApiErrorMessage(err, t("sepa.test_failed")) };
  } finally {
    testing.value = false;
  }
}

async function confirmRequest(reference: string) {
  confirming.value = reference;
  try {
    await api.post(`/stores/${storeId.value}/sepa/payment-requests/${encodeURIComponent(reference)}/confirm`, {});
    flashStore.success(t("sepa.payment_confirmed"));
    const res = await api.get(`/stores/${storeId.value}/sepa/payment-requests`);
    requests.value = res.data?.data ?? [];
  } catch (err: unknown) {
    flashStore.error(getApiErrorMessage(err, t("sepa.payment_confirm_failed")));
  } finally {
    confirming.value = null;
  }
}

async function openNopHistory(reference: string) {
  nopHistory.open = true;
  nopHistory.loading = true;
  nopHistory.reference = reference;
  nopHistory.data = null;
  nopHistory.error = null;
  try {
    const res = await api.get(
      `/stores/${storeId.value}/sepa/payment-requests/${encodeURIComponent(reference)}/nop-history`,
    );
    nopHistory.data = res.data?.data ?? res.data;
  } catch (err: unknown) {
    nopHistory.error = getApiErrorMessage(err, t("sepa.nop_history_failed"));
  } finally {
    nopHistory.loading = false;
  }
}

function closeNopHistory() {
  nopHistory.open = false;
}

async function copyBmailAddress() {
  if (!bmail.value.address) return;
  try {
    await navigator.clipboard.writeText(bmail.value.address);
    bmailCopied.value = true;
    setTimeout(() => (bmailCopied.value = false), 2000);
  } catch {
    flashStore.error(t("sepa.bmail_copy_failed"));
  }
}

function formatAmount(value: number): string {
  return new Intl.NumberFormat(locale.value, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number(value));
}

function formatDate(value: string): string {
  return new Date(value).toLocaleString(locale.value);
}

void reload();
</script>
