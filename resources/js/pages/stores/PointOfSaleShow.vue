<template>
  <AppShowLayout ref="layoutRef" :store="store" :app="app">
    <template #toolbar="{ app, store }">
      <!-- Save / Open PoS - onboarding pos-4 target is inside AppShowHeader on the buttons wrapper -->
      <AppShowHeader
        :title="app.name || t('apps.point_of_sale')"
        :subtitle="t('apps.pos_header_subtitle', { store: store?.name ?? '' })"
        :app-url="btcpayAppUrl"
        :qr-modal-title="t('stores.pos_url_qr')"
        :open-button-text="t('apps.open_pos')"
        form-id="pos-settings-form"
        :save-button-text="t('apps.save_pos_settings')"
        :saving-text="t('auth.saving')"
        :saving="saving"
        :show-save-button="configIsEditable"
      />
    </template>
    <template #default="{ app, store }">
      <!-- Content Container -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div v-if="!configIsEditable" class="space-y-6">
          <p role="alert" class="rounded-xl border border-red-500/30 bg-red-900/20 p-4 text-red-300">
            {{ t("stores.settings_load_failed") }}
          </p>
          <button
            type="button"
            @click="showDeleteModal = true"
            :disabled="saving || deleting"
            class="inline-flex items-center px-4 py-2 border border-red-600 rounded-xl text-sm font-medium text-red-400 hover:bg-red-600 hover:text-white transition-colors"
          >
            <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
            </svg>
            {{ t("stores.delete_app") }}
          </button>
        </div>
        <form
          v-else
          id="pos-settings-form"
          @submit.prevent="handleSubmit"
          class="space-y-6"
        >
          <div
            class="bg-gray-800 shadow-xl rounded-2xl border border-gray-700 overflow-hidden"
          >
            <div class="p-6 sm:p-8 space-y-6">
              <!-- App Name and Title -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label
                    for="appName"
                    class="block text-sm font-medium text-gray-300 mb-1"
                  >
                    {{ t("apps.app_name") }} <span class="text-red-400">*</span>
                  </label>
                  <input
                    id="appName"
                    v-model="form.appName"
                    type="text"
                    required
                    class="block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all"
                  />
                </div>

                <div>
                  <label
                    for="title"
                    class="block text-sm font-medium text-gray-300 mb-1"
                  >
                    {{ t("apps.pos_title_display_label") }}
                  </label>
                  <input
                    id="title"
                    v-model="form.title"
                    type="text"
                    class="block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all"
                  />
                </div>
              </div>

              <!-- Default View Selection -->
              <div data-onboarding="pos-2">
                <label class="block text-sm font-medium text-gray-300 mb-3">
                  {{ t("apps.pos_style") }}
                </label>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                  <!-- Light (Keypad) -->
                  <div
                    @click="form.defaultView = 'Light'"
                    :class="[
                      'relative rounded-xl border-2 p-4 cursor-pointer transition-all duration-200 flex flex-col items-center text-center gap-3',
                      form.defaultView === 'Light'
                        ? 'border-indigo-500 bg-indigo-500/10'
                        : 'border-gray-700 bg-gray-900/50 hover:border-gray-600 hover:bg-gray-800',
                    ]"
                  >
                    <div
                      :class="[
                        'p-3 rounded-full',
                        form.defaultView === 'Light'
                          ? 'bg-indigo-500 text-white'
                          : 'bg-gray-700 text-gray-400',
                      ]"
                    >
                      <svg
                        class="w-6 h-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"
                        />
                      </svg>
                    </div>
                    <span class="text-sm font-medium text-white">{{
                      t("apps.pos_style_light")
                    }}</span>
                    <div
                      v-if="form.defaultView === 'Light'"
                      class="absolute top-2 right-2 text-indigo-500"
                    >
                      <svg
                        class="w-4 h-4"
                        fill="currentColor"
                        viewBox="0 0 20 20"
                      >
                        <path
                          fill-rule="evenodd"
                          d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                          clip-rule="evenodd"
                        />
                      </svg>
                    </div>
                  </div>

                  <!-- Static (Product List) -->
                  <div
                    @click="form.defaultView = 'Static'"
                    :class="[
                      'relative rounded-xl border-2 p-4 cursor-pointer transition-all duration-200 flex flex-col items-center text-center gap-3',
                      form.defaultView === 'Static'
                        ? 'border-indigo-500 bg-indigo-500/10'
                        : 'border-gray-700 bg-gray-900/50 hover:border-gray-600 hover:bg-gray-800',
                    ]"
                  >
                    <div
                      :class="[
                        'p-3 rounded-full',
                        form.defaultView === 'Static'
                          ? 'bg-indigo-500 text-white'
                          : 'bg-gray-700 text-gray-400',
                      ]"
                    >
                      <svg
                        class="w-6 h-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M4 6h16M4 10h16M4 14h16M4 18h16"
                        />
                      </svg>
                    </div>
                    <span class="text-sm font-medium text-white">{{
                      t("apps.pos_style_static")
                    }}</span>
                    <div
                      v-if="form.defaultView === 'Static'"
                      class="absolute top-2 right-2 text-indigo-500"
                    >
                      <svg
                        class="w-4 h-4"
                        fill="currentColor"
                        viewBox="0 0 20 20"
                      >
                        <path
                          fill-rule="evenodd"
                          d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                          clip-rule="evenodd"
                        />
                      </svg>
                    </div>
                  </div>

                  <!-- Cart (Product List + Cart) -->
                  <div
                    @click="form.defaultView = 'Cart'"
                    :class="[
                      'relative rounded-xl border-2 p-4 cursor-pointer transition-all duration-200 flex flex-col items-center text-center gap-3',
                      form.defaultView === 'Cart'
                        ? 'border-indigo-500 bg-indigo-500/10'
                        : 'border-gray-700 bg-gray-900/50 hover:border-gray-600 hover:bg-gray-800',
                    ]"
                  >
                    <div
                      :class="[
                        'p-3 rounded-full',
                        form.defaultView === 'Cart'
                          ? 'bg-indigo-500 text-white'
                          : 'bg-gray-700 text-gray-400',
                      ]"
                    >
                      <svg
                        class="w-6 h-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"
                        />
                      </svg>
                    </div>
                    <span class="text-sm font-medium text-white">{{
                      t("apps.pos_style_cart")
                    }}</span>
                    <div
                      v-if="form.defaultView === 'Cart'"
                      class="absolute top-2 right-2 text-indigo-500"
                    >
                      <svg
                        class="w-4 h-4"
                        fill="currentColor"
                        viewBox="0 0 20 20"
                      >
                        <path
                          fill-rule="evenodd"
                          d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                          clip-rule="evenodd"
                        />
                      </svg>
                    </div>
                  </div>

                  <!-- Print -->
                  <div
                    @click="form.defaultView = 'Print'"
                    :class="[
                      'relative rounded-xl border-2 p-4 cursor-pointer transition-all duration-200 flex flex-col items-center text-center gap-3',
                      form.defaultView === 'Print'
                        ? 'border-indigo-500 bg-indigo-500/10'
                        : 'border-gray-700 bg-gray-900/50 hover:border-gray-600 hover:bg-gray-800',
                    ]"
                  >
                    <div
                      :class="[
                        'p-3 rounded-full',
                        form.defaultView === 'Print'
                          ? 'bg-indigo-500 text-white'
                          : 'bg-gray-700 text-gray-400',
                      ]"
                    >
                      <svg
                        class="w-6 h-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"
                        />
                      </svg>
                    </div>
                    <span class="text-sm font-medium text-white">{{
                      t("apps.pos_style_print")
                    }}</span>
                    <div
                      v-if="form.defaultView === 'Print'"
                      class="absolute top-2 right-2 text-indigo-500"
                    >
                      <svg
                        class="w-4 h-4"
                        fill="currentColor"
                        viewBox="0 0 20 20"
                      >
                        <path
                          fill-rule="evenodd"
                          d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                          clip-rule="evenodd"
                        />
                      </svg>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Description -->
              <div
                v-if="
                  form.defaultView === 'Static' || form.defaultView === 'Cart'
                "
              >
                <label
                  for="description"
                  class="block text-sm font-medium text-gray-300 mb-1"
                >
                  {{ t("apps.pos_description_label") }}
                </label>
                <textarea
                  id="description"
                  v-model="form.description"
                  rows="3"
                  class="block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all"
                ></textarea>
              </div>

              <!-- Keypad Settings -->
              <div v-if="form.defaultView === 'Light'" class="mt-6">
                <div
                  class="flex items-center bg-gray-900 border border-gray-700 p-4 rounded-xl"
                >
                  <input
                    id="showItems"
                    v-model="form.showItems"
                    type="checkbox"
                    class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                  />
                  <label
                    for="showItems"
                    class="ml-3 block text-sm font-medium text-gray-200"
                  >
                    {{ t("apps.pos_keypad_show_items") }}
                  </label>
                </div>
              </div>

              <!-- Products Editor -->
              <div v-if="shouldShowProductsEditor">
                <PointOfSaleProductsEditor
                  v-model:products="products"
                  :currency="form.currency || store?.default_currency || 'EUR'"
                  @add="addProduct"
                  @edit="editProduct"
                />
              </div>

              <!-- Advanced Settings Accordion (onboarding pos-3) -->
              <div class="">
                <div class="">
                  <button
                    type="button"
                    data-onboarding="pos-3"
                    @click="showAdvancedSettings = !showAdvancedSettings"
                    class="border border-gray-700/50 w-full px-6 py-4 flex items-center justify-between text-left bg-gray-700/50 hover:bg-gray-700 transition-colors rounded-t-xl"
                  >
                    <span class="text-xl font-medium text-orange-500">{{
                      t("apps.pos_extra_settings")
                    }}</span>
                    <svg
                      class="h-5 w-5 text-orange-500 transform transition-transform duration-200"
                      :class="{ 'rotate-180': showAdvancedSettings }"
                      fill="none"
                      viewBox="0 0 24 24"
                      stroke="currentColor"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M19 9l-7 7-7-7"
                      />
                    </svg>
                  </button>
                  <div
                    v-show="showAdvancedSettings"
                    class="border border-gray-700/50 pt-6 rounded-b-xl overflow-hidden p-6 py-6 space-y-6"
                  >
                    <div class="px-6">
                      <!-- Checkout Settings -->
                      <div>
                        <h3 class="text-lg font-medium text-white mb-4">
                          {{ t("apps.pos_checkout_settings") }}
                        </h3>
                        <div
                          class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 py-4"
                        >
                          <!-- Customer Data -->
                          <div>
                            <label
                              for="requestCustomerData"
                              class="block text-sm font-medium text-gray-300 mb-1"
                            >
                              {{ t("apps.pos_request_customer_data") }}
                            </label>
                            <Select
                              id="requestCustomerData"
                              v-model="form.requestCustomerData"
                              :options="customerDataOptions"
                              :placeholder="t('apps.pos_customer_data_none')"
                            />
                          </div>

                          <!-- Currency -->
                          <div>
                            <label
                              for="currency"
                              class="block text-sm font-medium text-gray-300 mb-1"
                            >
                              {{ t("apps.pos_currency_label") }}
                            </label>
                            <input
                              id="currency"
                              v-model="form.currency"
                              type="text"
                              list="currency-selection-suggestion"
                              :placeholder="t('apps.pos_currency_placeholder')"
                              class="block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all"
                            />
                            <datalist id="currency-selection-suggestion">
                              <option
                                v-for="currency in currencies"
                                :key="currency.code"
                                :value="currency.code"
                              >
                                {{ currency.code }} - {{ currency.name }}
                              </option>
                            </datalist>
                            <p class="mt-1 text-xs text-gray-500">
                              {{
                                t("apps.pos_currency_hint", {
                                  currency: store?.default_currency || "EUR",
                                })
                              }}
                            </p>
                          </div>

                          <!-- Tax Rate -->
                          <div>
                            <label
                              for="defaultTaxRate"
                              class="block text-sm font-medium text-gray-300 mb-1"
                            >
                              {{ t("apps.pos_default_tax_rate") }}
                            </label>
                            <div class="flex rounded-xl shadow-sm">
                              <input
                                id="defaultTaxRate"
                                v-model.number="form.defaultTaxRate"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                class="flex-1 min-w-0 block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-l-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all"
                                placeholder="0.00"
                              />
                              <span
                                class="inline-flex items-center px-4 rounded-r-xl border border-l-0 border-gray-600 bg-gray-700 text-gray-300 text-sm font-medium"
                              >
                                %
                              </span>
                            </div>
                          </div>
                        </div>
                        <div
                          class="flex items-start bg-gray-900 border border-gray-700 p-4 rounded-xl mt-4"
                        >
                          <input
                            id="taxIncludedInPrice"
                            v-model="form.taxIncludedInPrice"
                            type="checkbox"
                            class="h-5 w-5 mt-0.5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                          />
                          <label for="taxIncludedInPrice" class="ml-3 block">
                            <span class="text-sm font-medium text-gray-200">
                              {{ t("apps.pos_tax_included_in_price") }}
                            </span>
                            <span class="block text-xs text-gray-500 mt-1">
                              {{ t("apps.pos_tax_included_in_price_hint") }}
                            </span>
                          </label>
                        </div>
                      </div>

                      <div class="grid grid-cols-1 md:grid-cols-3 gap-6 py-4">
                        <!-- Tips -->
                        <div>
                          <div class="flex items-center mb-4">
                            <input
                              id="enableTips"
                              v-model="form.enableTips"
                              type="checkbox"
                              class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                            />
                            <label
                              for="enableTips"
                              class="ml-3 block text-sm font-medium text-white"
                            >
                              {{ t("apps.pos_enable_tips") }}
                            </label>
                          </div>

                          <div v-if="form.enableTips" class="space-y-4">
                            <div>
                              <label
                                for="tipsMessage"
                                class="block text-xs font-medium text-gray-400 mb-1"
                              >
                                {{ t("apps.pos_tip_message") }}
                              </label>
                              <input
                                id="tipsMessage"
                                v-model="form.tipsMessage"
                                type="text"
                                class="block w-full px-4 py-3 bg-gray-800 border border-gray-600 rounded-lg text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm"
                              />
                            </div>
                            <div>
                              <label
                                for="tipTaxRate"
                                class="block text-xs font-medium text-gray-400 mb-1"
                              >
                                {{ t("apps.pos_tip_tax_rate") }}
                              </label>
                              <div class="flex rounded-lg shadow-sm">
                                <input
                                  id="tipTaxRate"
                                  :value="
                                    form.tipTaxRate === null ||
                                    form.tipTaxRate === undefined
                                      ? ''
                                      : form.tipTaxRate
                                  "
                                  type="number"
                                  step="0.01"
                                  min="0"
                                  max="100"
                                  class="flex-1 min-w-0 block w-full px-4 py-3 bg-gray-800 border border-gray-600 rounded-l-lg text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm"
                                  placeholder="0.00"
                                  @input="onTipTaxRateInput"
                                />
                                <span
                                  class="inline-flex items-center px-3 rounded-r-lg border border-l-0 border-gray-600 bg-gray-700 text-gray-300 text-sm"
                                >
                                  %
                                </span>
                              </div>
                              <p class="mt-1 text-xs text-gray-500">
                                {{ t("apps.pos_tip_tax_rate_hint") }}
                              </p>
                            </div>
                          </div>
                        </div>

                        <!-- Custom Payments - Only available for Static (Product list) and Print display -->
                        <div
                          v-if="
                            form.defaultView === 'Static' ||
                            form.defaultView === 'Print'
                          "
                          class=""
                        >
                          <div class="flex items-center mb-4">
                            <input
                              id="showCustomAmount"
                              v-model="form.showCustomAmount"
                              type="checkbox"
                              class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                            />
                            <label
                              for="showCustomAmount"
                              class="ml-3 block text-sm font-medium text-white"
                            >
                              {{ t("apps.pos_allow_custom_amount") }}
                            </label>
                          </div>

                          <div v-if="form.showCustomAmount">
                            <label
                              for="customAmountPayButtonText"
                              class="block text-xs font-medium text-gray-400 mb-1"
                            >
                              {{ t("apps.pos_custom_pay_button_text") }}
                            </label>
                            <input
                              id="customAmountPayButtonText"
                              v-model="form.customAmountPayButtonText"
                              type="text"
                              :maxlength="POS_BUTTON_TEXT_MAX_LENGTH"
                              class="block w-full px-3 py-2 bg-gray-800 border border-gray-600 rounded-lg text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm"
                            />
                          </div>
                        </div>

                        <!-- Discounts - Only available for Light (Keypad) and Cart (Product list with cart) -->
                        <div
                          v-if="
                            form.defaultView === 'Light' ||
                            form.defaultView === 'Cart'
                          "
                          class=""
                        >
                          <div class="flex items-center">
                            <input
                              id="showDiscount"
                              v-model="form.showDiscount"
                              type="checkbox"
                              class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                            />
                            <label
                              for="showDiscount"
                              class="ml-3 block text-sm font-medium text-white"
                            >
                              {{ t("apps.pos_allow_discount") }}
                            </label>
                          </div>
                          <p class="mt-2 text-xs text-gray-500 ml-8">
                            {{ t("apps.pos_discount_self_checkout_hint") }}
                          </p>
                        </div>
                      </div>

                      <!-- Cart Options -->
                      <div
                        v-if="form.defaultView === 'Cart'"
                        class="border-t border-gray-700/50 pt-6"
                      >
                        <h3 class="text-lg font-medium text-white mb-4">
                          {{ t("apps.pos_cart_settings") }}
                        </h3>
                        <div class="flex flex-col sm:flex-row gap-6">
                          <div
                            class="flex items-center bg-gray-900 border border-gray-700 p-4 rounded-xl flex-1"
                          >
                            <input
                              id="showSearch"
                              v-model="form.showSearch"
                              type="checkbox"
                              class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                            />
                            <label
                              for="showSearch"
                              class="ml-3 block text-sm font-medium text-white"
                            >
                              {{ t("apps.pos_display_search") }}
                            </label>
                          </div>

                          <div
                            class="flex items-center bg-gray-900 border border-gray-700 p-4 rounded-xl flex-1"
                          >
                            <input
                              id="showCategories"
                              v-model="form.showCategories"
                              type="checkbox"
                              class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-600 bg-gray-800 rounded transition-colors"
                            />
                            <label
                              for="showCategories"
                              class="ml-3 block text-sm font-medium text-white"
                            >
                              {{ t("apps.pos_display_categories") }}
                            </label>
                          </div>
                        </div>
                      </div>

                      <!-- Button Text -->
                      <div
                        v-if="
                          form.defaultView === 'Static' ||
                          form.defaultView === 'Cart'
                        "
                        class="border-t border-gray-700/50 pt-6"
                      >
                        <label
                          for="fixedAmountPayButtonText"
                          class="block text-sm font-medium text-gray-300 mb-1"
                        >
                          {{ t("apps.pos_buy_button_text") }}
                        </label>
                        <input
                          id="fixedAmountPayButtonText"
                          v-model="form.fixedAmountPayButtonText"
                          type="text"
                          :maxlength="POS_BUTTON_TEXT_MAX_LENGTH"
                          :placeholder="t('apps.pos_buy_button_placeholder')"
                          class="block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all"
                        />
                        <p class="mt-1 text-xs text-gray-500">
                          {{ t("apps.pos_price_placeholder_hint") }}
                        </p>
                      </div>
                    </div>
                    <!-- Additional Options (Accordion style) -->
                    <div
                      class="border-t border-gray-700/50 p-6 space-y-4 bg-gray-700/50"
                    >
                      <div class="mb-4">
                        <div class="flex items-center gap-2">
                          <h3 class="text-xl font-bold text-white">
                            {{ t("apps.pos_advanced_options") }}
                          </h3>
                          <button
                            v-if="!canEditAdvancedOptions"
                            type="button"
                            @click="
                              showProUpgradeNotice = !showProUpgradeNotice
                            "
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-medium bg-amber-500/20 text-amber-400 border border-amber-500/30 transition-colors"
                          >
                            <ProPlanBadge />
                            <svg
                              class="w-3.5 h-3.5 transition-transform duration-200"
                              :class="{ 'rotate-180': showProUpgradeNotice }"
                              fill="none"
                              viewBox="0 0 24 24"
                              stroke="currentColor"
                            >
                              <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M19 9l-7 7-7-7"
                              />
                            </svg>
                          </button>
                        </div>
                        <Transition
                          enter-active-class="transition ease-out duration-200"
                          enter-from-class="opacity-0 -translate-y-1"
                          enter-to-class="opacity-100 translate-y-0"
                          leave-active-class="transition ease-in duration-150"
                          leave-from-class="opacity-100 translate-y-0"
                          leave-to-class="opacity-0 -translate-y-1"
                        >
                          <div
                            v-if="
                              !canEditAdvancedOptions && showProUpgradeNotice
                            "
                            class="mt-3 p-3 rounded-lg bg-indigo-500/10 border border-indigo-500/20 text-sm text-indigo-200"
                          >
                            <p class="mb-2">
                              {{ t("stores.pos_advanced_options_pro_only") }}
                            </p>
                            <AppNavLink
                              :href="'/account'"
                              class="inline-flex items-center font-medium text-indigo-300 hover:text-indigo-200 underline underline-offset-2"
                            >
                              {{ t("stores.upgrade_to_pro") }}
                              <svg
                                class="w-4 h-4 ml-1"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                              >
                                <path
                                  stroke-linecap="round"
                                  stroke-linejoin="round"
                                  stroke-width="2"
                                  d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"
                                />
                              </svg>
                            </AppNavLink>
                          </div>
                        </Transition>
                      </div>

                      <!-- HTML Headers -->
                      <div
                        class="border border-gray-700 rounded-xl overflow-hidden"
                      >
                        <button
                          type="button"
                          @click="
                            accordionSections.htmlHeaders =
                              !accordionSections.htmlHeaders
                          "
                          class="w-full px-6 py-4 flex items-center justify-between text-left bg-gray-800 hover:bg-gray-700 transition-colors"
                        >
                          <span class="font-medium text-white">{{
                            t("apps.pos_html_headers")
                          }}</span>
                          <svg
                            class="h-5 w-5 text-gray-400 transform transition-transform duration-200"
                            :class="{
                              'rotate-180': accordionSections.htmlHeaders,
                            }"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M19 9l-7 7-7-7"
                            />
                          </svg>
                        </button>
                        <div
                          v-show="accordionSections.htmlHeaders"
                          class="px-6 py-6 bg-gray-900 border-t border-gray-700 space-y-4"
                        >
                          <div>
                            <label
                              for="htmlLang"
                              class="block text-sm font-medium text-gray-300 mb-1"
                              >{{ t("apps.pos_html_lang") }}</label
                            >
                            <input
                              id="htmlLang"
                              v-model="form.htmlLang"
                              type="text"
                              placeholder="en"
                              :disabled="!canEditAdvancedOptions"
                              class="block w-full px-4 py-3 bg-gray-800 border border-gray-600 rounded-xl text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60 disabled:cursor-not-allowed"
                            />
                          </div>
                          <div>
                            <label
                              for="htmlMetaTags"
                              class="block text-sm font-medium text-gray-300 mb-1"
                              >{{ t("apps.pos_meta_tags") }}</label
                            >
                            <textarea
                              id="htmlMetaTags"
                              v-model="form.htmlMetaTags"
                              rows="3"
                              :disabled="!canEditAdvancedOptions"
                              class="block w-full px-4 py-3 bg-gray-800 border border-gray-600 rounded-xl text-white font-mono text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60 disabled:cursor-not-allowed"
                            ></textarea>
                          </div>
                        </div>
                      </div>

                      <!-- Redirects -->
                      <div
                        class="border border-gray-700 rounded-xl overflow-hidden"
                      >
                        <button
                          type="button"
                          @click="
                            accordionSections.redirects =
                              !accordionSections.redirects
                          "
                          class="w-full px-6 py-4 flex items-center justify-between text-left bg-gray-800 hover:bg-gray-700 transition-colors"
                        >
                          <span class="font-medium text-white">{{
                            t("apps.pos_redirects")
                          }}</span>
                          <svg
                            class="h-5 w-5 text-gray-400 transform transition-transform duration-200"
                            :class="{
                              'rotate-180': accordionSections.redirects,
                            }"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M19 9l-7 7-7-7"
                            />
                          </svg>
                        </button>
                        <div
                          v-show="accordionSections.redirects"
                          class="px-6 py-6 bg-gray-900 border-t border-gray-700 space-y-4"
                        >
                          <div>
                            <label
                              for="redirectUrl"
                              class="block text-sm font-medium text-gray-300 mb-1"
                              >{{ t("apps.pos_redirect_url") }}</label
                            >
                            <input
                              id="redirectUrl"
                              v-model="form.redirectUrl"
                              type="url"
                              :placeholder="
                                t('apps.pos_redirect_thanks_placeholder')
                              "
                              :disabled="!canEditAdvancedOptions"
                              class="block w-full px-4 py-3 bg-gray-800 border border-gray-600 rounded-xl text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60 disabled:cursor-not-allowed"
                            />
                          </div>
                          <div>
                            <label
                              for="redirectAutomatically"
                              class="block text-sm font-medium text-gray-300 mb-1"
                              >{{ t("apps.pos_redirect_automatically") }}</label
                            >
                            <div
                              :class="{
                                'pointer-events-none opacity-60':
                                  !canEditAdvancedOptions,
                              }"
                            >
                              <Select
                                id="redirectAutomatically"
                                v-model="form.redirectAutomatically"
                                :options="redirectOptions"
                                :placeholder="
                                  t('apps.pos_redirect_use_store_settings')
                                "
                              />
                            </div>
                          </div>
                        </div>
                      </div>

                      <!-- Notifications -->
                      <div
                        class="border border-gray-700 rounded-xl overflow-hidden"
                      >
                        <button
                          type="button"
                          @click="
                            accordionSections.notifications =
                              !accordionSections.notifications
                          "
                          class="w-full px-6 py-4 flex items-center justify-between text-left bg-gray-800 hover:bg-gray-700 transition-colors"
                        >
                          <span class="font-medium text-white">{{
                            t("apps.pos_notification_callbacks")
                          }}</span>
                          <svg
                            class="h-5 w-5 text-gray-400 transform transition-transform duration-200"
                            :class="{
                              'rotate-180': accordionSections.notifications,
                            }"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M19 9l-7 7-7-7"
                            />
                          </svg>
                        </button>
                        <div
                          v-show="accordionSections.notifications"
                          class="px-6 py-6 bg-gray-900 border-t border-gray-700 space-y-4"
                        >
                          <div>
                            <label
                              for="notificationUrl"
                              class="block text-sm font-medium text-gray-300 mb-1"
                              >{{ t("apps.pos_callback_url") }}</label
                            >
                            <input
                              id="notificationUrl"
                              v-model="form.notificationUrl"
                              type="url"
                              :placeholder="t('apps.pos_callback_placeholder')"
                              :disabled="!canEditAdvancedOptions"
                              class="block w-full px-4 py-3 bg-gray-800 border border-gray-600 rounded-xl text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-60 disabled:cursor-not-allowed"
                            />
                          </div>
                          <div
                            class="bg-red-500/10 border border-red-500/20 p-4 rounded-xl"
                          >
                            <p class="text-sm text-red-400 font-bold mb-2">
                              ⚠️ {{ t("apps.pos_security_warning") }}
                            </p>
                            <p class="text-xs text-red-300">
                              {{ t("apps.pos_callback_security_text") }}
                            </p>
                          </div>
                        </div>
                      </div>

                      <!-- Embeds -->
                      <div
                        class="border border-gray-700 rounded-xl overflow-hidden"
                      >
                        <button
                          type="button"
                          @click="
                            accordionSections.embed = !accordionSections.embed
                          "
                          class="w-full px-6 py-4 flex items-center justify-between text-left bg-gray-800 hover:bg-gray-700 transition-colors"
                        >
                          <span class="font-medium text-white">{{
                            t("apps.pos_embed_codes")
                          }}</span>
                          <svg
                            class="h-5 w-5 text-gray-400 transform transition-transform duration-200"
                            :class="{ 'rotate-180': accordionSections.embed }"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M19 9l-7 7-7-7"
                            />
                          </svg>
                        </button>
                        <div
                          v-show="accordionSections.embed"
                          :class="[
                            'px-6 py-6 bg-gray-900 border-t border-gray-700 space-y-6',
                            !canEditAdvancedOptions &&
                              'select-none pointer-events-none opacity-75',
                          ]"
                        >
                          <div>
                            <p class="text-sm font-medium text-gray-300 mb-2">
                              {{ t("apps.pos_button_embed_code") }}
                            </p>
                            <div
                              class="bg-gray-950 p-4 rounded-xl border border-gray-700 overflow-x-auto"
                            >
                              <pre class="text-xs text-gray-400 font-mono">{{
                                embedFormCode
                              }}</pre>
                            </div>
                          </div>
                          <div>
                            <p class="text-sm font-medium text-gray-300 mb-2">
                              {{ t("apps.pos_iframe_embed_code") }}
                            </p>
                            <div
                              class="bg-gray-950 p-4 rounded-xl border border-gray-700 overflow-x-auto"
                            >
                              <pre class="text-xs text-gray-400 font-mono">{{
                                embedIframeCode
                              }}</pre>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Archive/Unarchive & Delete Buttons -->
                <div
                  class="border-t border-gray-700/50 pt-6 flex flex-wrap gap-3"
                >
                  <button
                    type="button"
                    @click="
                      app?.archived
                        ? handleUnarchive()
                        : canArchiveApp
                          ? handleArchive()
                          : showArchiveUpgrade()
                    "
                    :disabled="saving || deleting || archiving"
                    class="inline-flex items-center px-4 py-2 border rounded-xl text-sm font-medium transition-colors"
                    :class="
                      app?.archived
                        ? 'border-green-600 text-green-400 hover:bg-green-600 hover:text-white'
                        : 'border-amber-600 text-amber-400 hover:bg-amber-600 hover:text-white'
                    "
                  >
                    <svg
                      class="w-4 h-4 mr-2"
                      fill="none"
                      viewBox="0 0 24 24"
                      stroke="currentColor"
                    >
                      <path
                        v-if="app?.archived"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                      />
                      <path
                        v-else
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"
                      />
                    </svg>
                    {{
                      archiving
                        ? app?.archived
                          ? t("stores.unarchiving")
                          : t("stores.archiving")
                        : app?.archived
                          ? t("stores.unarchive_app")
                          : t("stores.archive_app")
                    }}
                  </button>
                  <button
                    type="button"
                    @click="showDeleteModal = true"
                    :disabled="saving || deleting"
                    class="inline-flex items-center px-4 py-2 border border-red-600 rounded-xl text-sm font-medium text-red-400 hover:bg-red-600 hover:text-white transition-colors"
                  >
                    <svg
                      class="w-4 h-4 mr-2"
                      fill="none"
                      viewBox="0 0 24 24"
                      stroke="currentColor"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                      />
                    </svg>
                    {{ t("stores.delete_app") }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </form>
      </div>
    </template>
  </AppShowLayout>

  <UpgradeModal
    :show="showArchiveUpgradeModal"
    :message="t('stores.archive_app_available_in_pro_message')"
    :limits="[]"
    recommended-plan="pro"
    :upgrade-button-text="t('stores.upgrade_to_pro')"
    @close="showArchiveUpgradeModal = false"
  />

  <!-- Delete Confirmation Modal -->
  <DeleteAppModal
    :is-open="showDeleteModal"
    :app-name="editorApp?.name || ''"
    :deleting="deleting"
    :error="deleteError"
    @close="showDeleteModal = false"
    @delete="handleDelete"
  />

  <!-- Product Edit Drawer -->
  <ProductEditDrawer
    :is-open="showProductDrawer"
    :product="currentProduct"
    :currency="form.currency || layoutRef?.store?.default_currency || 'EUR'"
    :store-id="storeId"
    @close="showProductDrawer = false"
    @save="handleProductSave"
  />
</template>

<script setup lang="ts">
import { useEffectiveAccess } from "@/composables/useEffectiveAccess";
import { buildPosEmbedForm } from "@/utils/posEmbed";
import { asApiError } from "../../utils/apiError";
import { ref, computed, watch, watchEffect, inject, onMounted } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useI18n } from "vue-i18n";
import { router as inertiaRouter } from "@inertiajs/vue3";
import type { Store } from '../../store/stores';
import { useAppsStore } from "../../store/apps";
import { useFlashStore } from "../../store/flash";
import ProductEditDrawer from "../../components/stores/ProductEditDrawer.vue";
import PointOfSaleProductsEditor from "../../components/stores/PointOfSaleProductsEditor.vue";
import type { AppRef, PosProduct } from "../../types/btcpayApps";
import AppNavLink from "../../components/layout/AppNavLink.vue";
import AppShowLayout from "../../components/stores/AppShowLayout.vue";
import Select from "../../components/ui/Select.vue";
import AppShowHeader from "../../components/stores/AppShowHeader.vue";
import DeleteAppModal from "../../components/stores/DeleteAppModal.vue";
import UpgradeModal from "../../components/stores/UpgradeModal.vue";
import ProPlanBadge from "../../components/stores/ProPlanBadge.vue";
import { currencies } from "../../data/currencies";
import { useBtcPayUrl } from "../../composables/useBtcPayUrl";
import { limitPosButtonText, POS_BUTTON_TEXT_MAX_LENGTH } from "../../utils/posButtonText";
import { canEditPosConfig, capturePosCategories, capturePosSettings, hasPosConfigReadErrors, preserveUnchangedPosSettings, readPosProducts, serializePosCategories, type PosCategorySnapshots, type PosSettingsSnapshot } from "../../utils/posEditorConfig";

