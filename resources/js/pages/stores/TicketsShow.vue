<template>
  <AppShowLayout ref="layoutRef" :store="store" :app="app">
    <template #toolbar="{ app, store }">
      <div class="border-b border-gray-800 bg-gray-900/80 backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 lg:py-6">
          <div
            class="flex flex-col md:flex-row md:items-center justify-between gap-4"
          >
            <div class="flex items-center">
              <button
                @click="goBack"
                class="mr-4 text-gray-400 hover:text-white transition-colors"
              >
                <svg
                  class="h-6 w-6"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M10 19l-7-7m0 0l7-7m-7 7h18"
                  />
                </svg>
              </button>
              <div>
                <h1 class="text-2xl font-bold text-white mb-1">
                  {{ app.name || t("tickets.title") }}
                </h1>
                <p class="text-sm text-gray-400">
                  {{ t("tickets.subtitle") }}
                  <span class="text-indigo-400">{{ store.name }}</span>
                  <span
                    v-if="eventLimit != null"
                    class="ml-2 text-gray-500 bg-gray-800 px-2 py-0.5 rounded-full text-xs"
                    >{{ events.length }} / {{ eventLimit }}
                    {{ t("tickets.events") }}</span
                  >
                  <span
                    v-else-if="events.length > 0"
                    class="ml-2 text-gray-500 bg-gray-800 px-2 py-0.5 rounded-full text-xs"
                    >∞</span
                  >
                </p>
              </div>
            </div>

            <div class="flex items-center gap-3">
              <button
                type="button"
                @click="onCreateEventClick"
                :disabled="orderLocked"
                class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-xl text-white bg-indigo-600 hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 shadow-lg shadow-indigo-600/20 transition-all hover:scale-105"
              >
                <svg
                  class="-ml-1 mr-2 h-5 w-5"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M12 4v16m8-8H4"
                  />
                </svg>
                {{ t("tickets.create_event") }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </template>
    <template #default>
      <!-- Content -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
        <!-- ────── Create / Edit Event Form ────── -->
        <div
          ref="eventFormRef"
          v-if="showCreateForm"
          class="bg-gray-800 shadow-xl rounded-2xl border border-gray-700"
        >
          <div class="p-6 sm:p-8">
            <div class="flex items-center justify-between mb-6">
              <h2 class="text-lg font-semibold text-white">
                {{
                  editingEvent
                    ? t("tickets.edit_event")
                    : t("tickets.new_event")
                }}
              </h2>
              <button
                @click="cancelForm"
                class="text-gray-400 hover:text-white transition-colors"
              >
                <svg
                  class="w-5 h-5"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M6 18L18 6M6 6l12 12"
                  />
                </svg>
              </button>
            </div>

            <form @submit.prevent="handleSubmitEvent" class="space-y-6">
              <!-- Title & Event Type -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">
                    {{ t("tickets.event_title") }}
                    <span class="text-red-400">*</span>
                  </label>
                  <input
                    v-model="eventForm.title"
                    type="text"
                    required
                    class="input-field"
                    :placeholder="t('tickets.event_title_placeholder')"
                  />
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.event_type")
                  }}</label>
                  <div class="flex gap-3">
                    <button
                      type="button"
                      @click="changeEventKind('Physical')"
                      :disabled="submitting"
                      :class="[
                        'flex-1 px-4 py-3 rounded-xl border-2 text-sm font-medium transition-all',
                        eventForm.eventType === 'Physical'
                          ? 'border-indigo-500 bg-indigo-500/10 text-white'
                          : 'border-gray-600 bg-gray-900 text-gray-400 hover:border-gray-500',
                      ]"
                    >
                      {{ t("tickets.physical") }}
                    </button>
                    <button
                      type="button"
                      @click="changeEventKind('Virtual')"
                      :disabled="submitting"
                      :class="[
                        'flex-1 px-4 py-3 rounded-xl border-2 text-sm font-medium transition-all',
                        eventForm.eventType === 'Virtual'
                          ? 'border-indigo-500 bg-indigo-500/10 text-white'
                          : 'border-gray-600 bg-gray-900 text-gray-400 hover:border-gray-500',
                      ]"
                    >
                      {{ t("tickets.virtual") }}
                    </button>
                  </div>
                </div>
              </div>

              <!-- Description & Event Image -->
              <div
                class="grid grid-cols-1 md:grid-cols-[1fr,auto] gap-6 md:items-start"
              >
                <div class="min-w-0">
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.description")
                  }}</label>
                  <RichTextEditor
                    v-model="eventForm.description"
                    :placeholder="t('tickets.description_placeholder')"
                  />
                  <p class="mt-1 text-xs text-gray-500">
                    {{ t("tickets.description_rich_hint") }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.event_image")
                  }}</label>
                  <div class="flex flex-col items-center gap-3">
                    <!-- Preview -->
                    <div
                      v-if="eventForm.eventLogoUrl || imagePreview"
                      class="relative group"
                    >
                      <div
                        class="w-32 h-32 rounded-xl bg-gray-700 flex items-center justify-center overflow-hidden border border-gray-600"
                      >
                        <img
                          :src="imagePreview || eventForm.eventLogoUrl || ''"
                          :alt="t('tickets.event_image')"
                          class="w-full h-full object-cover"
                          @error="imagePreview = null"
                        />
                      </div>
                      <button
                        type="button"
                        @click="clearEventImage"
                        :disabled="submitting"
                        class="absolute -top-2 -right-2 bg-red-500 text-white rounded-full p-1 shadow-lg hover:bg-red-600 transition-colors"
                        :title="t('common.delete')"
                      >
                        <svg
                          class="h-3.5 w-3.5"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M6 18L18 6M6 6l12 12"
                          />
                        </svg>
                      </button>
                    </div>
                    <div
                      v-else
                      class="w-32 h-32 rounded-xl bg-gray-700/50 flex items-center justify-center border-2 border-dashed border-gray-600 text-gray-500"
                    >
                      <svg
                        class="w-8 h-8"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"
                        />
                      </svg>
                    </div>
                    <p class="text-xs text-gray-400 text-center">{{ t("tickets.image_requirements") }}</p>
                    <!-- Upload -->
                    <div class="w-32">
                      <input
                        ref="eventImageInput"
                        type="file"
                        accept="image/jpeg,image/png,image/gif,image/webp"
                        class="hidden"
                        @change="onEventImageChange"
                      />
                      <button
                        type="button"
                        @click="eventImageInput?.click()"
                        :disabled="uploadingImage || submitting"
                        class="w-full px-3 py-1.5 text-xs font-medium rounded-lg text-gray-300 bg-gray-700 border border-gray-600 hover:bg-gray-600 hover:text-white disabled:opacity-50 transition-colors"
                      >
                        <svg
                          v-if="uploadingImage"
                          class="animate-spin inline-block w-3 h-3 mr-1"
                          xmlns="http://www.w3.org/2000/svg"
                          fill="none"
                          viewBox="0 0 24 24"
                        >
                          <circle
                            class="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            stroke-width="4"
                          ></circle>
                          <path
                            class="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                          ></path>
                        </svg>
                        {{
                          uploadingImage
                            ? t("tickets.uploading")
                            : t("tickets.upload_image")
                        }}
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Location & Currency -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.location")
                  }}</label>
                  <input
                    v-model="eventForm.location"
                    type="text"
                    class="input-field"
                    :placeholder="t('tickets.location_placeholder')"
                  />
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.currency")
                  }}</label>
                  <input
                    v-model="eventForm.currency"
                    type="text"
                    maxlength="10"
                    class="input-field"
                    placeholder="EUR"
                  />
                  <p class="mt-1 text-xs text-gray-500">
                    {{ t("tickets.currency_hint") }}
                  </p>
                </div>
              </div>

              <div v-if="eventForm.eventType === 'Physical'" class="space-y-2">
                <label for="ticket-event-time-zone" class="block text-sm font-medium text-gray-300">{{ t('tickets.event_time_zone') }} <span class="text-red-400">*</span></label>
                <select id="ticket-event-time-zone" :value="eventForm.timeZone" :disabled="loadingTimeZones || submitting"
                  required class="input-field disabled:opacity-50" :aria-invalid="!!timeFieldErrors.timeZone"
                  aria-describedby="ticket-event-time-hint ticket-event-zone-error" @change="changeEventTimeZone(($event.target as HTMLSelectElement).value)">
                  <option value="">{{ t('tickets.event_time_zone_choose') }}</option>
                  <option v-if="eventForm.timeZone && !eventTimeZones.includes(eventForm.timeZone)" :value="eventForm.timeZone">{{ eventForm.timeZone }}</option>
                  <option v-for="zone in eventTimeZones" :key="zone" :value="zone">{{ zone }}</option>
                </select>
                <p id="ticket-event-time-hint" class="text-sm text-gray-400">{{ eventForm.timeZone ? t('tickets.event_time_zone_hint', { zone: eventForm.timeZone }) : t('tickets.event_time_zone_missing') }}</p>
                <p class="text-xs text-gray-400">{{ t('tickets.event_time_zone_change_hint') }}</p>
                <p v-if="timeFieldErrors.timeZone" id="ticket-event-zone-error" class="text-sm text-red-300" role="alert">{{ timeFieldErrors.timeZone }}</p>
                <p v-if="loadingTimeZones" role="status" class="text-sm text-gray-400">{{ t('common.loading') }}</p>
                <div v-if="timeZonesError" role="alert" class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-200">
                  <p>{{ t(timeZonesError === 'upgrade' ? 'tickets.event_time_zone_upgrade' : 'tickets.event_time_zone_load_error') }}</p>
                  <button type="button" class="mt-2 min-h-11 rounded-lg border border-amber-500/40 px-3 py-2 underline focus-visible:ring-2 focus-visible:ring-amber-300" @click="loadEventTimeZones(true)">{{ t('tickets.event_time_zone_retry') }}</button>
                </div>
              </div>
              <p v-else class="text-sm text-gray-400">{{ t('tickets.event_time_virtual_hint', { zone: browserTimeZone }) }}</p>

              <!-- Start Date & End Date -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1"
                    >{{ t("tickets.start_date") }}
                    <span class="text-red-400">*</span></label
                  >
                  <input
                    v-if="eventForm.eventType === 'Physical'"
                    id="ticket-event-start-local"
                    :disabled="submitting"
                    v-model="eventForm.startDate"
                    type="datetime-local"
                    step="60"
                    required
                    class="input-field [color-scheme:dark]"
                    :aria-label="t('tickets.start_date')"
                    :aria-invalid="!!timeFieldErrors.startLocal"
                    :aria-describedby="timeFieldErrors.startLocal ? 'ticket-event-time-hint ticket-event-start-error' : 'ticket-event-time-hint'"
                    @input="markEventTimeInput('startLocal')"
                  />
                  <DatePicker
                    v-else
                    v-model="eventForm.startDate"
                    type="datetime"
                    :placeholder="t('tickets.start_date')"
                    min-date="today"
                  />
                  <p v-if="timeFieldErrors.startLocal" id="ticket-event-start-error" class="mt-2 text-sm text-red-300" role="alert">{{ timeFieldErrors.startLocal }}</p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.end_date")
                  }}</label>
                  <input
                    v-if="eventForm.eventType === 'Physical'"
                    id="ticket-event-end-local"
                    :disabled="submitting"
                    v-model="eventForm.endDate"
                    type="datetime-local"
                    step="60"
                    class="input-field [color-scheme:dark]"
                    :aria-label="t('tickets.end_date')"
                    :aria-invalid="!!timeFieldErrors.endLocal"
                    :aria-describedby="timeFieldErrors.endLocal ? 'ticket-event-time-hint ticket-event-end-error' : 'ticket-event-time-hint'"
                    @input="markEventTimeInput('endLocal')"
                  />
                  <DatePicker
                    v-else
                    v-model="eventForm.endDate"
                    type="datetime"
                    :placeholder="t('tickets.end_date')"
                    min-date="today"
                  />
                  <p v-if="timeFieldErrors.endLocal" id="ticket-event-end-error" class="mt-2 text-sm text-red-300" role="alert">{{ timeFieldErrors.endLocal }}</p>
                </div>
              </div>

              <!-- Capacity -->
              <div
                class="bg-gray-900/50 rounded-xl p-5 border border-gray-700/50"
              >
                <div class="flex items-center justify-between mb-3">
                  <label class="text-sm font-medium text-gray-300">{{
                    t("tickets.maximum_capacity")
                  }}</label>
                  <button
                    type="button"
                    @click="
                      eventForm.hasMaximumCapacity =
                        !eventForm.hasMaximumCapacity
                    "
                    :class="[
                      'relative inline-flex h-6 w-11 items-center rounded-full transition-colors',
                      eventForm.hasMaximumCapacity
                        ? 'bg-indigo-600'
                        : 'bg-gray-600',
                    ]"
                  >
                    <span
                      :class="[
                        'inline-block h-4 w-4 transform rounded-full bg-white transition-transform',
                        eventForm.hasMaximumCapacity
                          ? 'translate-x-6'
                          : 'translate-x-1',
                      ]"
                    />
                  </button>
                </div>
                <div v-if="eventForm.hasMaximumCapacity">
                  <input
                    v-model.number="eventForm.maximumEventCapacity"
                    type="number"
                    min="1"
                    required
                    class="input-field"
                    :placeholder="t('tickets.capacity_placeholder')"
                  />
                </div>
              </div>

              <!-- Raffle bundle (BTCPay Raffle plugin) -->
              <div
                v-if="raffleBundleAvailable"
                class="bg-gray-900/50 rounded-xl p-5 border border-gray-700/50 space-y-3"
              >
                <div>
                  <label class="text-sm font-medium text-gray-300">{{
                    t("tickets.raffle_bundle_title")
                  }}</label>
                  <p class="mt-1 text-xs text-gray-500">
                    {{ t("tickets.raffle_bundle_hint") }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.raffle_bundle_per_admission")
                  }}</label>
                  <input
                    v-model.number="eventForm.bundledRaffleTicketsPerAdmission"
                    type="number"
                    min="0"
                    max="20"
                    class="input-field max-w-xs"
                  />
                </div>
                <div v-if="eventForm.bundledRaffleTicketsPerAdmission > 0">
                  <label class="block text-sm font-medium text-gray-300 mb-1">{{
                    t("tickets.raffle_bundle_select")
                  }}</label>
                  <select
                    v-model="eventForm.bundledRaffleId"
                    class="input-field"
                    required
                  >
                    <option value="">
                      {{ t("tickets.raffle_bundle_select_placeholder") }}
                    </option>
                    <option v-for="r in openRaffles" :key="r.id" :value="r.id">
                      {{ r.name }}
                    </option>
                  </select>
                  <p
                    v-if="openRaffles.length === 0"
                    class="mt-1 text-xs text-amber-400"
                  >
                    {{ t("tickets.raffle_bundle_no_open") }}
                  </p>
                </div>
              </div>

              <!-- Redirect URL -->
              <div>
                <label class="block text-sm font-medium text-gray-300 mb-1">{{
                  t("tickets.redirect_url")
                }}</label>
                <input
                  v-model="eventForm.redirectUrl"
                  type="url"
                  class="input-field"
                  :placeholder="t('tickets.redirect_url_placeholder')"
                />
                <p class="mt-1 text-xs text-gray-500">
                  {{ t("tickets.redirect_url_hint") }}
                </p>
              </div>

              <!-- Email Settings (collapsible) -->
              <div class="border border-gray-700/50 rounded-xl overflow-hidden">
                <button
                  type="button"
                  @click="showEmailSettings = !showEmailSettings"
                  class="w-full flex items-center justify-between px-5 py-4 text-sm font-medium text-gray-300 hover:text-white hover:bg-gray-700/30 transition-all"
                >
                  <span>{{ t("tickets.email_settings") }}</span>
                  <svg
                    :class="[
                      'w-5 h-5 transition-transform',
                      showEmailSettings ? 'rotate-180' : '',
                    ]"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M19 9l-7 7-7-7"
                    />
                  </svg>
                </button>
                <div v-if="showEmailSettings" class="px-5 pb-5 space-y-4">
                  <div>
                    <label
                      class="block text-sm font-medium text-gray-300 mb-1"
                      >{{ t("tickets.email_subject") }}</label
                    >
                    <input
                      v-model="eventForm.emailSubject"
                      type="text"
                      class="input-field"
                    />
                    <p class="mt-1 text-xs text-gray-500">
                      {{ t("tickets.email_subject_hint") }}
                    </p>
                  </div>
                  <div>
                    <label
                      class="block text-sm font-medium text-gray-300 mb-1"
                      >{{ t("tickets.email_body") }}</label
                    >
                    <textarea
                      v-model="eventForm.emailBody"
                      rows="6"
                      class="input-field resize-none"
                      :placeholder="t('tickets.email_body_placeholder')"
                    ></textarea>
                    <p class="mt-1 text-xs text-gray-500">
                      {{ t("tickets.email_placeholders_hint_prefix") }}
                      <code class="text-gray-400" v-pre
                        >{{ Name }}, {{ Email }}, {{ Title }}, {{ Location }},
                        {{ Description }}, {{ EventDate }}, {{ Currency }}</code
                      >.
                      {{ t("tickets.email_placeholders_hint_suffix") }}
                    </p>
                  </div>
                </div>
              </div>

              <!-- Submit -->
              <div
                class="flex items-center justify-end gap-3 pt-4 border-t border-gray-700/50"
              >
                <button
                  type="button"
                  @click="cancelForm"
                  class="px-4 py-2 border border-gray-600 rounded-xl text-sm font-medium text-gray-300 hover:text-white hover:bg-gray-700 transition-colors"
                >
                  {{ t("common.cancel") }}
                </button>
                <button
                  type="submit"
                  :disabled="submitting || (eventForm.eventType === 'Physical' && loadingTimeZones)"
                  class="btn-primary"
                >
                  <svg
                    v-if="submitting"
                    class="animate-spin -ml-1 mr-2 h-4 w-4 text-white"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                  >
                    <circle
                      class="opacity-25"
                      cx="12"
                      cy="12"
                      r="10"
                      stroke="currentColor"
                      stroke-width="4"
                    ></circle>
                    <path
                      class="opacity-75"
                      fill="currentColor"
                      d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                    ></path>
                  </svg>
                  {{
                    submitting
                      ? t("tickets.saving")
                      : editingEvent
                        ? t("tickets.update_event")
                        : t("tickets.create_event")
                  }}
                </button>
              </div>
            </form>
          </div>
        </div>

        <!-- ────── Events List ────── -->
        <div>
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-semibold text-white">
              {{ t("tickets.events") }}
            </h2>
            <button
              v-if="!loadingEvents"
              @click="loadEvents()"
              :disabled="orderLocked"
              class="text-sm text-gray-400 hover:text-white transition-colors"
            >
              <svg
                class="w-4 h-4"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                />
              </svg>
            </button>
          </div>

          <!-- Loading -->
          <div
            v-if="loadingEvents"
            class="flex items-center justify-center py-12"
          >
            <svg
              class="animate-spin h-8 w-8 text-indigo-500"
              xmlns="http://www.w3.org/2000/svg"
              fill="none"
              viewBox="0 0 24 24"
            >
              <circle
                class="opacity-25"
                cx="12"
                cy="12"
                r="10"
                stroke="currentColor"
                stroke-width="4"
              ></circle>
              <path
                class="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
              ></path>
            </svg>
          </div>

          <!-- Empty State -->
          <div v-else-if="events.length === 0" class="text-center py-16">
            <div
              class="bg-gray-800/50 rounded-full w-20 h-20 flex items-center justify-center mx-auto mb-6"
            >
              <svg
                class="w-10 h-10 text-gray-600"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"
                />
              </svg>
            </div>
            <h3 class="text-xl font-medium text-white mb-2">
              {{ t("tickets.no_events") }}
            </h3>
            <p class="text-gray-400 mb-8 max-w-sm mx-auto">
              {{ t("tickets.no_events_description") }}
            </p>
            <button
              @click="onCreateEventClick"
                :disabled="orderLocked"
              class="inline-flex items-center px-6 py-3 border border-transparent rounded-xl shadow-sm text-base font-medium text-white bg-indigo-600 hover:bg-indigo-700 transition-colors"
            >
              {{ t("tickets.create_first_event") }}
            </button>
          </div>

          <!-- Events Cards -->
          <div v-else class="space-y-4">
            <div
              v-for="event in events"
              :key="event.id"
              class="bg-gray-800 rounded-xl border border-gray-700 overflow-hidden transition-all"
              :class="
                expandedEventId === event.id
                  ? 'border-indigo-500/40'
                  : 'hover:border-gray-600'
              "
            >
              <!-- Event Header (clickable to expand) -->
              <div class="p-6 cursor-pointer" @click="toggleExpandEvent(event)">
                <div class="flex items-center gap-4">
                  <!-- Event image thumbnail -->
                  <div
                    v-if="event.eventLogoUrl || event.logoUrl"
                    class="flex-shrink-0 w-14 h-14 rounded-lg overflow-hidden bg-gray-700 border border-gray-600"
                  >
                    <img
                      :src="event.eventLogoUrl || event.logoUrl || ''"
                      alt=""
                      class="w-full h-full object-cover"
                      @error="
                        (e: Event) =>
                          ((e.target as HTMLImageElement).style.display =
                            'none')
                      "
                    />
                  </div>
                  <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between mb-3">
                      <div class="flex items-center gap-3">
                        <span
                          :class="[
                            'px-2.5 py-1 text-xs font-medium rounded-full',
                            event.eventState === 'Active'
                              ? 'bg-green-500/20 text-green-400 border border-green-500/30'
                              : 'bg-gray-600/20 text-gray-400 border border-gray-600/30',
                          ]"
                          >{{ event.eventState }}</span
                        >
                        <span
                          class="text-xs text-gray-500 uppercase tracking-wider"
                          >{{ event.eventType }}</span
                        >
                      </div>
                      <svg
                        :class="[
                          'w-5 h-5 text-gray-400 transition-transform',
                          expandedEventId === event.id ? 'rotate-180' : '',
                        ]"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M19 9l-7 7-7-7"
                        />
                      </svg>
                    </div>

                    <h3 class="text-lg font-medium text-white mb-2">
                      {{ event.title }}
                    </h3>

                    <div class="flex flex-wrap gap-x-6 gap-y-1">
                      <div
                        v-if="event.location"
                        class="flex items-center text-sm text-gray-400"
                      >
                        <svg
                          class="w-4 h-4 mr-1.5 flex-shrink-0"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"
                          />
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"
                          />
                        </svg>
                        {{ event.location }}
                      </div>
                      <div class="flex items-center text-sm text-gray-400">
                        <svg
                          class="w-4 h-4 mr-1.5 flex-shrink-0"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                          />
                        </svg>
                        {{ formatEventDate(event) }}
                        <span class="ml-2 text-xs text-gray-400">{{ eventTimeLabel(event) }}</span>
                      </div>
                      <div
                        v-if="event.ticketsSold != null"
                        class="flex items-center text-sm text-gray-400"
                      >
                        <svg
                          class="w-4 h-4 mr-1.5 flex-shrink-0"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"
                          />
                        </svg>
                        {{ event.ticketsSold }} {{ t("tickets.sold")
                        }}<span
                          v-if="
                            event.hasMaximumCapacity &&
                            event.maximumEventCapacity
                          "
                          >&nbsp;/ {{ event.maximumEventCapacity }}</span
                        >
                      </div>
                    </div>

                    <!-- Actions row -->
                    <div
                      class="flex items-center gap-2 mt-4 pt-3 border-t border-gray-700/50"
                      @click.stop
                    >
                      <button
                        @click="handleToggleEvent(event)"
                        :disabled="
                          orderLocked || event.eventState === 'Active' &&
                          (event.ticketsSold ?? 0) > 0
                        "
                        :title="
                          event.eventState === 'Active' &&
                          (event.ticketsSold ?? 0) > 0
                            ? t(
                                'tickets.cannot_deactivate_event_with_sold_tickets',
                              )
                            : event.eventState === 'Active'
                              ? t('tickets.disable')
                              : t('tickets.activate')
                        "
                        :class="[
                          'p-2 rounded-lg transition-colors text-sm',
                          event.eventState === 'Active' &&
                          (event.ticketsSold ?? 0) > 0
                            ? 'cursor-not-allowed opacity-50'
                            : event.eventState === 'Active'
                              ? 'text-yellow-400 hover:bg-yellow-500/10'
                              : 'text-green-400 hover:bg-green-500/10',
                        ]"
                      >
                        <svg
                          v-if="event.eventState === 'Active'"
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"
                          />
                        </svg>
                        <svg
                          v-else
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"
                          />
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                          />
                        </svg>
                      </button>
                      <button
                        @click="handleEditEvent(event)"
                        :disabled="orderLocked"
                        :title="t('common.edit')"
                        class="p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-colors"
                      >
                        <svg
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"
                          />
                        </svg>
                      </button>
                      <a
                        v-if="event.purchaseLink"
                        :href="event.purchaseLink"
                        target="_blank"
                        :title="t('tickets.open_purchase_link')"
                        class="p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-colors"
                      >
                        <svg
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"
                          />
                        </svg>
                      </a>
                      <div class="flex-1"></div>
                      <button
                        @click="handleDeleteEvent(event)"
                        :disabled="orderLocked || (event.ticketsSold ?? 0) > 0"
                        :title="
                          (event.ticketsSold ?? 0) > 0
                            ? t('tickets.cannot_delete_event_with_sold_tickets')
                            : t('common.delete')
                        "
                        class="p-2 rounded-lg transition-colors"
                        :class="
                          (event.ticketsSold ?? 0) > 0
                            ? 'text-gray-600 cursor-not-allowed opacity-50'
                            : 'text-gray-400 hover:text-red-400 hover:bg-red-500/10'
                        "
                      >
                        <svg
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                          />
                        </svg>
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- ── Expanded: Tabs ── -->
              <div
                v-if="expandedEventId === event.id"
                class="border-t border-gray-700 bg-gray-850"
              >
                <!-- Tab Nav -->
                <div class="flex flex-wrap border-b border-gray-700">
                  <button
                    :aria-pressed="activeTab === 'types'"
                    @click="selectTab('types', event.id)"
                    :disabled="orderLocked"
                    :class="[
                      'px-3 sm:px-6 py-3 text-sm font-medium transition-colors border-b-2',
                      activeTab === 'types'
                        ? 'border-indigo-500 text-indigo-400'
                        : 'border-transparent text-gray-400 hover:text-white',
                    ]"
                  >
                    {{ t("tickets.ticket_types") }}
                  </button>
                  <button
                    type="button"
                    :disabled="orderLocked"
                    :aria-pressed="activeTab === 'booking'"
                    class="border-b-2 px-3 py-3 text-sm font-medium sm:px-6"
                    :class="activeTab === 'booking' ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-gray-400 hover:text-white'"
                    @click="selectTab('booking', event.id)"
                  >{{ t("tickets.booking.title") }}</button>
                  <button
                    :aria-pressed="activeTab === 'tickets'"
                    :disabled="orderLocked"
                    @click="selectTab('tickets', event.id)"
                    :class="[
                      'px-3 sm:px-6 py-3 text-sm font-medium transition-colors border-b-2',
                      activeTab === 'tickets'
                        ? 'border-indigo-500 text-indigo-400'
                        : 'border-transparent text-gray-400 hover:text-white',
                    ]"
                  >
                    {{ t("tickets.tickets_tab") }}
                  </button>
                </div>

                <TicketBookingEditor
                  v-if="activeTab === 'booking' && props.store"
                  :key="JSON.stringify([props.store.id, event.id])"
                  :store-id="props.store.id"
                  :event-id="event.id"
                  @state="updateBookingState"
                />

                <!-- ═══ TAB: Ticket Types ═══ -->
                <div v-if="activeTab === 'types'" :ref="setOrderPanel" class="p-6 space-y-5">
                  <div class="flex flex-wrap items-center justify-between gap-3">
                    <h4
                      class="text-sm font-semibold text-gray-200 uppercase tracking-wider"
                    >
                      {{ t("tickets.ticket_types") }}
                    </h4>
                    <button
                      v-if="!showTicketTypeForm && !orderLocked"
                      @click="openTicketTypeForm(event.id)"
                      class="inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-lg text-indigo-300 bg-indigo-500/10 border border-indigo-500/30 hover:bg-indigo-500/20 transition-colors"
                    >
                      <svg
                        class="w-3.5 h-3.5 mr-1.5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M12 4v16m8-8H4"
                        />
                      </svg>
                      {{ t("tickets.add_ticket_type") }}
                    </button>
                  </div>

                  <div class="space-y-3">
                    <button
                      v-if="!orderingTypes && !showTicketTypeForm && eventTicketTypes.length > 1"
                      type="button"
                      data-edit-order
                      :disabled="loadingOrder || loadingTicketTypes || mutatingTicketType"
                      class="inline-flex min-h-11 items-center rounded-lg border border-gray-600 px-3 py-2 text-sm text-gray-200 hover:bg-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-50"
                      @click="beginTypeOrder(event.id)"
                    >{{ loadingOrder ? t('common.loading') : t('tickets.order_edit') }}</button>
                    <div v-if="orderingTypes" class="rounded-xl border border-indigo-500/30 bg-indigo-500/10 p-4 space-y-3" :aria-busy="savingOrder || loadingOrder">
                      <p class="text-sm text-gray-200">{{ t('tickets.order_hint') }}</p>
                      <p class="text-xs text-gray-400">{{ t('tickets.order_finish_first') }}</p>
                      <div class="flex flex-wrap items-center gap-3">
                        <button type="button" :disabled="!canSaveOrder"
                          class="min-h-11 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 focus-visible:ring-2 focus-visible:ring-indigo-300 disabled:opacity-50"
                          @click="saveTypeOrder">{{ savingOrder ? t('tickets.saving') : t('tickets.order_save') }}</button>
                        <button type="button" :disabled="savingOrder || loadingOrder"
                          class="min-h-11 rounded-lg border border-gray-600 px-4 py-2 text-sm text-gray-200 hover:bg-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-50"
                          @click="cancelTypeOrder">{{ t('common.cancel') }}</button>
                        <span class="text-xs text-gray-300">{{ orderDirty ? t('tickets.order_unsaved') : t('tickets.order_unchanged') }}</span>
                      </div>
                    </div>
                    <div v-if="orderError" role="alert" class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-200">
                      <p>{{ t(`tickets.order_error_${orderError}`) }}</p>
                      <button v-if="orderError === 'conflict' || orderError === 'load'" type="button"
                        :disabled="loadingOrder || savingOrder"
                        class="mt-2 min-h-11 rounded-lg border border-amber-500/40 px-3 py-2 font-medium underline focus-visible:ring-2 focus-visible:ring-amber-300 disabled:opacity-50"
                        @click="beginTypeOrder(event.id)">{{ t('tickets.order_reload') }}</button>
                    </div>
                    <p class="sr-only" role="status" aria-live="polite" aria-atomic="true">{{ orderAnnouncement }}</p>
                  </div>

                  <!-- Loading ticket types -->
                  <div
                    v-if="loadingTicketTypes"
                    class="flex items-center justify-center py-6"
                  >
                    <svg
                      class="animate-spin h-6 w-6 text-indigo-500"
                      xmlns="http://www.w3.org/2000/svg"
                      fill="none"
                      viewBox="0 0 24 24"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      ></circle>
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                      ></path>
                    </svg>
                  </div>

                  <!-- Ticket types list -->
                  <div
                    v-else-if="eventTicketTypes.length > 0"
                    class="space-y-3"
                  >
                    <div
                      v-for="(tt, typeIndex) in displayedTicketTypes"
                      :key="tt.id"
                      :data-ticket-type-id="tt.id"
                      class="flex flex-wrap items-center justify-between gap-y-3 p-4 bg-gray-900/60 rounded-xl border border-gray-700/50"
                      @dragover.prevent
                      @drop.prevent="dropTypeOrder(typeIndex)"
                    >
                      <div v-if="orderingTypes" class="mr-3 flex shrink-0 items-center gap-1">
                        <button type="button" :data-order-handle="tt.id" :draggable="!savingOrder && !loadingOrder"
                          :disabled="savingOrder || loadingOrder"
                          :aria-label="t('tickets.order_drag', { name: tt.name })"
                          :title="t('tickets.order_drag', { name: tt.name })"
                          class="flex min-h-11 min-w-11 cursor-grab items-center justify-center rounded-lg text-gray-300 hover:bg-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-50"
                          @dragstart="startTypeDrag($event, tt.id)" @dragend="draggedTypeId = null"
                          @keydown.alt.up.prevent="moveTypeOrder(tt.id, typeIndex - 1)"
                          @keydown.alt.down.prevent="moveTypeOrder(tt.id, typeIndex + 1)">
                          <span aria-hidden="true" class="text-xl">⠿</span>
                        </button>
                        <span class="w-5 text-center text-sm tabular-nums text-gray-400" aria-hidden="true">{{ typeIndex + 1 }}</span>
                      </div>
                      <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                          <span class="text-white font-medium truncate">{{
                            tt.name
                          }}</span>
                          <span
                            v-if="tt.isDefault"
                            class="px-1.5 py-0.5 text-[10px] font-medium rounded bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 uppercase"
                            >{{ t("tickets.default") }}</span
                          >
                          <span
                            :class="[
                              'px-1.5 py-0.5 text-[10px] font-medium rounded uppercase',
                              tt.ticketTypeState === 'Active'
                                ? 'bg-green-500/20 text-green-400 border border-green-500/30'
                                : 'bg-gray-600/20 text-gray-500 border border-gray-600/30',
                            ]"
                            >{{ tt.ticketTypeState }}</span
                          >
                        </div>
                        <div
                          class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-400"
                        >
                          <span class="font-semibold text-indigo-300"
                            >{{ tt.price }} {{ event.currency || "" }}</span
                          >
                          <span
                            v-if="
                              event.hasMaximumCapacity &&
                              tt.quantity != null &&
                              tt.quantity > 0 &&
                              tt.quantity < 999999
                            "
                            >{{ tt.quantitySold || 0 }} / {{ tt.quantity }}
                            {{ t("tickets.sold") }}</span
                          >
                          <span v-else
                            >{{ tt.quantitySold || 0 }}
                            {{ t("tickets.sold") }}</span
                          >
                          <span
                            v-if="tt.description"
                            class="truncate text-gray-500"
                            >{{ tt.description }}</span
                          >
                        </div>
                      </div>
                      <div v-if="orderingTypes" class="ml-auto flex shrink-0 items-center gap-1">
                        <button type="button" :disabled="typeIndex === 0 || savingOrder || loadingOrder"
                          :aria-label="t('tickets.order_up', { name: tt.name })" :title="t('tickets.order_up', { name: tt.name })"
                          class="min-h-11 min-w-11 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-40"
                          @click="moveTypeOrder(tt.id, typeIndex - 1)"><span aria-hidden="true">↑</span></button>
                        <button type="button" :disabled="typeIndex === displayedTicketTypes.length - 1 || savingOrder || loadingOrder"
                          :aria-label="t('tickets.order_down', { name: tt.name })" :title="t('tickets.order_down', { name: tt.name })"
                          class="min-h-11 min-w-11 rounded-lg border border-gray-600 text-gray-200 hover:bg-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-40"
                          @click="moveTypeOrder(tt.id, typeIndex + 1)"><span aria-hidden="true">↓</span></button>
                      </div>
                      <div v-else class="flex items-center gap-1 ml-4">
                        <button
                          @click="handleToggleTicketType(event.id, tt)"
                          :disabled="mutatingTicketType || orderLocked"
                          :title="
                            tt.ticketTypeState === 'Active'
                              ? t('tickets.disable')
                              : t('tickets.activate')
                          "
                          :class="[
                            'p-1.5 rounded-lg transition-colors',
                            tt.ticketTypeState === 'Active'
                              ? 'text-yellow-400 hover:bg-yellow-500/10'
                              : 'text-green-400 hover:bg-green-500/10',
                          ]"
                        >
                          <svg
                            v-if="tt.ticketTypeState === 'Active'"
                            class="w-3.5 h-3.5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"
                            />
                          </svg>
                          <svg
                            v-else
                            class="w-3.5 h-3.5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"
                            />
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                            />
                          </svg>
                        </button>
                        <button
                          @click="handleEditTicketType(event.id, tt)"
                          :disabled="mutatingTicketType || orderLocked"
                          :title="t('common.edit')"
                          class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-colors"
                        >
                          <svg
                            class="w-3.5 h-3.5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"
                            />
                          </svg>
                        </button>
                        <button
                          @click="handleDeleteTicketType(event.id, tt)"
                          :disabled="mutatingTicketType || orderLocked"
                          :title="t('common.delete')"
                          class="p-1.5 rounded-lg text-gray-400 hover:text-red-400 hover:bg-red-500/10 transition-colors"
                        >
                          <svg
                            class="w-3.5 h-3.5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                            />
                          </svg>
                        </button>
                      </div>
                    </div>
                  </div>

                  <!-- No ticket types -->
                  <div v-else-if="!showTicketTypeForm" class="text-center py-6">
                    <p class="text-gray-500 text-sm mb-3">
                      {{ t("tickets.no_ticket_types") }}
                    </p>
                    <button
                      @click="openTicketTypeForm(event.id)"
                      class="text-sm text-indigo-400 hover:text-indigo-300 transition-colors"
                    >
                      {{ t("tickets.add_first_ticket_type") }}
                    </button>
                  </div>

                  <!-- ── Add / Edit Ticket Type Form ── -->
                  <div
                    v-if="
                      showTicketTypeForm && ticketTypeFormEventId === event.id
                    "
                    class="bg-gray-900/50 rounded-xl p-5 border border-gray-700/50 space-y-4"
                  >
                    <div class="flex items-center justify-between">
                      <h5 class="text-sm font-medium text-white">
                        {{
                          editingTicketType
                            ? t("tickets.edit_ticket_type")
                            : t("tickets.new_ticket_type")
                        }}
                      </h5>
                      <button
                        @click="cancelTicketTypeForm"
                        class="text-gray-400 hover:text-white transition-colors"
                      >
                        <svg
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M6 18L18 6M6 6l12 12"
                          />
                        </svg>
                      </button>
                    </div>

                    <form
                      @submit.prevent="handleSubmitTicketType(event.id)"
                      class="space-y-4"
                    >
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                          <label
                            class="block text-xs font-medium text-gray-400 mb-1"
                            >{{ t("tickets.tt_name") }}
                            <span class="text-red-400">*</span></label
                          >
                          <input
                            v-model="ttForm.name"
                            type="text"
                            required
                            class="input-field-sm"
                            :placeholder="t('tickets.tt_name_placeholder')"
                          />
                        </div>
                        <div>
                          <label
                            class="block text-xs font-medium text-gray-400 mb-1"
                            >{{ t("tickets.tt_price") }}
                            <span class="text-red-400">*</span></label
                          >
                          <input
                            v-model.number="ttForm.price"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                            class="input-field-sm"
                            placeholder="20.00"
                          />
                        </div>
                      </div>

                      <div>
                        <label
                          class="block text-xs font-medium text-gray-400 mb-1"
                          >{{ t("tickets.tt_description") }}</label
                        >
                        <input
                          v-model="ttForm.description"
                          type="text"
                          class="input-field-sm"
                          :placeholder="t('tickets.tt_description_placeholder')"
                        />
                      </div>

                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                          <label
                            class="block text-xs font-medium text-gray-400 mb-1"
                            >{{ t("tickets.tt_quantity") }}</label
                          >
                          <input
                            v-model.number="ttForm.quantity"
                            type="number"
                            min="1"
                            class="input-field-sm"
                            :placeholder="t('tickets.tt_quantity_placeholder')"
                          />
                        </div>
                        <div class="flex items-end">
                          <label
                            class="flex items-center gap-2 cursor-pointer pb-3"
                          >
                            <input
                              v-model="ttForm.isDefault"
                              type="checkbox"
                              class="w-4 h-4 rounded border-gray-600 bg-gray-800 text-indigo-600 focus:ring-indigo-500"
                            />
                            <span class="text-sm text-gray-300">{{
                              t("tickets.tt_is_default")
                            }}</span>
                          </label>
                        </div>
                      </div>

                      <div class="flex items-center justify-end gap-3 pt-2">
                        <button
                          type="button"
                          @click="cancelTicketTypeForm"
                          class="px-3 py-1.5 text-xs border border-gray-600 rounded-lg text-gray-300 hover:text-white hover:bg-gray-700 transition-colors"
                        >
                          {{ t("common.cancel") }}
                        </button>
                        <button
                          type="submit"
                          :disabled="submittingTT"
                          class="inline-flex items-center px-4 py-1.5 text-xs font-medium rounded-lg text-white bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed transition-all"
                        >
                          <svg
                            v-if="submittingTT"
                            class="animate-spin -ml-1 mr-1.5 h-3 w-3 text-white"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                          >
                            <circle
                              class="opacity-25"
                              cx="12"
                              cy="12"
                              r="10"
                              stroke="currentColor"
                              stroke-width="4"
                            ></circle>
                            <path
                              class="opacity-75"
                              fill="currentColor"
                              d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                            ></path>
                          </svg>
                          {{
                            editingTicketType
                              ? t("tickets.update_ticket_type")
                              : t("tickets.add_ticket_type")
                          }}
                        </button>
                      </div>
                    </form>
                  </div>
                </div>

                <!-- ═══ TAB: Tickets (sold tickets list) ═══ -->
                <div v-if="activeTab === 'tickets'" class="p-6 space-y-5">
                  <!-- Toolbar: search, check-in link, CSV export -->
                  <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    <!-- Search -->
                    <div class="relative flex-1">
                      <svg
                        class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-500"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                      >
                        <path
                          stroke-linecap="round"
                          stroke-linejoin="round"
                          stroke-width="2"
                          d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                        />
                      </svg>
                      <input
                        v-model="ticketSearch"
                        @input="debouncedSearchTickets(event.id)"
                        type="text"
                        class="input-field-sm pl-9"
                        :placeholder="t('tickets.search_tickets_placeholder')"
                      />
                      <button
                        v-if="ticketSearch"
                        @click="
                          ticketSearch = '';
                          loadTickets(event.id);
                        "
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white"
                      >
                        <svg
                          class="w-3.5 h-3.5"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M6 18L18 6M6 6l12 12"
                          />
                        </svg>
                      </button>
                    </div>
                    <!-- Actions -->
                    <div class="flex items-center gap-2">
                      <a
                        v-if="props.store"
                        :href="getPanelCheckInUrl(event)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-lg text-emerald-300 bg-emerald-500/10 border border-emerald-500/30 hover:bg-emerald-500/20 transition-colors"
                        :title="t('tickets.check_in')"
                      >
                        <svg
                          class="w-3.5 h-3.5 mr-1.5"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                          />
                        </svg>
                        {{ t("tickets.check_in") }}
                      </a>
                      <button
                        type="button"
                        @click="showCheckInQrEventId = event.id"
                        class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-colors"
                        :title="t('tickets.show_checkin_qr')"
                      >
                        <svg
                          class="w-3.5 h-3.5"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"
                          />
                        </svg>
                      </button>
                      <button
                        @click="exportTicketsCsv(event)"
                        :disabled="eventTickets.length === 0"
                        class="inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-lg text-gray-300 bg-gray-700/50 border border-gray-600 hover:bg-gray-700 hover:text-white disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                        :title="t('tickets.export_csv')"
                      >
                        <svg
                          class="w-3.5 h-3.5 mr-1.5"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                          />
                        </svg>
                        {{ t("tickets.export_csv") }}
                      </button>
                      <button
                        @click="loadTickets(event.id)"
                        class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition-colors"
                        title="Refresh"
                      >
                        <svg
                          class="w-4 h-4"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                          />
                        </svg>
                      </button>
                    </div>
                  </div>

                  <!-- Loading tickets -->
                  <div
                    v-if="loadingTickets"
                    class="flex items-center justify-center py-8"
                  >
                    <svg
                      class="animate-spin h-6 w-6 text-indigo-500"
                      xmlns="http://www.w3.org/2000/svg"
                      fill="none"
                      viewBox="0 0 24 24"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      ></circle>
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                      ></path>
                    </svg>
                  </div>

                  <!-- Tickets table -->
                  <div
                    v-else-if="eventTickets.length > 0"
                    class="overflow-x-auto"
                  >
                    <table class="w-full text-sm">
                      <thead>
                        <tr
                          class="text-left text-xs font-medium text-gray-400 uppercase tracking-wider border-b border-gray-700"
                        >
                          <th class="pb-3 pr-4">
                            {{ t("tickets.col_ticket_number") }}
                          </th>
                          <th class="pb-3 pr-4">{{ t("tickets.col_name") }}</th>
                          <th class="pb-3 pr-4">
                            {{ t("tickets.col_email") }}
                          </th>
                          <th class="pb-3 pr-4">{{ t("tickets.col_type") }}</th>
                          <th class="pb-3 pr-4">
                            {{ t("tickets.col_amount") }}
                          </th>
                          <th class="pb-3 pr-4">
                            {{ t("tickets.col_status") }}
                          </th>
                          <th class="pb-3 pr-4">
                            {{ t("tickets.col_checked_in") }}
                          </th>
                          <th class="pb-3 pr-4">{{ t("tickets.col_date") }}</th>
                          <th class="pb-3">{{ t("tickets.col_actions") }}</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-gray-700/50">
                        <tr
                          v-for="ticket in eventTickets"
                          :key="ticket.id"
                          class="hover:bg-gray-900/40 transition-colors"
                        >
                          <td class="py-3 pr-4">
                            <span
                              class="font-mono text-xs text-gray-300"
                              :title="ticket.ticketNumber"
                              >{{
                                shortTicketNumber(ticket.ticketNumber)
                              }}</span
                            >
                          </td>
                          <td class="py-3 pr-4 text-white">
                            {{ ticket.firstName }} {{ ticket.lastName }}
                          </td>
                          <td
                            class="py-3 pr-4 text-gray-400 truncate max-w-[180px]"
                          >
                            {{ ticket.email }}
                          </td>
                          <td class="py-3 pr-4 text-gray-400">
                            {{ ticket.ticketTypeName }}
                          </td>
                          <td class="py-3 pr-4 text-indigo-300 font-medium">
                            {{ ticket.amount }} {{ event.currency || "" }}
                          </td>
                          <td class="py-3 pr-4">
                            <span
                              :class="[
                                'px-1.5 py-0.5 text-[10px] font-medium rounded uppercase',
                                ticket.paymentStatus === 'Settled'
                                  ? 'bg-green-500/20 text-green-400 border border-green-500/30'
                                  : 'bg-yellow-500/20 text-yellow-400 border border-yellow-500/30',
                              ]"
                              >{{ ticket.paymentStatus }}</span
                            >
                          </td>
                          <td class="py-3 pr-4">
                            <span
                              v-if="ticket.checkedIn"
                              class="flex items-center gap-1 text-green-400 text-xs"
                            >
                              <svg
                                class="w-3.5 h-3.5"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                              >
                                <path
                                  stroke-linecap="round"
                                  stroke-linejoin="round"
                                  stroke-width="2"
                                  d="M5 13l4 4L19 7"
                                />
                              </svg>
                              {{
                                ticket.checkedInAt
                                  ? formatDate(ticket.checkedInAt)
                                  : t("tickets.yes")
                              }}
                            </span>
                            <span v-else class="text-gray-500 text-xs">{{
                              t("tickets.no")
                            }}</span>
                          </td>
                          <td
                            class="py-3 pr-4 text-gray-400 text-xs whitespace-nowrap"
                          >
                            {{ formatDate(ticket.createdAt) }}
                          </td>
                          <td class="py-3">
                            <div class="flex items-center gap-1">
                              <button
                                v-if="
                                  ticket.paymentStatus === 'Settled' &&
                                  ticket.orderId
                                "
                                type="button"
                                :disabled="resendingTicketId === ticket.id"
                                :title="t('tickets.resend_ticket_email')"
                                class="p-1.5 rounded-lg text-indigo-400 hover:bg-indigo-500/10 disabled:opacity-50 transition-colors"
                                @click="
                                  handleResendTicketEmail(event.id, ticket)
                                "
                              >
                                <svg
                                  v-if="resendingTicketId !== ticket.id"
                                  class="w-3.5 h-3.5"
                                  fill="none"
                                  stroke="currentColor"
                                  viewBox="0 0 24 24"
                                >
                                  <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"
                                  />
                                </svg>
                                <svg
                                  v-else
                                  class="w-3.5 h-3.5 animate-spin"
                                  fill="none"
                                  viewBox="0 0 24 24"
                                >
                                  <circle
                                    class="opacity-25"
                                    cx="12"
                                    cy="12"
                                    r="10"
                                    stroke="currentColor"
                                    stroke-width="4"
                                  />
                                  <path
                                    class="opacity-75"
                                    fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                                  />
                                </svg>
                              </button>
                              <button
                                v-if="!ticket.checkedIn"
                                @click="handleCheckIn(event.id, ticket)"
                                :title="t('tickets.check_in')"
                                class="p-1.5 rounded-lg text-emerald-400 hover:bg-emerald-500/10 transition-colors"
                              >
                                <svg
                                  class="w-3.5 h-3.5"
                                  fill="none"
                                  stroke="currentColor"
                                  viewBox="0 0 24 24"
                                >
                                  <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                                  />
                                </svg>
                              </button>
                              <span
                                v-else-if="ticket.checkedIn"
                                class="p-1.5 text-gray-600"
                                :title="t('tickets.check_in')"
                              >
                                <svg
                                  class="w-3.5 h-3.5"
                                  fill="none"
                                  stroke="currentColor"
                                  viewBox="0 0 24 24"
                                >
                                  <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                                  />
                                </svg>
                              </span>
                            </div>
                          </td>
                        </tr>
                      </tbody>
                    </table>

                    <!-- Summary -->
                    <div
                      class="flex items-center justify-between pt-4 mt-4 border-t border-gray-700/50 text-xs text-gray-400"
                    >
                      <span>{{
                        t("tickets.total_tickets", {
                          count: eventTickets.length,
                        })
                      }}</span>
                      <span>{{
                        t("tickets.checked_in_count", {
                          count: eventTickets.filter((tk) => tk.checkedIn)
                            .length,
                          total: eventTickets.length,
                        })
                      }}</span>
                    </div>
                  </div>

                  <!-- No tickets -->
                  <div v-else class="text-center py-8">
                    <p class="text-gray-500 text-sm">
                      {{
                        ticketSearch
                          ? t("tickets.no_tickets_search")
                          : t("tickets.no_tickets")
                      }}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>
  </AppShowLayout>
  <UpgradeModal
    :show="showUpgradeModal"
    :message="t('tickets.event_limit_modal_message')"
    :limits="
      eventLimit != null
        ? [{ feature: 'events', current: events.length, max: eventLimit }]
        : []
    "
    recommended-plan="pro"
    @close="showUpgradeModal = false"
  />
  <UrlQrModal
    :open="showCheckInQrEventId !== null"
    :url="checkInQrUrl"
    :title="t('tickets.checkin_url_qr')"
    @close="showCheckInQrEventId = null"
  />
