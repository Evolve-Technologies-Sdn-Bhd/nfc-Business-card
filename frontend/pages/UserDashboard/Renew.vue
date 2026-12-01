<!-- pages/UserDashboard/Renew.vue -->
<!--
  Renew the account's own plan: the plan price only, no card. Paid through the
  same payment methods as checkout; the server prices it (GET /payment/renewal)
  and, once paid, extends the subscription from the end of the current period.
  There is no automatic charge, so this is how every plan is kept.
-->
<template>
  <div>
    <AdminPageHeader
      eyebrow="Subscription"
      eyebrow-icon="heroicons:arrow-path"
      title="Renew your plan"
      description="Keep your plan, your cards and your profile features for another period."
    />

    <div v-if="loading" class="space-y-3">
      <AdminLoadingState />
    </div>

    <div v-else-if="!quote?.can_renew" class="admin-panel">
      <AdminEmptyState
        icon="heroicons:arrow-path"
        title="There is nothing to renew"
        :description="quote?.reason || 'Your plan could not be loaded. Please try again.'"
      >
        <template #actions>
          <NuxtLink to="/Onboarding/plan" class="admin-btn admin-btn--primary">
            <Icon name="heroicons:sparkles" class="h-4 w-4" />
            Choose a plan
          </NuxtLink>
        </template>
      </AdminEmptyState>
    </div>

    <div v-else-if="paid" class="admin-panel">
      <AdminEmptyState
        icon="heroicons:check-badge"
        :title="paid === 'pending' ? 'We are checking your transfer' : 'Payment received'"
        :description="paid === 'pending'
          ? 'Your plan is renewed as soon as our team confirms the bank transfer. We will notify you.'
          : 'Your plan is being renewed. It can take a moment to show here.'"
      >
        <template #actions>
          <NuxtLink to="/UserDashboard/Settings" class="admin-btn admin-btn--primary">
            View subscription
          </NuxtLink>
        </template>
      </AdminEmptyState>
    </div>

    <div v-else class="grid grid-cols-1 gap-6 lg:grid-cols-2">
      <!-- Summary -->
      <div class="admin-panel space-y-4">
        <h2 class="section-title text-secondary-900">{{ planName }} plan</h2>

        <dl class="space-y-3 text-body">
          <div class="flex justify-between gap-4">
            <dt class="text-secondary-600">Status</dt>
            <dd class="font-semibold text-secondary-900">{{ statusLabel }}</dd>
          </div>
          <div v-if="quote.current_period_end" class="flex justify-between gap-4">
            <dt class="text-secondary-600">{{ hasEnded ? 'Ended on' : 'Ends on' }}</dt>
            <dd class="font-semibold text-secondary-900">{{ formatDate(quote.current_period_end) }}</dd>
          </div>
          <div class="flex justify-between gap-4">
            <dt class="text-secondary-600">After renewing, valid until</dt>
            <dd class="font-semibold text-secondary-900">{{ formatDate(quote.new_period_end) }}</dd>
          </div>
          <div class="flex justify-between gap-4 border-t border-secondary-200 pt-3">
            <dt class="font-semibold text-secondary-900">Total</dt>
            <dd class="stat-value text-primary-600">{{ formatMoney(quote.plan_price) }}</dd>
          </div>
        </dl>

        <p v-if="hasEnded" class="rounded-lg border border-warning-300 bg-warning-50 px-3 py-2 text-body text-warning-900">
          Your plan has ended. Renewing puts your cards and profile back on the {{ planName }} plan straight away.
        </p>
        <p v-else-if="quote.cancelled_at" class="rounded-lg border border-warning-300 bg-warning-50 px-3 py-2 text-body text-warning-900">
          You cancelled this plan. Renewing keeps it and removes the cancellation.
        </p>
        <p v-else class="text-helper">
          Renewing early adds the new period on after your current one, so you lose no days.
        </p>
      </div>

      <!-- Payment -->
      <div class="space-y-6">
        <div v-if="!selectedRail" class="admin-panel">
          <h2 class="section-title text-secondary-900 mb-4">Choose payment method</h2>
          <PaymentMethodSelector :amount="quote.plan_price" currency="MYR" @rail-selected="onRailSelected" />
        </div>

        <div v-else-if="selectedRail === 'manual_bank_transfer'" class="admin-panel">
          <ManualBankTransfer
            :amount="quote.plan_price"
            :description="description"
            :metadata="metadata"
            @proof-uploaded="paid = 'pending'"
            @back="selectedRail = null"
          />
        </div>

        <div v-else class="admin-panel">
          <FiuuPaymentForm
            :amount="quote.plan_price"
            :fee="paymentFee"
            :payment-rail="selectedRail"
            :description="description"
            :metadata="metadata"
            @payment-success="paid = 'paid'"
            @payment-failed="onFailed"
            @back="selectedRail = null"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from "vue";

definePageMeta({
  layout: "user-dashboard",
  middleware: ["auth"],
});

useHead({ title: "Renew your plan" });

const { $api, $toast } = useNuxtApp();

const loading = ref(true);
const quote = ref(null);
const selectedRail = ref(null);
const feeCalculation = ref(null);
const paid = ref(null); // null | "paid" | "pending"

const planName = computed(() => {
  const plan = quote.value?.plan || "";
  return plan.charAt(0).toUpperCase() + plan.slice(1);
});
const hasEnded = computed(() => !["active", "past_due"].includes(quote.value?.status)
  || (quote.value?.current_period_end && new Date(quote.value.current_period_end) <= new Date()));
const statusLabel = computed(() => {
  if (hasEnded.value) return "Ended";
  if (quote.value?.cancelled_at) return "Cancelled, still active";
  return "Active";
});

const description = computed(() => `${planName.value} plan renewal`);
// The server re-prices the renewal and only reads order_kind from this.
const metadata = computed(() => ({ order_kind: "renewal", plan: quote.value?.plan }));

// Same formula the server uses to check the amount (PaymentController).
const paymentFee = computed(() => {
  const calc = feeCalculation.value;
  const pct = Number(calc?.fee_percentage);
  const fixed = Number(calc?.fee_fixed);
  if (Number.isFinite(pct) && Number.isFinite(fixed)) {
    const raw = (Number(quote.value?.plan_price || 0) * pct) / 100 + fixed;
    return Math.round((raw + Number.EPSILON) * 100) / 100;
  }
  return Number(calc?.fees?.total_fee ?? calc?.fee ?? 0);
});

const formatMoney = (amount) =>
  `${quote.value?.currency || "MYR"} ${Number(amount || 0).toFixed(2)}`;
const formatDate = (value) =>
  value ? new Date(value).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" }) : "";

const loadQuote = async () => {
  try {
    const res = await $api.get("/payment/renewal");
    quote.value = res?.data || null;
  } catch (error) {
    console.error("Failed to load renewal:", error);
    quote.value = null;
  } finally {
    loading.value = false;
  }
};

const onRailSelected = ({ rail, feeCalculation: fee }) => {
  selectedRail.value = rail;
  feeCalculation.value = fee;
};

const onFailed = (error) => {
  $toast.error(error?.data?.message || error?.message || "Payment failed. Please try again.");
  selectedRail.value = null;
  // The price or the plan may have changed since the page loaded.
  void loadQuote();
};

onMounted(loadQuote);
</script>