const { t } = useI18n();
const { btcPayUrl, load: loadBtcpayConfig } = useBtcPayUrl();

onMounted(() => {
  void loadBtcpayConfig();
});
const flashStore = useFlashStore();
const isInertia = inject<boolean>("inertia", false);
const route = !isInertia ? useRoute() : null;
const vueRouter = !isInertia ? useRouter() : null;
const appsStore = useAppsStore();

const props = defineProps<{ store?: Store; app?: AppRef }>();

const { hasFeature } = useEffectiveAccess();
const canArchiveApp = computed(() => hasFeature("app_archiving"));
const canEditAdvancedOptions = computed(() => hasFeature("advanced_pos"));
const storeId = computed(
  () => (props.store?.id ?? route?.params?.id ?? "") as string,
);
const appId = computed(
  () => (props.app?.id ?? route?.params?.appId ?? "") as string,
);
const layoutRef = ref<InstanceType<typeof AppShowLayout> | null>(null);
const editorApp = computed(() => props.app ?? layoutRef.value?.app);
const editorStore = computed(() => props.store ?? layoutRef.value?.store);
const saveReadFailed = ref(false);
const configIsEditable = computed(() => !saveReadFailed.value && canEditPosConfig(editorApp.value));
const saving = ref(false);
const error = ref("");
const success = ref("");