</template>

<script setup lang="ts">
import type { AppRef } from "../../types/btcpayApps";
import type { Store } from "../../store/stores";
import { asApiError } from "../../utils/apiError";
import { ref, computed, nextTick, onMounted, onBeforeUnmount, inject } from "vue";
import { onBeforeRouteLeave, onBeforeRouteUpdate, routerKey } from "vue-router";
import { useTicketTypeOrdering } from "../../composables/useTicketTypeOrdering";
import { useI18n } from "vue-i18n";
import { eventDatePayload, eventTimeDraft, rebaseEventTimeDraft, supportsEventTimeZone, type EventTimeKind } from "../../utils/ticketEventTime";
import {
  useTicketsStore,
  type TicketEvent,
  type TicketEventWrite,
  type TicketType,
  type Ticket,
} from "../../store/tickets";
import { useRafflesStore } from "../../store/raffles";
import { useFlashStore } from "../../store/flash";
import api from "../../services/api";
import { getApiErrorMessage } from "../../composables/useApiError";
import AppShowLayout from "../../components/stores/AppShowLayout.vue";
import TicketBookingEditor from "../../components/stores/TicketBookingEditor.vue";
import DatePicker from "../../components/ui/DatePicker.vue";
import UpgradeModal from "../../components/stores/UpgradeModal.vue";
import UrlQrModal from "../../components/ui/UrlQrModal.vue";
import RichTextEditor from "../../components/admin/RichTextEditor.vue";

