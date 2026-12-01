<!-- components/CardCancelDialog.vue
     "Cancel & request refund" for one paid card in My Cards
     (POST /api/nfc-cards/{id}/cancel). Shown only when the server's
     CardCancellationPolicy says the card qualifies (paid, production not
     started). The team reviews the request; approving it cancels the card. -->
<template>
  <Teleport to="body">
    <Transition name="admin-fade">
      <div v-if="show && card && option" class="admin-dialog-backdrop" @click.self="close">
        <form
          class="admin-dialog flex flex-col"
          role="dialog"
          aria-modal="true"
          aria-labelledby="card-cancel-title"
          style="width: min(34rem, 100%); margin-top: 8vh; max-height: 86vh"
          @submit.prevent="submit"
        >
          <div class="admin-dialog-head">
            <div class="min-w-0">
              <p id="card-cancel-title" class="admin-panel-title">Cancel card &amp; request refund</p>
              <p class="admin-panel-subtitle">
                {{ card.card_owner }} · <span class="font-mono">{{ card.card_id }}</span>
              </p>
            </div>
            <button type="button" class="admin-icon-btn" aria-label="Close" @click="close">
              <Icon name="heroicons:x-mark" class="h-5 w-5" />
            </button>
          </div>

          <div class="admin-panel-body min-h-0 flex-1 space-y-4 overflow-y-auto">
            <div class="rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-body-sm text-success-800">
              <p class="font-semibold">Refund: {{ money(option.refund_amount) }}</p>
              <p class="mt-1">
                Production has not started, so you can cancel for a full refund (Refund Policy §2).
                Production is on hold while our team reviews your request.
              </p>
            </div>

            <div
              v-if="option.plan_ends"
              class="rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-body-sm text-warning-800"
              role="note"
            >
              <p class="font-semibold">Your {{ planLabel }} plan ends too</p>
              <p class="mt-1">
                This card's order includes your {{ planLabel }} plan. If the refund is approved, the plan ends
                and your account moves to Free.
              </p>
            </div>

            <fieldset>
              <legend class="admin-label">Why are you cancelling?</legend>
              <div class="mt-2 space-y-2">
                <label
                  v-for="(label, key) in reasons"
                  :key="key"
                  class="flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2.5 text-body-sm transition"
                  :class="form.reason === key ? 'border-accent-500 bg-accent-50 text-secondary-900' : 'border-secondary-200 text-secondary-700 hover:border-secondary-300'"
                >
                  <input v-model="form.reason" type="radio" name="card-cancel-reason" :value="key" class="h-4 w-4 text-accent-600 focus:ring-accent-500" />
                  {{ label }}
                </label>
              </div>
            </fieldset>

            <div>
              <label class="admin-label" for="card-cancel-notes">
                Details <span v-if="form.reason !== 'other'" class="text-secondary-400">(optional)</span>
              </label>
              <textarea
                id="card-cancel-notes"
                v-model="form.notes"
                rows="3"
                maxlength="1000"
                class="admin-field"
                :placeholder="form.reason === 'other' ? 'Please tell us what happened' : 'Anything that helps us review your request'"
              ></textarea>
            </div>

            <p class="text-body-sm text-secondary-600">
              Approved refunds are processed within 7 working days and go back to your original payment method.
              Your bank may take a further 7 – 14 working days to show it.
            </p>

            <label class="flex items-start gap-3 text-body-sm text-secondary-700">
              <input v-model="form.accept_policy" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
              <span>
                I have read the
                <NuxtLink :to="option.policy_url || '/legal/refund'" target="_blank" class="font-medium text-accent-700 underline">refund policy</NuxtLink>
                and understand this card{{ option.plan_ends ? ` and my ${planLabel} plan` : '' }} will be cancelled if the refund is approved.
              </span>
            </label>

            <p v-if="error" class="rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-body-sm text-error-700" role="alert">{{ error }}</p>
          </div>

          <div class="admin-dialog-foot">
            <button type="button" class="admin-btn admin-btn--ghost" @click="close">Keep my card</button>
            <button type="submit" class="admin-btn admin-btn--primary" :disabled="!canSubmit || submitting">
              <Icon :name="submitting ? 'heroicons:arrow-path' : 'heroicons:paper-airplane'" class="h-4 w-4" :class="{ 'animate-spin': submitting }" />
              {{ submitting ? 'Sending…' : 'Send request' }}
            </button>
          </div>
        </form>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
  show: { type: Boolean, default: false },
  card: { type: Object, default: null },
  option: { type: Object, default: null },
  reasons: {
    type: Object,
    // Same keys as RefundController::REASONS.
    default: () => ({
      duplicate: 'I was charged twice',
      error: 'Payment or order error',
      requested: 'I no longer need it',
      fraudulent: "I didn't make this payment",
      other: 'Other',
    }),
  },
});
const emit = defineEmits(['close', 'submitted']);

const { $api } = useNuxtApp();
const toast = useToast();
const form = reactive({ reason: '', notes: '', accept_policy: false });
const submitting = ref(false);
const error = ref('');

watch(
  () => [props.show, props.card?.id],
  ([visible]) => {
    if (visible) Object.assign(form, { reason: '', notes: '', accept_policy: false }), (error.value = '');
  }
);

const canSubmit = computed(
  () => form.reason && form.accept_policy && (form.reason !== 'other' || form.notes.trim().length > 0)
);
const planLabel = computed(() => {
  const p = String(props.option?.plan_ends || '');
  return p ? p.charAt(0).toUpperCase() + p.slice(1) : '';
});
const money = (v) => new Intl.NumberFormat('en-MY', { style: 'currency', currency: props.option?.currency || 'MYR' }).format(Number(v) || 0);

const close = () => {
  if (!submitting.value) emit('close');
};

const submit = async () => {
  if (!canSubmit.value) return;
  submitting.value = true;
  error.value = '';
  try {
    const response = await $api.post(`/nfc-cards/${props.card.id}/cancel`, {
      reason: form.reason,
      notes: form.notes.trim() || null,
      accept_policy: true,
    });
    toast?.success?.(response?.message || 'Cancellation request sent');
    emit('submitted', response);
    emit('close');
  } catch (e) {
    error.value = e?.data?.message || e?.response?.data?.message || 'The request could not be sent. Please try again.';
  } finally {
    submitting.value = false;
  }
};
</script>