const customerDataOptions = computed(() => [
  { label: t("apps.pos_customer_data_none"), value: "" },
  { label: t("apps.pos_customer_data_email"), value: "email" },
  { label: t("apps.pos_customer_data_name"), value: "name" },
  { label: t("apps.pos_customer_data_both"), value: "email_name" },
]);

const redirectOptions = computed(() => [
  { label: t("apps.pos_redirect_use_store_settings"), value: "" },
  { label: t("common.yes"), value: "true" },
  { label: t("common.no"), value: "false" },
]);

const showDeleteModal = ref(false);
const showArchiveUpgradeModal = ref(false);
const deleteError = ref("");
const deleting = ref(false);
const archiving = ref(false);
const showAdvancedSettings = ref(false);

// Products editor state
const products = ref<PosProduct[]>([]);
const showProductDrawer = ref(false);
const editingProductIndex = ref<number | null>(null);

const form = ref({
  appName: "",
  title: "",
  description: "",
  defaultView: "Light",
  currency: "",
  showItems: false,
  showCustomAmount: false,
  showDiscount: false,
  showSearch: false,
  showCategories: false,
  enableTips: false,
  tipsMessage: "Do you want to leave a tip?" as string | null,
  defaultTaxRate: 0,
  tipTaxRate: null as number | null,
  taxIncludedInPrice: false,
  requestCustomerData: "",
  fixedAmountPayButtonText: "Buy for {0}",
  customAmountPayButtonText: "Pay",
  htmlLang: "",
  htmlMetaTags: "",
  redirectUrl: "",
  redirectAutomatically: "",
  notificationUrl: "",
});