const { t } = useI18n();
const ticketsStore = useTicketsStore();
const rafflesStore = useRafflesStore();
const flashStore = useFlashStore();
const raffleBundleAvailable = ref(false);
const openRaffles = computed(() =>
  rafflesStore.raffles.filter((r) => r.status === "Open"),
);
const props = withDefaults(
  defineProps<{
    // StoreTickets passes a virtual app (empty id + name) and a possibly-null store.
    app: AppRef | null;
    store: Store | null;
    /** Max events allowed (null = unlimited). When set, Create button is disabled at limit. */
    eventLimit?: number | null;
  }>(),
  { eventLimit: null },
);

/** Actions run only when a store is bound (template guards on props.store). */
function requireStoreId(): string {
  if (!props.store) {
    throw new Error("tickets: no store bound");
  }
  return props.store.id;
}

const layoutRef = ref<InstanceType<typeof AppShowLayout> | null>(null);
const showUpgradeModal = ref(false);

// ── State ───────────────────────────────────────
const events = ref<TicketEvent[]>([]);
const loadingEvents = ref(false);
const showCheckInQrEventId = ref<string | null>(null);
const resendingTicketId = ref<string | null>(null);
const showCreateForm = ref(false);
const eventFormRef = ref<HTMLElement | null>(null);
const showEmailSettings = ref(false);
const submitting = ref(false);
const editingEvent = ref<TicketEvent | null>(null);

