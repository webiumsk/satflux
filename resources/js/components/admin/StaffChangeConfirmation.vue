<template>
  <div v-if="canUsePassword">
    <label
      :for="`${idPrefix}-confirm-password`"
      class="block text-sm font-medium text-gray-300 mb-2"
      >{{ t("admin.user_detail.confirm_password") }}</label
    >
    <input
      :id="`${idPrefix}-confirm-password`"
      v-model="password"
      type="password"
      autocomplete="current-password"
      required
      class="appearance-none block w-full px-4 py-2 border border-gray-600 rounded-lg shadow-sm placeholder-gray-500 text-white bg-gray-700/50 focus:outline-none focus:ring-2 focus:ring-indigo-500 sm:text-sm"
    />
    <p class="text-xs text-gray-400 mt-2">
      {{ t("admin.user_detail.confirm_password_hint") }}
    </p>
  </div>

  <div v-else class="rounded-lg border border-gray-600 bg-gray-700/30 p-4 space-y-3">
    <p class="text-sm text-gray-300">
      {{ t("admin.user_detail.confirm_code_hint") }}
    </p>

    <template v-if="sentTo">
      <p class="text-xs text-gray-400">
        {{ t("admin.user_detail.code_sent", { email: sentTo }) }}
      </p>
      <div>
        <label
          :for="`${idPrefix}-confirm-code`"
          class="block text-sm font-medium text-gray-300 mb-2"
          >{{ t("admin.user_detail.code_label") }}</label
        >
        <input
          :id="`${idPrefix}-confirm-code`"
          v-model="code"
          type="text"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="6"
          pattern="[0-9]{6}"
          required
          class="appearance-none block w-full px-4 py-2 border border-gray-600 rounded-lg shadow-sm placeholder-gray-500 text-white bg-gray-700/50 tracking-widest focus:outline-none focus:ring-2 focus:ring-indigo-500 sm:text-sm"
        />
      </div>
    </template>

    <button
      type="button"
      :disabled="sending"
      class="px-3 py-2 text-sm font-medium rounded-lg text-white bg-gray-600 hover:bg-gray-500 disabled:opacity-50"
      @click="sendCode"
    >
      {{
        sentTo
          ? t("admin.user_detail.resend_code")
          : t("admin.user_detail.send_code")
      }}
    </button>

    <p v-if="sendError" class="text-sm text-red-400">{{ sendError }}</p>
  </div>
</template>

<script setup lang="ts">
import { ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import api from "../../services/api";
import { getApiErrorMessage } from "../../composables/useApiError";

/**
 * Second confirmation for a staff access change (see
 * StaffAccessChangeConfirmation on the server): the admin's password, or -
 * for accounts without one - a code emailed to the admin for exactly the
 * change shown in the form.
 */
const props = defineProps<{
  userId: number | string | null;
  email: string;
  role: string;
  canUsePassword: boolean;
  idPrefix: string;
}>();

const password = defineModel<string>("password", { default: "" });
const code = defineModel<string>("code", { default: "" });

const { t } = useI18n();
const sending = ref(false);
const sentTo = ref("");
const sendError = ref("");

// Bumped whenever the change in the form is edited: a response that belongs
// to an earlier change must not put its code state back.
let changeGeneration = 0;

// A code is bound to the change it was requested for.
watch(
  () => [props.userId, props.email, props.role],
  () => {
    changeGeneration++;
    sentTo.value = "";
    sendError.value = "";
    code.value = "";
  },
);

const sendCode = async () => {
  if (props.userId === null) return;
  const requestedFor = changeGeneration;
  sending.value = true;
  sendError.value = "";
  try {
    const res = await api.post(`/admin/users/${props.userId}/staff-change-code`, {
      email: props.email,
      role: props.role,
    });
    if (requestedFor !== changeGeneration) return;
    code.value = "";
    sentTo.value = res.data?.data?.challenge?.email ?? "";
    if (!sentTo.value) {
      sendError.value = t("admin.user_detail.code_send_failed");
    }
  } catch (e) {
    if (requestedFor !== changeGeneration) return;
    sendError.value = getApiErrorMessage(e, t("admin.user_detail.code_send_failed"));
  } finally {
    // Only one request is ever in flight (the button is disabled meanwhile),
    // so it alone ends the sending state - editing the form must not allow
    // a second send before this one has settled.
    sending.value = false;
  }
};
</script>