let loadedSettings: PosSettingsSnapshot | null = null;
let loadedCategories: PosCategorySnapshots = new Map();
let settingsGeneration = 0;

const accordionSections = ref({
  htmlHeaders: false,
  redirects: false,
  notifications: false,
  embed: false,
});

const showProUpgradeNotice = ref(false);

// Computed property to determine if products editor should be shown
const shouldShowProductsEditor = computed(() => {
  if (
    form.value.defaultView === "Static" ||
    form.value.defaultView === "Cart" ||
    form.value.defaultView === "Print"
  ) {
    return true;
  }
  if (form.value.defaultView === "Light" && form.value.showItems) {
    return true;
  }
  return false;
});

// Computed property for BTCPay app URL
const btcpayAppUrl = computed(() => {
  const app = editorApp.value;
  if (!app) return "";
  const baseUrl =
    btcPayUrl.value || (import.meta.env.VITE_BTCPAY_BASE_URL as string) || "";
  let id =
    app.btcpay_app_id ||
    (app.config && app.config.id) ||
    (app.config && app.config.appId);

  if (!id && app.btcpay_app_url) {
    const urlParts = app.btcpay_app_url.split("/");
    id = urlParts[urlParts.length - 1] || urlParts[urlParts.length - 2];
  }

  if (!id) return "";
  return `${baseUrl}/apps/${id}/pos`;
});