// Event form
const eventForm = ref({
  title: "",
  description: "",
  eventType: "Physical" as "Physical" | "Virtual",
  timeZone: "",
  location: "",
  startDate: "",
  endDate: "",
  currency: "",
  redirectUrl: "",
  emailSubject: "",
  emailBody: "",
  hasMaximumCapacity: false,
  maximumEventCapacity: null as number | null,
  eventLogoUrl: "" as string,
  eventLogoFileId: "" as string,
  bundledRaffleId: "" as string,
  bundledRaffleTicketsPerAdmission: 0,
});

const timeBaseline = ref({ startDate: "", endDate: "" });
const timeFieldErrors = ref<Record<string, string>>({});
const eventTimeZones = ref<string[]>([]);
const loadingTimeZones = ref(false);
const timeZonesError = ref<"upgrade" | "load" | null>(null);
const browserTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";
let timeZonesStoreId: string | null = null;
let timeZonesGeneration = 0;
// A Store setting is a one-time suggestion for a new form, never an event override.
let eventFormStoreId: string | null = null;
let storeTimeZoneCandidate: { storeId: string; zone: string } | null = null;

function applyStoreEventTimeZoneDefault() {
  const candidate = storeTimeZoneCandidate;
  if (!candidate || !showCreateForm.value || editingEvent.value || submitting.value ||
      eventFormStoreId !== candidate.storeId || props.store?.id !== candidate.storeId ||
      timeZonesStoreId !== candidate.storeId || eventForm.value.eventType !== "Physical" ||
      eventForm.value.timeZone || eventForm.value.startDate || eventForm.value.endDate ||
      !eventTimeZones.value.includes(candidate.zone) || !supportsEventTimeZone(candidate.zone)) return;
  eventForm.value.timeZone = candidate.zone;
  storeTimeZoneCandidate = null;
  timeFieldErrors.value.timeZone = "";
}

