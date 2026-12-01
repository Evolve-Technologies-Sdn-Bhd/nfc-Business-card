<!-- components/RefundRequestDialog.vue
     Customer refund request for one paid invoice (POST /api/refunds).
     Every request is reviewed by the NFCGo team; the customer is notified of
     the decision. -->
<template>
  <Teleport to="body">
    <Transition name="admin-fade">
      <div v-if="show && invoice" class="admin-dialog-backdrop" @click.self="close">
        <form
          class="admin-dialog flex flex-col"
          role="dialog"
          aria-modal="true"
          aria-labelledby="refund-dialog-title"
          style="width: min(34rem, 100%); margin-top: 8vh; max-height: 86vh"
          @submit.prevent="submit"
        >
          <div class="admin-dialog-head">
            <div class="min-w-0">
              <p id="refund-dialog-title" class="admin-panel-title">Request a refund</p>
              <p class="admin-panel-subtitle">
                Invoice {{ invoice.invoice_number }} · {{ money(invoice.total_amount) }}
              </p>
            </div>
            <button type="button" class="admin-icon-btn" aria-label="Close" @click="close">
              <Icon name="heroicons:x-mark" class="h-5 w-5" />
            </button>
          </div>

          <div class="admin-panel-body min-h-0 flex-1 space-y-4 overflow-y-auto">
            <p class="text-body-sm text-secondary-600">
              Our team reviews every request, usually within 2 working days, and lets you know the decision.
              Approved refunds go back to your original payment method.
            </p>

            <fieldset>
              <legend class="admin-label">Why are you requesting a refund?</legend>
              <div class="mt-2 space-y-2">
                <label
                  v-for="(label, key) in REASONS"
                  :key="key"
                  class="flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2.5 text-body-sm transition"
                  :class="form.reason === key ? 'border-accent-500 bg-accent-50 text-secondary-900' : 'border-secondary-200 text-secondary-700 hover:border-secondary-300'"
                >
                  <input v-model="form.reason" type="radio" name="refund-reason" :value="key" class="h-4 w-4 text-accent-600 focus:ring-accent-500" />
                  {{ label }}
                </label>
              </div>
            </fieldset>

            <div>
              <label class="admin-label" for="refund-notes">
                Details <span v-if="form.reason !== 'other'" class="text-secondary-400">(optional)</span>
              </label>
              <textarea
                id="refund-notes"
                v-model="form.notes"
                rows="3"
                maxlength="1000"
                class="admin-field"
                :placeholder="form.reason === 'other' ? 'Please tell us what happened' : 'Anything that helps us review your request'"
              ></textarea>
              <p class="mt-1 text-right text-caption text-secondary-500">{{ form.notes.length }} / 1,000</p>
            </div>

            <label class="flex items-start gap-3 text-body-sm text-secondary-700">
              <input v-model="form.accept_policy" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
              <span>
                I have read the
                <NuxtLink to="/legal/refund" target="_blank" class="font-medium text-accent-700 underline">refund policy</NuxtLink>.
                Cards that are already printed or shipped may only be partly refundable.
              </span>
            </label>

            <p v-if="error" class="rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-body-sm text-error-700" role="alert">{{ error }}</p>
          </div>

          <div class="admin-dialog-foot">
            <button type="button" class="admin-btn admin-btn--ghost" @click="close">Cancel</button>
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
  invoice: { type: Object, default: null },
});
const emit = defineEmits(['close', 'submitted']);

// Same keys as RefundController::REASONS.
const REASONS = {
  duplicate: 'I was charged twice',
  error: 'Payment or order error',
  requested: 'I no longer need it',
  fraudulent: "I didn't make this payment",
  other: 'Other',
};

const { $api } = useNuxtApp();
const toast = useToast();
const form = reactive({ reason: '', notes: '', accept_policy: false });
const submitting = ref(false);
const error = ref('');

watch(
  () => [props.show, props.invoice?.id],
  ([visible]) => {
    if (visible) Object.assign(form, { reason: '', notes: '', accept_policy: false }), (error.value = '');
  }
);

const canSubmit = computed(
  () => form.reason && form.accept_policy && (form.reason !== 'other' || form.notes.trim().length > 0)
);
const money = (v) => new Intl.NumberFormat('en-MY', { style: 'currency', currency: props.invoice?.currency || 'MYR' }).format(Number(v) || 0);

const close = () => {
  if (!submitting.value) emit('close');
};

const submit = async () => {
  if (!canSubmit.value) return;
  submitting.value = true;
  error.value = '';
  try {
    const response = await $api.post('/refunds', {
      invoice_id: props.invoice.id,
      reason: form.reason,
      notes: form.notes.trim() || null,
      accept_policy: true,
    });
    toast?.success?.(response?.message || 'Refund request sent');
    emit('submitted', response?.refund);
    emit('close');
  } catch (e) {
    error.value = e?.data?.message || e?.response?.data?.message || 'The request could not be sent. Please try again.';
  } finally {
    submitting.value = false;
  }
};
</script>