const embedFormCode = computed(() =>
  buildPosEmbedForm(btcpayAppUrl.value, t("apps.pos_embed_buy_button_example")),
);

const embedIframeCode = computed(() => {
  if (!btcpayAppUrl.value) return "";
  return `<iframe src='${btcpayAppUrl.value}' style='max-width: 100%; border: 0;'></iframe>`;
});

// Helper function to generate product ID
function generateProductId(title: string): string {
  if (!title) return "";
  return title
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

function addProduct() {
  editingProductIndex.value = null;
  showProductDrawer.value = true;
}

function editProduct(index: number) {
  editingProductIndex.value = index;
  showProductDrawer.value = true;
}

/** Retain private category identity when the product drawer changes an existing item ID. */
function handleProductSave(product: PosProduct) {
  if (editingProductIndex.value !== null) {
    const previousId = products.value[editingProductIndex.value]?.id;
    const categories = previousId !== undefined ? loadedCategories.get(previousId) : undefined;
    if (previousId !== undefined && categories && previousId !== product.id) {
      loadedCategories.delete(previousId);
      loadedCategories.set(product.id, categories);
    }
    products.value[editingProductIndex.value] = product;
  } else {
    loadedCategories.delete(product.id);
    products.value.push(product);
  }
  editingProductIndex.value = null;
}

const currentProduct = computed(() => {
  if (
    editingProductIndex.value !== null &&
    products.value[editingProductIndex.value]
  ) {
    return products.value[editingProductIndex.value];
  }
  return null;
});

function parseOptionalTaxRate(value: unknown): number | null {
  if (value === null || value === undefined || value === "") {
    return null;
  }
  const parsed = parseFloat(String(value));
  return Number.isNaN(parsed) ? null : parsed;
}

function onTipTaxRateInput(event: Event) {
  const raw = (event.target as HTMLInputElement).value;
  form.value.tipTaxRate = raw === "" ? null : parseOptionalTaxRate(raw);
}

// Helper function to parse boolean values from BTCPay API response
// BTCPay might return booleans, strings ("true"/"false"), numbers (1/0), or null/undefined
function parseBoolean(value: unknown, defaultValue: boolean = false): boolean {
  if (value === null || value === undefined) {
    return defaultValue;
  }
  if (typeof value === "boolean") {
    return value;
  }
  if (typeof value === "string") {
    const lower = value.toLowerCase().trim();
    return lower === "true" || lower === "1" || lower === "yes";
  }
  if (typeof value === "number") {
    return value !== 0;
  }
  return Boolean(value);
}

/** Hydrate the current complete detail response without guessing settings after an unsuccessful read. */
async function loadApp(clearErrors: boolean = true) {
  const app = editorApp.value;
  const store = editorStore.value;

  if (!app || !store || !configIsEditable.value) return;

  const hadSuccess = success.value;
  // Don't clear errors if we're reloading after successful submit
  if (clearErrors && !hadSuccess && !isReloadingAfterSubmit.value) {
    error.value = "";
  }
  // Don't reload form if we have success message (prevents overwriting with stale data)
  if (hadSuccess && !isReloadingAfterSubmit.value) {
    return;
  }

  // IMPORTANT: If we're reloading after successful submit, don't load form values from BTCPay
  // because they might be stale (cached) and would overwrite the values we just saved
  // Only update app name, and let the caller restore the saved form values
  const skipFormLoad = isReloadingAfterSubmit.value && success.value;

  form.value.appName = app.name || "";

  // Only load form values if we're not reloading after successful save
  if (!skipFormLoad && app.config) {
    settingsGeneration++;
    const config = app.config;
    form.value.title = config.title || "";
    form.value.description = config.description || "";
    // Ensure defaultView is always 'Light' for new apps or if not set
    const savedDefaultView = config.defaultView;
    if (
      savedDefaultView &&
      ["Light", "Static", "Cart", "Print"].includes(savedDefaultView)
    ) {
      form.value.defaultView = savedDefaultView;
    } else {
      // If no valid defaultView, use 'Light' as default
      form.value.defaultView = "Light";
    }
    form.value.currency = config.currency || store?.default_currency || "EUR";
    // Parse boolean values correctly - BTCPay might return strings or booleans
    form.value.showItems = parseBoolean(config.showItems, false);
    form.value.showCustomAmount = parseBoolean(config.showCustomAmount, false);
    form.value.showDiscount = parseBoolean(config.showDiscount, false);
    form.value.showSearch = parseBoolean(config.showSearch, true);
    form.value.showCategories = parseBoolean(config.showCategories, true);
    form.value.enableTips = parseBoolean(config.enableTips, false);
    const tipText = Object.prototype.hasOwnProperty.call(config, "tipText") ? config.tipText : config.tipsMessage;
    form.value.tipsMessage = typeof tipText === "string" || tipText === null
      ? tipText
      : "Do you want to leave a tip?";
    form.value.defaultTaxRate = config.defaultTaxRate
      ? parseFloat(String(config.defaultTaxRate))
      : 0;
    form.value.tipTaxRate = parseOptionalTaxRate(config.tipTaxRate);
    form.value.taxIncludedInPrice = parseBoolean(
      config.taxIncludedInPrice,
      false,
    );
    form.value.requestCustomerData = config.requestCustomerData || "";
    form.value.fixedAmountPayButtonText =
      limitPosButtonText(config.fixedAmountPayButtonText ?? "Buy for {0}");
    form.value.customAmountPayButtonText =
      limitPosButtonText(config.customAmountPayButtonText ?? "Pay");
    form.value.htmlLang = config.htmlLang || "";
    form.value.htmlMetaTags = config.htmlMetaTags || "";
    form.value.redirectUrl = config.redirectUrl || "";
    form.value.redirectAutomatically =
      config.redirectAutomatically !== undefined
        ? String(config.redirectAutomatically)
        : "";
    form.value.notificationUrl = config.notificationUrl || "";

    const templateArray = readPosProducts(config);

    if (templateArray && templateArray.length > 0) {
      products.value = templateArray.map((p) => {
        let inventory: number | null = null;
        if (
          p.inventory !== null &&
          p.inventory !== undefined &&
          p.inventory !== ""
        ) {
          const invNum = Number(p.inventory);
          if (!isNaN(invNum) && invNum >= 0) {
            inventory = invNum;
          }
        }

        return {
          ...p,
          id: p.id || "",
          title: p.title || "",
          priceType: p.priceType || "Fixed",
          price: p.price ? parseFloat(String(p.price)) : 0,
          taxRate:
            p.taxRate !== null && p.taxRate !== undefined && p.taxRate !== ""
              ? parseFloat(String(p.taxRate))
              : null,
          image: p.image || "",
          description: p.description || "",
          categories: p.categories
            ? Array.isArray(p.categories)
              ? p.categories.join(", ")
              : String(p.categories)
            : null,
          inventory: inventory,
          buyButtonText: p.buyButtonText || null,
          disabled: p.disabled !== undefined ? p.disabled : false,
        };
      });
    } else {
      products.value = [];
    }
    loadedCategories = capturePosCategories(products.value, templateArray ?? []);
    loadedSettings = capturePosSettings(config, form.value);
  } else {
    form.value.currency = store?.default_currency || "EUR";
    products.value = [];
  }
}

const isReloadingAfterSubmit = ref(false);

// Track current app ID to detect when switching between apps
const currentAppId = ref<string | null>(null);

watch(
  editorApp,
  (newApp) => {
    if (!canEditPosConfig(newApp)) {
      loadedSettings = null;
      loadedCategories = new Map();
      settingsGeneration++;
    }
    // Switch apps or recover an incomplete read; confirmed same-app replacements retain the saved draft.
    const recoveringRead = canEditPosConfig(newApp) && (!loadedSettings || saveReadFailed.value);
    if (newApp && (newApp.id !== currentAppId.value || recoveringRead)) {
      loadedSettings = null;
      loadedCategories = new Map();
      currentAppId.value = newApp.id;
      if (canEditPosConfig(newApp)) saveReadFailed.value = false;
      success.value = ""; // Clear success when switching apps
      isReloadingAfterSubmit.value = false; // Reset reloading flag
      loadApp();
      return;
    }

    // Normal reload logic
    if (isReloadingAfterSubmit.value) return;
    if (success.value) return;
    loadApp();
  },
  { immediate: true, deep: true },
);

// Clear error when success is set
watch(success, (newSuccess) => {
  if (newSuccess) {
    error.value = "";
  }
});

// Prevent error from showing if we have success message
watch(
  error,
  (newError) => {
    if (newError && success.value) {
      // Clear error immediately if success is set
      error.value = "";
    }
  },
  { immediate: true },
);

// Additional safeguard: clear error if success is set
watchEffect(() => {
  if (success.value && error.value) {
    error.value = "";
  }
});

/** Save a complete catalog and retain a failed read guard if the response cannot confirm current settings. */
async function handleSubmit() {
  const app = editorApp.value;
  if (!app || !configIsEditable.value) return;
  const submittedStoreId = storeId.value;
  const submittedAppId = appId.value;
  const submittedGeneration = settingsGeneration;
  /** Prevent an obsolete save response from changing replacement app settings or their read guard. */
  const isCurrentSubmission = () => submittedGeneration === settingsGeneration && editorApp.value === app
    && storeId.value === submittedStoreId && appId.value === submittedAppId;

  saving.value = true;
  error.value = "";
  success.value = "";

  try {
    const template = products.value
      .filter((p) => p.title)
      .map((p) => {
        // Typed PosProduct: inventory is number | null already.
        let inventory: number | null = null;
        if (p.inventory !== null && p.inventory !== undefined) {
          const invNum = Number(p.inventory);
          if (!isNaN(invNum) && invNum >= 0) inventory = invNum;
        }

        return {
          ...p,
          id: p.id || generateProductId(p.title),
          title: p.title,
          disabled: p.disabled || false,
          description: p.description || null,
          categories: serializePosCategories(p, loadedCategories),
          image: p.image || null,
          priceType: p.priceType || "Fixed",
          price:
            p.priceType !== "Free" && p.priceType !== "Topup"
              ? String(p.price || 0)
              : null,
          buyButtonText: p.buyButtonText || null,
          inventory: inventory,
          taxRate:
            p.taxRate !== null && p.taxRate !== undefined
              ? String(p.taxRate)
              : null,
        };
      });

    const config: Record<string, unknown> = {
      appName: form.value.appName,
      title: form.value.title,
      defaultView: form.value.defaultView, // This should be 'Light', 'Static', 'Cart', or 'Print'
      currency: form.value.currency,
      showItems: form.value.showItems,
      showCustomAmount: form.value.showCustomAmount,
      showDiscount: form.value.showDiscount,
      showSearch: form.value.showSearch,
      showCategories: form.value.showCategories,
      enableTips: form.value.enableTips,
      tipsMessage: form.value.tipsMessage,
      defaultTaxRate: String(form.value.defaultTaxRate),
      tipTaxRate:
        form.value.tipTaxRate !== null && form.value.tipTaxRate !== undefined
          ? String(form.value.tipTaxRate)
          : null,
      taxIncludedInPrice: form.value.taxIncludedInPrice,
      requestCustomerData: form.value.requestCustomerData || null,
      fixedAmountPayButtonText: form.value.fixedAmountPayButtonText,
      customAmountPayButtonText: form.value.customAmountPayButtonText,
      htmlLang: form.value.htmlLang || null,
      htmlMetaTags: form.value.htmlMetaTags || null,
      redirectUrl: form.value.redirectUrl || null,
      redirectAutomatically: form.value.redirectAutomatically
        ? form.value.redirectAutomatically === "true"
          ? true
          : form.value.redirectAutomatically === "false"
            ? false
            : null
        : null,
      notificationUrl: form.value.notificationUrl || null,
    };

    // Free tier: do not send advanced options so we don't overwrite them
    if (!canEditAdvancedOptions.value) {
      delete config.htmlLang;
      delete config.htmlMetaTags;
      delete config.redirectUrl;
      delete config.redirectAutomatically;
      delete config.notificationUrl;
    }

    if (
      form.value.defaultView === "Static" ||
      form.value.defaultView === "Cart"
    ) {
      config.description = form.value.description || null;
    }

    preserveUnchangedPosSettings(config, form.value, loadedSettings);

    // A complete read makes an empty catalog authoritative even when Light item selection is hidden.
    config.template = template;

    const submittedForm = Object.freeze({ ...form.value });
    const submittedProducts = products.value.map(product => ({ id: product.id, categories: product.categories }));
    const updatedApp = await appsStore.updateApp(submittedStoreId, submittedAppId, {
      name: form.value.appName,
      config,
    });
    if (!isCurrentSubmission()) return;
    if (hasPosConfigReadErrors(updatedApp)) {
      loadedSettings = null;
      loadedCategories = new Map();
      saveReadFailed.value = true;
      return;
    }
    loadedSettings = capturePosSettings(config, submittedForm, updatedApp?.config);
    loadedCategories = capturePosCategories(submittedProducts, template);

    // Set success and clear error immediately; show flash toast
    success.value = "Settings saved successfully";
    error.value = "";
    flashStore.success(t("settings.settings_updated"));
    isReloadingAfterSubmit.value = true;

    try {
      // Reload app data after a short delay
      await new Promise((resolve) => setTimeout(resolve, 500));
      if (layoutRef.value) {
        try {
          await layoutRef.value?.loadApp();
        } catch (reloadError) {
          // Silently ignore errors during reload after successful save
          console.warn("Error reloading app after save:", reloadError);
        }
      }
      await new Promise((resolve) => setTimeout(resolve, 0));

      // Manually refresh form data from updated app
      // Only reload if we still have success (wasn't cleared by error)
      // IMPORTANT: Save all form values AND products before reload to prevent overwriting with stale data
      const savedFormValues = {
        defaultView: form.value.defaultView,
        showItems: form.value.showItems,
        showCustomAmount: form.value.showCustomAmount,
        showDiscount: form.value.showDiscount,
        showSearch: form.value.showSearch,
        showCategories: form.value.showCategories,
        enableTips: form.value.enableTips,
        tipsMessage: form.value.tipsMessage,
        defaultTaxRate: form.value.defaultTaxRate,
        tipTaxRate: form.value.tipTaxRate,
        taxIncludedInPrice: form.value.taxIncludedInPrice,
        requestCustomerData: form.value.requestCustomerData,
        fixedAmountPayButtonText: form.value.fixedAmountPayButtonText,
        customAmountPayButtonText: form.value.customAmountPayButtonText,
        currency: form.value.currency,
        title: form.value.title,
        description: form.value.description,
        htmlLang: form.value.htmlLang,
        htmlMetaTags: form.value.htmlMetaTags,
        redirectUrl: form.value.redirectUrl,
        redirectAutomatically: form.value.redirectAutomatically,
        notificationUrl: form.value.notificationUrl,
      };

      // Also save products array (deep copy to prevent reference issues)
      const savedProducts = JSON.parse(JSON.stringify(products.value));

      if (success.value) {
        // Reload app data (but don't load form values - loadApp will skip form loading)
        await loadApp(false);
        // Restore ALL form values we just saved
        // This is necessary because BTCPay API might return stale/cached data
        Object.assign(form.value, savedFormValues);
        // Restore products array
        products.value = savedProducts;
      }
    } finally {
      isReloadingAfterSubmit.value = false;
      // Ensure error is cleared and success is maintained after successful save
      if (success.value) {
        error.value = "";
        // Keep success message visible
        success.value = "Settings saved successfully";
      }
    }
  } catch (rawError) {
    if (!isCurrentSubmission()) return;
    const err = asApiError(rawError);
    // Only set error if we don't have success
    if (!success.value) {
      const msg = err.response?.data?.message || t("settings.failed_to_update");
      error.value = msg;
      flashStore.error(msg);
      success.value = "";
    }
  } finally {
    saving.value = false;
    // Always clear error if we have success message
    if (success.value) {
      error.value = "";
    }
  }
}

function showArchiveUpgrade() {
  showArchiveUpgradeModal.value = true;
}

async function handleArchive() {
  archiving.value = true;
  error.value = "";

  try {
    await appsStore.archiveApp(storeId.value, appId.value);
    flashStore.success(t("stores.app_archived"));
    if (isInertia) {
      inertiaRouter.visit(`/stores/${storeId.value}`);
    } else {
      vueRouter!.push({ name: "stores-show", params: { id: storeId.value } });
    }
  } catch (rawError) {
    const err = asApiError(rawError);
    const msg = err.response?.data?.message || "Failed to archive app";
    error.value = msg;
    flashStore.error(msg);
  } finally {
    archiving.value = false;
  }
}

async function handleUnarchive() {
  archiving.value = true;
  error.value = "";

  try {
    const updatedApp = await appsStore.unarchiveApp(storeId.value, appId.value);
    flashStore.success(t("stores.app_unarchived"));
    // Update layout's app ref so UI reflects change immediately
    // (the exposed `app` is a ref proxy - assignment writes through)
    if (updatedApp && layoutRef.value) {
      layoutRef.value.app = updatedApp;
    }
  } catch (rawError) {
    const err = asApiError(rawError);
    const msg = err.response?.data?.message || "Failed to unarchive app";
    error.value = msg;
    flashStore.error(msg);
  } finally {
    archiving.value = false;
  }
}

async function handleDelete() {
  const app = editorApp.value;
  if (!app) return;

  deleting.value = true;
  deleteError.value = "";

  try {
    await appsStore.deleteApp(storeId.value, appId.value);
    if (isInertia) {
      inertiaRouter.visit(`/stores/${storeId.value}`);
    } else {
      vueRouter!.push({ name: "stores-show", params: { id: storeId.value } });
    }
  } catch (rawError) {
    const err = asApiError(rawError);
    const msg = err.response?.data?.message || "Failed to delete app";
    deleteError.value = msg;
    flashStore.error(msg);
  } finally {
    deleting.value = false;
  }
}
</script>