function markEventTimeInput(field: "startLocal" | "endLocal") {
  storeTimeZoneCandidate = null;
  timeFieldErrors.value[field] = "";
}


async function loadEventTimeZones(refresh = false) {
  const storeId = requireStoreId();
  if (!refresh && timeZonesStoreId === storeId && eventTimeZones.value.length > 0) {
    applyStoreEventTimeZoneDefault();
    return;
  }
  const generation = ++timeZonesGeneration;
  loadingTimeZones.value = true;
  timeZonesError.value = null;
  try {
    const zones = await ticketsStore.fetchTimeZones(storeId);
    if (generation !== timeZonesGeneration || props.store?.id !== storeId) return;
    eventTimeZones.value = zones;
    timeZonesStoreId = storeId;
    applyStoreEventTimeZoneDefault();
  } catch (cause) {
    if (generation !== timeZonesGeneration || props.store?.id !== storeId) return;
    eventTimeZones.value = [];
    timeZonesStoreId = null;
    timeZonesError.value = asApiError(cause).response?.status === 404 ? "upgrade" : "load";
  } finally {
    if (generation === timeZonesGeneration) loadingTimeZones.value = false;
  }
}

function currentTimeDraft() {
  return {
    startDate: eventForm.value.startDate, endDate: eventForm.value.endDate,
    baselineStart: timeBaseline.value.startDate, baselineEnd: timeBaseline.value.endDate,
  };
}

