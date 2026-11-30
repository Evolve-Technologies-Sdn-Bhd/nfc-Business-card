<template>
  <div class="fiuu-payment-form">
    <!-- Header: method + what it covers -->
    <div class="flex items-center gap-3">
      <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-primary-900 text-accent-300" aria-hidden="true">
        <Icon :name="railIcon" class="h-5 w-5" />
      </span>
      <div class="min-w-0">
        <h3 class="modal-title text-secondary-900">{{ getPaymentTitle }}</h3>
        <p class="text-body-sm text-secondary-600">{{ railDetail }}</p>
      </div>
    </div>

    <!-- Card brands -->
    <div v-if="paymentRail === 'card'" class="flex items-center gap-2">
      <span v-for="brand in ['Visa', 'Mastercard', 'AMEX']" :key="brand" class="rounded-md border border-secondary-200 bg-white px-2 py-1 text-micro font-bold tracking-wide text-secondary-700">
        {{ brand }}
      </span>
    </div>

    <!-- Secure redirect notice -->
    <div class="flex items-start gap-3 rounded-xl border border-secondary-200 bg-secondary-50 p-4">
      <Icon name="heroicons:lock-closed" class="mt-0.5 h-5 w-5 flex-shrink-0 text-accent-600" aria-hidden="true" />
      <div>
        <p class="font-semibold text-secondary-900">Secure payment via Fiuu</p>
        <p class="mt-0.5 text-body-sm text-secondary-600">
          You'll be taken to Fiuu's secure page to finish paying, then brought back here.
        </p>
      </div>
    </div>

    <!-- Payment Summary -->
    <div class="rounded-xl border border-secondary-200 bg-white p-4">
      <p v-if="description" class="mb-3 text-body-sm font-medium text-secondary-700">{{ description }}</p>
      <div class="flex items-center justify-between py-1 text-body">
        <span class="text-secondary-600">Order total</span>
        <span class="font-medium text-secondary-900">RM {{ amount.toFixed(2) }}</span>
      </div>
      <div class="flex items-center justify-between py-1 text-body">
        <span class="text-secondary-600">Processing fee</span>
        <span class="font-medium text-secondary-900">RM {{ fee.toFixed(2) }}</span>
      </div>
      <div class="mt-2 flex items-center justify-between border-t border-secondary-200 pt-3">
        <span class="font-semibold text-secondary-900">You pay</span>
        <span class="text-xl font-bold text-primary-900">RM {{ total.toFixed(2) }}</span>
      </div>
    </div>

    <!-- Error Message -->
    <div v-if="errorMessage" class="flex items-start gap-2 rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-body text-error-700" role="alert">
      <Icon name="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0" aria-hidden="true" />
      <span>{{ errorMessage }}</span>
    </div>

    <!-- Action Buttons -->
    <div class="flex gap-3">
      <button
        @click="$emit('back')"
        type="button"
        class="btn flex-1 border border-secondary-300 bg-white py-3 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400"
      >
        <Icon name="heroicons:arrow-left" class="mr-2 h-4 w-4" aria-hidden="true" />
        Back
      </button>
      <button
        @click="initiatePayment"
        :disabled="processing || disabled"
        :title="disabled ? 'Complete the steps listed below to enable payment' : undefined"
        class="btn-accent flex-[2] py-3 text-button"
      >
        <span v-if="!processing" class="inline-flex items-center">
          <Icon name="heroicons:lock-closed" class="mr-2 h-4 w-4" aria-hidden="true" />
          Pay RM {{ total.toFixed(2) }}
        </span>
        <span v-else class="flex items-center justify-center">
          <svg class="mr-2 h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
          </svg>
          Redirecting to Fiuu…
        </span>
      </button>
    </div>

    <!-- Hidden form for Fiuu redirect -->
    <form
      v-if="fiuuFormData"
      ref="fiuuForm"
      :action="fiuuRedirectUrl"
      method="POST"
      style="display: none;"
    >
      <input
        v-for="(value, key) in fiuuFormData"
        :key="key"
        type="hidden"
        :name="key"
        :value="value"
      />
    </form>
  </div>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue'
import { usePayment } from '~/composables/usePayment'

const props = defineProps({
  amount: {
    type: Number,
    required: true
  },
  fee: {
    type: Number,
    default: 0
  },
  paymentRail: {
    type: String,
    default: 'card'
  },
  description: {
    type: String,
    default: ''
  },
  metadata: {
    type: Object,
    default: () => ({})
  },
  disabled: {
    type: Boolean,
    default: false
  },
  // Optional async hook run immediately BEFORE the payment request. Used by
  // guest checkout to create the placeholder account first. Returning a falsy
  // value (or throwing) aborts the payment.
  beforePay: {
    type: Function,
    default: null
  }
})

const emit = defineEmits(['payment-success', 'payment-failed', 'back'])

const { initiatePayment: apiInitiatePayment, loading, error } = usePayment()

const processing = ref(false)
const errorMessage = ref(null)
const fiuuFormData = ref(null)
const fiuuRedirectUrl = ref(null)
const fiuuForm = ref(null)

const total = computed(() => props.amount + props.fee)

const getPaymentTitle = computed(() => {
  switch (props.paymentRail) {
    case 'card': return 'Card Payment'
    case 'fpx': return 'FPX Online Banking'
    case 'ewallet': return 'E-Wallet Payment'
    default: return 'Payment'
  }
})

const railIcon = computed(() => ({
  card: 'heroicons:credit-card',
  fpx: 'heroicons:building-library',
  ewallet: 'heroicons:device-phone-mobile',
}[props.paymentRail] || 'heroicons:credit-card'))

const railDetail = computed(() => ({
  card: 'Pay with a debit or credit card',
  fpx: 'Pay from your bank account: Maybank, CIMB, Public Bank, RHB and more',
  ewallet: 'TNG, GrabPay, Boost, ShopeePay',
}[props.paymentRail] || ''))

// Initiate payment and redirect to Fiuu
const initiatePayment = async () => {
  if (props.disabled) {
    errorMessage.value = 'Please complete the required details above before paying.'
    return
  }

  processing.value = true
  errorMessage.value = null
  
  try {
    // Guest checkout: the account must exist before /payment/initiate (every
    // transaction needs an owner). A falsy result means "already reported the
    // reason to the user" — stop here.
    if (props.beforePay) {
      const proceed = await props.beforePay()
      if (!proceed) return
    }

    const response = await apiInitiatePayment({
      amount: total.value,
      payment_rail: props.paymentRail,
      description: props.description,
      metadata: props.metadata
    })
    
    console.log('Payment initiation response:', response)
    
    if (response.success && response.transaction) {
      const transaction = response.transaction
      
      // Check if we have Fiuu redirect data
      const redirectUrl = transaction.payment_url || transaction.redirect_url
      
      if (redirectUrl) {
        // Direct redirect
        console.log('Redirecting to Fiuu:', redirectUrl)
        window.location.href = redirectUrl
      } else {
        // Fallback - payment may have succeeded or needs different handling
        emit('payment-success', transaction)
      }
    } else {
      throw new Error(response.message || 'Failed to initiate payment')
    }
  } catch (err) {
    console.error('Payment initiation failed:', err)
    errorMessage.value = err.data?.message || err.message || 'Payment failed. Please try again.'
    emit('payment-failed', err)
  } finally {
    processing.value = false
  }
}
</script>

<style scoped>
.fiuu-payment-form {
  @apply space-y-4;
}
</style>