function changeEventClock(kind: EventTimeKind, zone: string) {
  const draft = rebaseEventTimeDraft(currentTimeDraft(), editingEvent.value, kind, zone || null);
  eventForm.value.startDate = draft.startDate;
  eventForm.value.endDate = draft.endDate;
  timeBaseline.value = { startDate: draft.baselineStart, endDate: draft.baselineEnd };
  eventForm.value.eventType = kind;
  eventForm.value.timeZone = zone;
  timeFieldErrors.value = {};
}

function changeEventKind(kind: EventTimeKind) {
  if (submitting.value) return;
  if (kind === eventForm.value.eventType) return;
  storeTimeZoneCandidate = null;
  changeEventClock(kind, eventForm.value.timeZone);
}

function changeEventTimeZone(zone: string) {
  if (submitting.value) return;
  storeTimeZoneCandidate = null;
  if (zone && !supportsEventTimeZone(zone)) {
    timeFieldErrors.value.timeZone = t("tickets.event_time_zone_browser_error");
    return;
  }
  changeEventClock(eventForm.value.eventType, zone);
}

function showEventTimeErrors(cause: unknown): boolean {
  const error = asApiError(cause);
  if (error.response?.status !== 422) return false;
  const data = error.response.data;
  const fields = data?.errors;
  const code = typeof data?.code === "string" ? data.code : "";
  const fieldNames: Record<string, string> = { timeZone: "timeZone", startLocal: "startLocal", endLocal: "endLocal", startDate: "startLocal", endDate: "endLocal" };
  if (!Object.keys(fields || {}).some(field => fieldNames[field]) && !code.startsWith("event-") && code !== "ticket_event_time_invalid") return false;
  for (const [field, messages] of Object.entries(fields || {})) {
    const target = fieldNames[field];
    if (!target) continue;
    const reason = Array.isArray(messages) ? messages[0] : messages;
    const suffix = typeof reason === "string" && reason.endsWith("-nonexistent") ? "gap" :
      typeof reason === "string" && reason.endsWith("-ambiguous") ? "overlap" :
      reason === "event-date-range-invalid" ? "range" : field === "timeZone" ? "zone" : "invalid";
    timeFieldErrors.value[target] = t(`tickets.event_time_error_${suffix}`);
  }
  if (Object.keys(timeFieldErrors.value).length === 0) {
    const target = code.includes("zone") ? "timeZone" : code.includes("end") || code === "event-date-range-invalid" ? "endLocal" : "startLocal";
    const suffix = code.endsWith("-nonexistent") ? "gap" : code.endsWith("-ambiguous") ? "overlap" : code === "event-date-range-invalid" ? "range" : "invalid";
    timeFieldErrors.value[target] = t(`tickets.event_time_error_${suffix}`);
  }
  showError(t("tickets.event_time_validation_failed"));
  void nextTick(() => {
    const first = timeFieldErrors.value.timeZone ? "ticket-event-time-zone" : timeFieldErrors.value.startLocal ? "ticket-event-start-local" : "ticket-event-end-local";
    document.getElementById(first)?.focus();
  });
  return true;
}

function eventTimeLabel(event: TicketEvent) {
  if (event.eventType === "Virtual") return t("tickets.event_time_viewer_label", { zone: browserTimeZone });
  return event.timeZone && supportsEventTimeZone(event.timeZone) ? event.timeZone : t("tickets.event_time_missing_label");
}

function formatEventDate(event: TicketEvent) {
  try {
    const zone = event.eventType === "Physical" ? (event.timeZone && supportsEventTimeZone(event.timeZone) ? event.timeZone : "UTC") : undefined;
    return new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short", ...(zone ? { timeZone: zone } : {}) }).format(new Date(event.startDate));
  } catch {
    return event.startDate;
  }
}

// Image upload
const imagePreview = ref<string | null>(null);
const uploadingImage = ref(false);
const eventImageInput = ref<HTMLInputElement | null>(null);
const pendingImageFile = ref<File | null>(null);
const pendingImageRemoval = ref(false);

// Expanded event + tabs
const expandedEventId = ref<string | null>(null);
const activeTab = ref<"types" | "booking" | "tickets">("types");
const eventTicketTypes = ref<TicketType[]>([]);
const loadingTicketTypes = ref(false);
const mutatingTicketType = ref(false);
const typeOrdering = useTicketTypeOrdering(
  eventTicketTypes,
  async (eventId) => {
    const storeId = requireStoreId();
    const [types, order] = await Promise.all([
      ticketsStore.fetchTicketTypes(storeId, eventId),
      ticketsStore.fetchTicketTypeOrder(storeId, eventId),
    ]);
    return { types, order };
  },
  (eventId, order) => ticketsStore.saveTicketTypeOrder(requireStoreId(), eventId, order),
);
const {
  editing: orderingTypes, loading: loadingOrder, saving: savingOrder,
  error: orderError, dirty: orderDirty, locked: orderLocked, canSave: canSaveOrder, rows: displayedTicketTypes,
} = typeOrdering;
const draggedTypeId = ref<string | null>(null);
const orderAnnouncement = ref("");
const orderPanel = ref<HTMLElement | null>(null);
function setOrderPanel(element: unknown) {
  orderPanel.value = element instanceof HTMLElement ? element : null;
}

async function focusOrderHandle(id?: string) {
  await nextTick();
  const handles = orderPanel.value?.querySelectorAll<HTMLButtonElement>("[data-order-handle]");
  const handle = id ? Array.from(handles ?? []).find(button => button.dataset.orderHandle === id) : handles?.[0];
  handle?.focus();
}

async function beginTypeOrder(eventId: string) {
  if (await typeOrdering.load(eventId)) {
    orderAnnouncement.value = t("tickets.order_hint");
    await focusOrderHandle();
  }
}

function moveTypeOrder(id: string, destination: number) {
  if (!typeOrdering.move(id, destination)) return;
  const type = eventTicketTypes.value.find(item => item.id === id);
  orderAnnouncement.value = t("tickets.order_moved", { name: type?.name, position: destination + 1, count: displayedTicketTypes.value.length });
  void focusOrderHandle(id);
}

function startTypeDrag(event: DragEvent, id: string) {
  if (!orderingTypes.value || savingOrder.value || loadingOrder.value) {
    event.preventDefault();
    return;
  }
  draggedTypeId.value = id;
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", id);
  }
}

function dropTypeOrder(destination: number) {
  if (draggedTypeId.value) moveTypeOrder(draggedTypeId.value, destination);
  draggedTypeId.value = null;
}

async function saveTypeOrder() {
  if (await typeOrdering.save()) {
    orderAnnouncement.value = t("tickets.order_saved");
    showSuccess(t("tickets.order_saved"));
    await nextTick();
    orderPanel.value?.querySelector<HTMLButtonElement>("[data-edit-order]")?.focus();
  }
}

async function cancelTypeOrder() {
  typeOrdering.cancel();
  draggedTypeId.value = null;
  orderAnnouncement.value = "";
  await nextTick();
  orderPanel.value?.querySelector<HTMLButtonElement>("[data-edit-order]")?.focus();
}

const bookingDirty = ref(false);
const bookingSaving = ref(false);

function updateBookingState(dirty: boolean, saving: boolean) {
  bookingDirty.value = dirty;
  bookingSaving.value = saving;
}
function allowBookingNavigation() {
  return !bookingSaving.value && (!bookingDirty.value || window.confirm(t("tickets.booking.editor.leave")));
}
function selectTab(tab: typeof activeTab.value, eventId: string) {
  if (tab === activeTab.value || !allowBookingNavigation()) return;
  activeTab.value = tab;
  if (tab === "tickets") loadTicketsIfNeeded(eventId);
}

function allowOrderNavigation() {
  if (!allowBookingNavigation()) return false;
  if (loadingOrder.value || savingOrder.value) return false;
  const allowed = !orderingTypes.value || !orderDirty.value || window.confirm(t("tickets.order_discard_confirm"));
  if (allowed) typeOrdering.cancel();
  return allowed;
}
if (inject(routerKey, null)) {
  onBeforeRouteLeave(() => allowOrderNavigation());
  onBeforeRouteUpdate(() => allowOrderNavigation());
}
function protectOrderDraft(event: BeforeUnloadEvent) {
  if (bookingDirty.value || bookingSaving.value || orderDirty.value || loadingOrder.value || savingOrder.value) {
    event.preventDefault();
    event.returnValue = "";
  }
}


// Tickets tab
const eventTickets = ref<Ticket[]>([]);
const loadingTickets = ref(false);
const ticketSearch = ref("");
let searchTimeout: ReturnType<typeof setTimeout> | null = null;

// Ticket type form
const showTicketTypeForm = ref(false);
const ticketTypeFormEventId = ref<string | null>(null);
const editingTicketType = ref<TicketType | null>(null);
const submittingTT = ref(false);
const ttForm = ref({
  name: "",
  price: null as number | null,
  description: "",
  quantity: null as number | null,
  isDefault: false,
});

// ── Helpers ─────────────────────────────────────

function clearMessages() {
  flashStore.clear();
}

function showSuccess(msg: string) {
  flashStore.success(msg);
}

function showError(msg: string) {
  flashStore.error(msg);
}

function formatDate(dateStr: string): string {
  try {
    return new Intl.DateTimeFormat(undefined, {
      dateStyle: "medium",
      timeStyle: "short",
    }).format(new Date(dateStr));
  } catch {
    return dateStr;
  }
}

/** Pre-fills subject/body for new events (BTCPay SatoshiTickets tokens in body). */
function applyNewEventEmailDefaults() {
  eventForm.value.emailSubject = t("tickets.email_default_subject");
  eventForm.value.emailBody = t("tickets.email_default_body", {
    name: "{{Name}}",
    title: "{{Title}}",
    location: "{{Location}}",
    eventDate: "{{EventDate}}",
    description: "{{Description}}",
  });
  showEmailSettings.value = true;
}

function shortTicketNumber(ticketNumber: string): string {
  const parts = ticketNumber.split("-");
  return parts.length > 1 ? parts[parts.length - 1] : ticketNumber;
}

function resetForm() {
  eventFormStoreId = null;
  storeTimeZoneCandidate = null;
  eventForm.value = {
    title: "",
    description: "",
    eventType: "Physical",
    timeZone: "",
    location: "",
    startDate: "",
    endDate: "",
    currency: "",
    redirectUrl: "",
    emailSubject: "",
    emailBody: "",
    hasMaximumCapacity: false,
    maximumEventCapacity: null,
    eventLogoUrl: "",
    eventLogoFileId: "",
    bundledRaffleId: "",
    bundledRaffleTicketsPerAdmission: 0,
  };
  editingEvent.value = null;
  timeBaseline.value = { startDate: "", endDate: "" };
  timeFieldErrors.value = {};
  showEmailSettings.value = false;
  imagePreview.value = null;
  pendingImageFile.value = null;
  pendingImageRemoval.value = false;
}

function cancelForm() {
  resetForm();
  showCreateForm.value = false;
}
function goBack() {
  if (orderLocked.value) { showError(t("tickets.order_finish_first")); return; }
  window.history.back();
}

function onCreateEventClick() {
  if (orderLocked.value) { showError(t("tickets.order_finish_first")); return; }
  if (props.eventLimit != null && events.value.length >= props.eventLimit) {
    showUpgradeModal.value = true;
    return;
  }
  if (!allowBookingNavigation()) return;
  const opening = !showCreateForm.value;
  if (opening) resetForm();
  showCreateForm.value = !showCreateForm.value;
  expandedEventId.value = null;
  if (opening) {
    eventFormStoreId = requireStoreId();
    storeTimeZoneCandidate = { storeId: eventFormStoreId, zone: props.store?.timezone || "" };
    void loadEventTimeZones();
    applyNewEventEmailDefaults();
  }
}

// ── Image Upload ────────────────────────────────

async function onEventImageChange(e: Event) {
  const input = e.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file) return;

  if (!["image/jpeg", "image/png", "image/gif", "image/webp"].includes(file.type) || file.size > 2 * 1024 * 1024) {
    showError(t("tickets.image_requirements"));
    input.value = "";
    return;
  }

  // Keep the selected image until Save succeeds, so a failed upload can be retried.
  pendingImageFile.value = file;
  pendingImageRemoval.value = false;
  const reader = new FileReader();
  reader.onload = (ev) => {
    if (pendingImageFile.value === file) {
      imagePreview.value = ev.target?.result as string;
    }
  };
  reader.readAsDataURL(file);
  input.value = "";
}

function clearEventImage() {
  if (submitting.value) return;
  // Stage removal just like replacement: Cancel must preserve the saved image.
  pendingImageRemoval.value = !!editingEvent.value?.id;
  pendingImageFile.value = null;
  eventForm.value.eventLogoUrl = "";
  eventForm.value.eventLogoFileId = "";
  imagePreview.value = null;
}


function resetTicketTypeForm() {
  ttForm.value = {
    name: "",
    price: null,
    description: "",
    quantity: null,
    isDefault: false,
  };
  editingTicketType.value = null;
}

function cancelTicketTypeForm() {
  resetTicketTypeForm();
  showTicketTypeForm.value = false;
  ticketTypeFormEventId.value = null;
}

function openTicketTypeForm(eventId: string) {
  if (orderLocked.value) return;
  resetTicketTypeForm();
  // Only the first ticket type for an event should be default
  ttForm.value.isDefault = eventTicketTypes.value.length === 0;
  ticketTypeFormEventId.value = eventId;
  showTicketTypeForm.value = true;
}

// ── Data Loading ────────────────────────────────

async function loadEvents() {
  if (!props.store || orderLocked.value || !allowBookingNavigation()) return;
  loadingEvents.value = true;
  clearMessages();
  try {
    events.value = await ticketsStore.fetchEvents(requireStoreId());
  } catch (err: unknown) {
    showError(getApiErrorMessage(err, t("common.error")));
  } finally {
    loadingEvents.value = false;
  }
}

async function loadTicketTypes(eventId: string) {
  loadingTicketTypes.value = true;
  try {
    eventTicketTypes.value = await ticketsStore.fetchTicketTypes(
      requireStoreId(),
      eventId,
    );
  } catch (rawError) {
    const err = asApiError(rawError);
    eventTicketTypes.value = [];
    showError(
      err?.response?.data?.message ||
        err?.message ||
        "Failed to load ticket types",
    );
  } finally {
    loadingTicketTypes.value = false;
  }
}

// ── Expand / Collapse ───────────────────────────

function toggleExpandEvent(event: TicketEvent) {
  if (!allowBookingNavigation()) return;
  if (orderLocked.value) { showError(t("tickets.order_finish_first")); return; }
  typeOrdering.cancel();
  if (expandedEventId.value === event.id) {
    expandedEventId.value = null;
    eventTicketTypes.value = [];
    eventTickets.value = [];
    ticketSearch.value = "";
    activeTab.value = "types";
    cancelTicketTypeForm();
  } else {
    expandedEventId.value = event.id;
    activeTab.value = "types";
    eventTickets.value = [];
    ticketSearch.value = "";
    cancelTicketTypeForm();
    loadTicketTypes(event.id);
  }
}

// ── Event Actions ───────────────────────────────

async function handleSubmitEvent() {
  submitting.value = true;
  clearMessages();

  try {
    timeFieldErrors.value = {};
    if (eventFormStoreId !== requireStoreId()) {
      showError(t("common.error"));
      return;
    }
    if (eventForm.value.eventType === "Physical") {
      if (loadingTimeZones.value || timeZonesStoreId !== requireStoreId() || eventTimeZones.value.length === 0) {
        showError(t(timeZonesError.value === "upgrade" ? "tickets.event_time_zone_upgrade" : "tickets.event_time_zone_load_error"));
        return;
      }
      if (!eventForm.value.timeZone || !eventTimeZones.value.includes(eventForm.value.timeZone) || !supportsEventTimeZone(eventForm.value.timeZone)) {
        timeFieldErrors.value.timeZone = t("tickets.event_time_zone_choose");
        document.getElementById("ticket-event-time-zone")?.focus();
        return;
      }
      if (!eventForm.value.startDate) {
        timeFieldErrors.value.startLocal = t("tickets.event_time_start_required");
        document.getElementById("ticket-event-start-local")?.focus();
        return;
      }
    }
    const submittedTimes = currentTimeDraft();
    const data: TicketEventWrite = {
      title: eventForm.value.title,
      eventType: eventForm.value.eventType,
      ...eventDatePayload(submittedTimes, eventForm.value.eventType, eventForm.value.timeZone, !!editingEvent.value),
      hasMaximumCapacity: eventForm.value.hasMaximumCapacity,
    };
    if (eventForm.value.description)
      data.description = eventForm.value.description;
    if (eventForm.value.location) data.location = eventForm.value.location;
    if (eventForm.value.currency) data.currency = eventForm.value.currency;
    if (eventForm.value.redirectUrl)
      data.redirectUrl = eventForm.value.redirectUrl;
    if (eventForm.value.emailSubject)
      data.emailSubject = eventForm.value.emailSubject;
    if (eventForm.value.emailBody) data.emailBody = eventForm.value.emailBody;
    if (
      eventForm.value.hasMaximumCapacity &&
      eventForm.value.maximumEventCapacity
    )
      data.maximumEventCapacity = eventForm.value.maximumEventCapacity;
    // Image changes use the scoped logo endpoint. An omitted image in an older
    // provider response must never be interpreted as a request to remove it.

    const bundlePer = Math.max(
      0,
      Number(eventForm.value.bundledRaffleTicketsPerAdmission) || 0,
    );
    data.bundledRaffleTicketsPerAdmission = bundlePer;
    if (bundlePer > 0) {
      if (!eventForm.value.bundledRaffleId) {
        showError(t("tickets.raffle_bundle_select_required"));
        submitting.value = false;
        return;
      }
      data.bundledRaffleId = eventForm.value.bundledRaffleId;
    } else {
      data.bundledRaffleId = null;
    }

    const wasEditing = !!editingEvent.value;
    const savedEvent = editingEvent.value
      ? await ticketsStore.updateEvent(requireStoreId(), editingEvent.value.id, data)
      : await ticketsStore.createEvent(requireStoreId(), data);

    // Retain the newly created ID before uploading: retrying Save must update the
    // same event rather than create a duplicate after a partial success.
    if (savedEvent?.id) {
      editingEvent.value = savedEvent;
      timeBaseline.value = { startDate: submittedTimes.startDate, endDate: submittedTimes.endDate };
      if (!wasEditing) {
        // Keep the persisted creation visible even if the follow-up refresh fails.
        events.value = [savedEvent, ...events.value.filter((event) => event.id !== savedEvent.id)];
      }
    }
    if (pendingImageFile.value || pendingImageRemoval.value) {
      uploadingImage.value = true;
      try {
        const eventId = editingEvent.value?.id;
        if (!eventId) throw new Error(t("common.error"));
        if (pendingImageFile.value) {
          const formData = new FormData();
          formData.append("file", pendingImageFile.value);
          const response = await api.post(
            `/stores/${requireStoreId()}/tickets/events/${eventId}/logo`,
            formData,
          );
          const uploaded = response.data?.data;
          if (!uploaded?.eventLogoUrl) throw new Error(t("common.error"));
          eventForm.value.eventLogoFileId = uploaded.eventLogoFileId ?? "";
          eventForm.value.eventLogoUrl = uploaded.eventLogoUrl;
          pendingImageFile.value = null;
        } else {
          await api.delete(`/stores/${requireStoreId()}/tickets/events/${eventId}/logo`);
          pendingImageRemoval.value = false;
        }
      } catch {
        // Refresh persisted creations before showing the error: loading clears messages.
        if (!wasEditing) await loadEvents();
        showError(t("tickets.event_saved_image_failed"));
        return;
      } finally {
        uploadingImage.value = false;
      }
    }
    showSuccess(t(wasEditing ? "tickets.event_updated" : "tickets.event_created"));
    cancelForm();
    await loadEvents();
  } catch (rawError) {
    if (rawError instanceof RangeError) {
      timeFieldErrors.value.startLocal = t("tickets.event_time_error_invalid");
      showError(t("tickets.event_time_validation_failed"));
      return;
    }
    if (showEventTimeErrors(rawError)) return;
    const err = asApiError(rawError);
    if (err.response?.data?.code === "ticket_event_timezone_unsupported") {
      timeZonesError.value = "upgrade";
      eventTimeZones.value = [];
      timeZonesStoreId = null;
      showError(t("tickets.event_time_zone_upgrade"));
      return;
    }
    const msg =
      err?.response?.data?.message ||
      (Array.isArray(err?.response?.data)
        ? err.response.data.map((entry) => (entry as { message?: string }).message ?? "").filter(Boolean).join(", ")
        : "") ||
      err?.message ||
      "Failed to save event";
    showError(msg);
  } finally {
    submitting.value = false;
  }
}

function handleEditEvent(event: TicketEvent) {
  if (!allowBookingNavigation()) return;
  if (orderLocked.value) { showError(t("tickets.order_finish_first")); return; }
  eventFormStoreId = requireStoreId();
  storeTimeZoneCandidate = null;
  let initialTimes: ReturnType<typeof eventTimeDraft>;
  try { initialTimes = eventTimeDraft(event); } catch { showError(t("tickets.event_time_error_invalid")); return; }
  timeBaseline.value = { startDate: initialTimes.startDate, endDate: initialTimes.endDate };
  timeFieldErrors.value = {};
  editingEvent.value = event;
  eventForm.value = {
    title: event.title,
    description: event.description || "",
    eventType: event.eventType || "Physical",
    timeZone: event.timeZone || "",
    location: event.location || "",
    startDate: initialTimes.startDate,
    endDate: initialTimes.endDate,
    currency: event.currency || "",
    redirectUrl: event.redirectUrl || "",
    emailSubject: event.emailSubject || "",
    emailBody: event.emailBody || "",
    hasMaximumCapacity: event.hasMaximumCapacity || false,
    maximumEventCapacity: event.maximumEventCapacity || null,
    eventLogoUrl: event.eventLogoUrl || event.logoUrl || "",
    eventLogoFileId: event.eventLogoFileId || "",
    bundledRaffleId: event.bundledRaffleId || "",
    bundledRaffleTicketsPerAdmission:
      event.bundledRaffleTicketsPerAdmission ?? 0,
  };
  void loadEventTimeZones();
  imagePreview.value = null;
  pendingImageFile.value = null;
  pendingImageRemoval.value = false;
  if (event.emailSubject || event.emailBody) showEmailSettings.value = true;
  showCreateForm.value = true;
  expandedEventId.value = null;
  nextTick(() =>
    eventFormRef.value?.scrollIntoView({ behavior: "smooth", block: "start" }),
  );
}

async function handleToggleEvent(event: TicketEvent) {
  if (orderLocked.value) { showError(t("tickets.order_finish_first")); return; }
  if (event.eventState === "Active" && (event.ticketsSold ?? 0) > 0) {
    showError(t("tickets.cannot_deactivate_event_with_sold_tickets"));
    return;
  }
  clearMessages();
  try {
    const toggled = await ticketsStore.toggleEvent(requireStoreId(), event.id);
    // Determine new state from response; fall back to optimistic flip when plugin returns empty (204)
    const newState: "Active" | "Disabled" =
      toggled?.eventState ??
      (event.eventState === "Active" ? "Disabled" : "Active");
    // Update in-place - do NOT call loadEvents() because most plugin builds omit
    // disabled events from the list endpoint even when includeInactive=true is sent,
    // which would cause the event to disappear right after being disabled.
    const idx = events.value.findIndex((e) => e.id === event.id);
    if (idx !== -1) {
      events.value[idx] = {
        ...events.value[idx],
        ...(toggled && !Array.isArray(toggled) ? toggled : {}),
        eventState: newState,
      };
    }
    showSuccess(
      event.eventState === "Active"
        ? t("tickets.event_disabled")
        : t("tickets.event_activated"),
    );
  } catch (rawError) {
    const err = asApiError(rawError);
    showError(
      err?.response?.data?.message || err?.message || "Failed to toggle event",
    );
  }
}

async function handleDeleteEvent(event: TicketEvent) {
  if (orderLocked.value) { showError(t("tickets.order_finish_first")); return; }
  if ((event.ticketsSold ?? 0) > 0) {
    showError(t("tickets.cannot_delete_event_with_sold_tickets"));
    return;
  }
  if (bookingSaving.value || (expandedEventId.value === event.id && !allowBookingNavigation())) return;
  if (!confirm(t("tickets.delete_confirm", { title: event.title }))) return;
  clearMessages();
  try {
    await ticketsStore.deleteEvent(requireStoreId(), event.id);
    events.value = events.value.filter(item => item.id !== event.id);
    if (expandedEventId.value === event.id) {
      expandedEventId.value = null;
      await nextTick();
    }
    await loadEvents();
    showSuccess(t("tickets.event_deleted"));
  } catch (rawError) {
    const err = asApiError(rawError);
    showError(
      err?.response?.data?.message || err?.message || "Failed to delete event",
    );
  }
}

// ── Ticket Type Actions ─────────────────────────

async function handleSubmitTicketType(eventId: string) {
  submittingTT.value = true;
  clearMessages();

  const data: Partial<TicketType> = {
    name: ttForm.value.name,
    price: ttForm.value.price ?? 0,
    isDefault: !!ttForm.value.isDefault,
  };
  if (ttForm.value.description) data.description = ttForm.value.description;
  const q = ttForm.value.quantity;
  if (q != null && Number(q) > 0) data.quantity = Number(q);

  try {
    if (editingTicketType.value) {
      await ticketsStore.updateTicketType(
        requireStoreId(),
        eventId,
        editingTicketType.value.id,
        data,
      );
      showSuccess(t("tickets.ticket_type_updated"));
    } else {
      await ticketsStore.createTicketType(requireStoreId(), eventId, data);
      showSuccess(t("tickets.ticket_type_created"));
    }
    cancelTicketTypeForm();
    await loadTicketTypes(eventId);
  } catch (rawError) {
    const err = asApiError(rawError);
    const msg =
      err?.response?.data?.message ||
      (Array.isArray(err?.response?.data)
        ? err.response.data.map((entry) => (entry as { message?: string }).message ?? "").filter(Boolean).join(", ")
        : "") ||
      err?.message ||
      "Failed to save ticket type";
    showError(msg);
  } finally {
    submittingTT.value = false;
  }
}

const UNLIMITED_QUANTITY = 999999;

function handleEditTicketType(eventId: string, tt: TicketType) {
  if (orderLocked.value) return;
  editingTicketType.value = tt;
  const q = tt.quantity;
  ttForm.value = {
    name: tt.name,
    price: tt.price,
    description: tt.description || "",
    quantity: q != null && q > 0 && q < UNLIMITED_QUANTITY ? q : null,
    isDefault: tt.isDefault,
  };
  ticketTypeFormEventId.value = eventId;
  showTicketTypeForm.value = true;
}

async function handleToggleTicketType(eventId: string, tt: TicketType) {
  if (mutatingTicketType.value || orderLocked.value) return;
  mutatingTicketType.value = true;
  clearMessages();
  try {
    await ticketsStore.toggleTicketType(requireStoreId(), eventId, tt.id);
    await loadTicketTypes(eventId);
    showSuccess(
      tt.ticketTypeState === "Active"
        ? t("tickets.ticket_type_disabled")
        : t("tickets.ticket_type_activated"),
    );
  } catch (rawError) {
    const err = asApiError(rawError);
    showError(
      err?.response?.data?.message ||
        err?.message ||
        "Failed to toggle ticket type",
    );
  } finally {
    mutatingTicketType.value = false;
  }
}

async function handleDeleteTicketType(eventId: string, tt: TicketType) {
  if (mutatingTicketType.value || orderLocked.value) return;
  if (!confirm(t("tickets.delete_ticket_type_confirm", { name: tt.name })))
    return;
  mutatingTicketType.value = true;
  clearMessages();
  try {
    await ticketsStore.deleteTicketType(requireStoreId(), eventId, tt.id);
    await loadTicketTypes(eventId);
    showSuccess(t("tickets.ticket_type_deleted"));
  } catch (rawError) {
    const err = asApiError(rawError);
    showError(
      err?.response?.data?.message ||
        err?.message ||
        "Failed to delete ticket type",
    );
  } finally {
    mutatingTicketType.value = false;
  }
}

// ── Tickets Actions ─────────────────────────────

async function loadTickets(eventId: string, search?: string) {
  loadingTickets.value = true;
  try {
    eventTickets.value = await ticketsStore.fetchTickets(
      requireStoreId(),
      eventId,
      search || undefined,
    );
  } catch (rawError) {
    const err = asApiError(rawError);
    eventTickets.value = [];
    showError(
      err?.response?.data?.message || err?.message || "Failed to load tickets",
    );
  } finally {
    loadingTickets.value = false;
  }
}

function loadTicketsIfNeeded(eventId: string) {
  if (eventTickets.value.length === 0 && !loadingTickets.value) {
    loadTickets(eventId, ticketSearch.value || undefined);
  }
}

function debouncedSearchTickets(eventId: string) {
  if (searchTimeout) clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    loadTickets(eventId, ticketSearch.value || undefined);
  }, 400);
}

async function handleResendTicketEmail(eventId: string, ticket: Ticket) {
  if (!ticket.orderId) {
    showError(t("tickets.resend_missing_order"));
    return;
  }
  resendingTicketId.value = ticket.id;
  try {
    await ticketsStore.sendReminder(
      requireStoreId(),
      eventId,
      ticket.orderId,
      ticket.id,
    );
    showSuccess(t("tickets.resend_success"));
  } catch (err: unknown) {
    const e = err as {
      response?: { status?: number; data?: { message?: string } };
      message?: string;
    };
    const message =
      e.response?.status === 422
        ? e.response?.data?.message || t("tickets.resend_smtp_not_configured")
        : e.response?.data?.message || e.message || t("tickets.resend_failed");
    showError(message);
  } finally {
    resendingTicketId.value = null;
  }
}

async function handleCheckIn(eventId: string, ticket: Ticket) {
  if (
    !confirm(
      t("tickets.checkin_confirm", {
        name: `${ticket.firstName} ${ticket.lastName}`,
        number: ticket.ticketNumber,
      }),
    )
  )
    return;
  clearMessages();
  try {
    await ticketsStore.checkInTicket(
      requireStoreId(),
      eventId,
      ticket.ticketNumber,
    );
    showSuccess(t("tickets.checkin_success", { number: ticket.ticketNumber }));
    await loadTickets(eventId, ticketSearch.value || undefined);
  } catch (rawError) {
    const err = asApiError(rawError);
    showError(
      err?.response?.data?.message ||
        err?.message ||
        "Failed to check in ticket",
    );
  }
}

function getPanelCheckInUrl(event: TicketEvent): string {
  const path = `/stores/${requireStoreId()}/ticket-check-in/${event.id}`;
  return typeof window !== "undefined"
    ? `${window.location.origin}${path}`
    : path;
}

const checkInQrUrl = computed(() => {
  if (showCheckInQrEventId.value == null) return "";
  const event = events.value.find((e) => e.id === showCheckInQrEventId.value);
  return event ? getPanelCheckInUrl(event) : "";
});

function exportTicketsCsv(event: TicketEvent) {
  if (eventTickets.value.length === 0) return;

  const headers = [
    "Purchase Date",
    "Ticket Number",
    "First Name",
    "Last Name",
    "Email",
    "Ticket Tier",
    "Amount",
    "Currency",
    "Attended Event",
  ];

  const escCsv = (val: string) => {
    if (val.includes(",") || val.includes('"') || val.includes("\n")) {
      return `"${val.replace(/"/g, '""')}"`;
    }
    return val;
  };

  const formatCsvDate = (dateStr: string): string => {
    try {
      const d = new Date(dateStr);
      const pad = (n: number) => n.toString().padStart(2, "0");
      return `${pad(d.getMonth() + 1)}/${pad(d.getDate())}/${d.getFullYear().toString().slice(-2)} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
    } catch {
      return dateStr;
    }
  };

  const rows = eventTickets.value.map((ticket) => [
    formatCsvDate(ticket.createdAt),
    escCsv(shortTicketNumber(ticket.ticketNumber)),
    escCsv(ticket.firstName),
    escCsv(ticket.lastName),
    escCsv(ticket.email),
    escCsv(ticket.ticketTypeName),
    `${ticket.amount} ${event.currency || ""}`.trim(),
    escCsv(event.currency || ""),
    ticket.checkedIn ? "True" : "False",
  ]);

  const csvContent = [
    headers.join(","),
    ...rows.map((r: string[]) => r.join(",")),
  ].join("\n");
  const blob = new Blob(["\uFEFF" + csvContent], {
    type: "text/csv;charset=utf-8;",
  });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = `tickets-${event.title.replace(/[^a-zA-Z0-9]/g, "_")}-${new Date().toISOString().slice(0, 10)}.csv`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

// ── Lifecycle ───────────────────────────────────
async function loadRaffleBundleOptions() {
  if (!props.store) return;
  try {
    raffleBundleAvailable.value = await rafflesStore.fetchAvailability(
      requireStoreId(),
    );
    if (raffleBundleAvailable.value) {
      await rafflesStore.fetchRaffles(requireStoreId());
    }
  } catch {
    raffleBundleAvailable.value = false;
  }
}

onMounted(() => {
  loadEvents();
  loadRaffleBundleOptions();
  window.addEventListener("beforeunload", protectOrderDraft);
});
onBeforeUnmount(() => window.removeEventListener("beforeunload", protectOrderDraft));
</script>

<style scoped>
.input-field {
  @apply block w-full px-4 py-2 bg-gray-900 border border-gray-600 rounded-xl text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all;
}
.input-field-sm {
  @apply block w-full px-3 py-2 text-sm bg-gray-900 border border-gray-600 rounded-lg text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all;
}
.btn-primary {
  @apply inline-flex items-center px-6 py-2 border border-transparent text-sm font-medium rounded-xl text-white bg-indigo-600 hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 shadow-lg shadow-indigo-600/20 disabled:opacity-50 disabled:cursor-not-allowed transition-all hover:scale-105;
}
.bg-gray-850 {
  background-color: rgb(30 32 38);
}
</style>
