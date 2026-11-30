<template>
  <div class="payment-method-selector">
    <!-- Loading State -->
    <div v-if="loading" class="flex justify-center py-8" role="status" aria-label="Loading payment methods">
      <div class="h-10 w-10 animate-spin rounded-full border-2 border-secondary-200 border-t-accent-500"></div>
    </div>

    <!-- Error State -->
    <div v-if="error" class="mb-4 flex items-start gap-2 rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-body text-error-700" role="alert">
      <Icon name="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0" aria-hidden="true" />
      <span>{{ error }}</span>
    </div>

    <!-- Payment Rails -->
    <div v-if="!loading && rails" class="space-y-3" role="radiogroup" aria-label="Payment method">
      <button
        v-for="option in railOptions"
        :key="option.key"
        type="button"
        role="radio"
        :aria-checked="selectedRail === option.key"
        class="group flex w-full items-center gap-4 rounded-xl border bg-white p-4 text-left transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 focus-visible:ring-offset-2"
        :class="selectedRail === option.key
          ? 'border-accent-500 bg-accent-50 shadow-sm ring-1 ring-accent-500'
          : 'border-secondary-200 hover:border-accent-300 hover:bg-secondary-50'"
        @click="selectRail(option.key)"
      >
        <!-- Icon plate -->
        <span
          class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl transition-colors"
          :class="selectedRail === option.key ? 'bg-primary-900 text-accent-300' : 'bg-secondary-100 text-primary-700 group-hover:bg-secondary-200'"
          aria-hidden="true"
        >
          <Icon :name="option.icon" class="h-5 w-5" />
        </span>

        <!-- Name + detail -->
        <span class="min-w-0 flex-1">
          <span class="block font-semibold text-secondary-900">{{ option.name }}</span>
          <span class="block text-body-sm text-secondary-600">{{ option.detail }}</span>
        </span>

        <!-- Fee + timing -->
        <span class="flex flex-shrink-0 flex-col items-end gap-1 text-right">
          <span class="text-body-sm font-medium text-secondary-700">{{ option.feeLabel }}</span>
          <span
            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-micro font-semibold uppercase tracking-wide"
            :class="option.instant ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700'"
          >
            <Icon :name="option.instant ? 'heroicons:bolt' : 'heroicons:clock'" class="h-3 w-3" aria-hidden="true" />
            {{ option.timing }}
          </span>
        </span>

        <!-- Radio indicator -->
        <span
          class="flex h-5 w-5 flex-shrink-0 items-center justify-center rounded-full border-2 transition-colors"
          :class="selectedRail === option.key ? 'border-accent-500 bg-accent-500' : 'border-secondary-300 bg-white'"
          aria-hidden="true"
        >
          <span v-if="selectedRail === option.key" class="h-2 w-2 rounded-full bg-white"></span>
        </span>
      </button>
    </div>

    <!-- Fee Calculation -->
    <div v-if="selectedRail && amount > 0" class="mt-6 rounded-xl border border-secondary-200 bg-secondary-50 p-4">
      <div class="flex items-center justify-between py-1 text-body">
        <span class="text-secondary-600">Order total</span>
        <span class="font-medium text-secondary-900">RM {{ amount.toFixed(2) }}</span>
      </div>
      <div v-if="feeCalculation && feeCalculation.fee !== undefined" class="flex items-center justify-between py-1 text-body">
        <span class="text-secondary-600">Processing fee</span>
        <span class="font-medium text-secondary-900">RM {{ feeCalculation.fee.toFixed(2) }}</span>
      </div>
      <div v-if="feeCalculation && feeCalculation.total !== undefined" class="mt-2 flex items-center justify-between border-t border-secondary-200 pt-3">
        <span class="font-semibold text-secondary-900">You pay</span>
        <span class="text-lg font-bold text-primary-900">RM {{ feeCalculation.total.toFixed(2) }}</span>
      </div>
    </div>

    <!-- Continue Button -->
    <button
      v-if="selectedRail"
      @click="continueToPayment"
      :disabled="loading"
      class="btn-accent mt-6 w-full py-3 text-button"
    >
      Continue with {{ getRailName(selectedRail) }}
      <Icon name="heroicons:arrow-right" class="ml-2 h-4 w-4" aria-hidden="true" />
    </button>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { usePayment } from '~/composables/usePayment'

const props = defineProps({
  amount: {
    type: Number,
    required: true
  },
  currency: {
    type: String,
    default: 'MYR'
  }
})

const emit = defineEmits(['rail-selected'])

// Default payment rails (fallback if API fails) - Define FIRST
const defaultRails = {
  card: {
    name: 'Credit/Debit Card',
    enabled: true,
    fees: {
      percentage: 2.9,
      fixed: 0.50
    }
  },
  fpx: {
    name: 'FPX Online Banking',
    enabled: true,
    fees: {
      percentage: 1.5,
      fixed: 0
    }
  },
  ewallet: {
    name: 'E-Wallet',
    enabled: true,
    fees: {
      percentage: 2.0,
      fixed: 0
    }
  },
  manual_bank_transfer: {
    name: 'Manual Bank Transfer',
    enabled: true,
    fees: {
      percentage: 0,
      fixed: 0
    }
  }
}

const { getPaymentRails, calculateFees, loading, error } = usePayment()

const rails = ref(defaultRails) // Initialize with defaults immediately
const selectedRail = ref(null)

// The rails this checkout offers, in display order (same four as before; the
// checkout page has a payment form for each of these only).
const railOptions = computed(() => {
  const r = rails.value || {}
  const pct = (rail, fallback) => r[rail]?.fees?.percentage ?? fallback
  const fixed = (rail, fallback) => r[rail]?.fees?.fixed ?? fallback
  return [
    r.card && {
      key: 'card', icon: 'heroicons:credit-card', name: r.card.name,
      detail: 'Visa, Mastercard, AMEX',
      feeLabel: `${pct('card', 2.9)}% + RM${Number(fixed('card', 0.5)).toFixed(2)}`,
      instant: true, timing: 'Instant',
    },
    r.fpx && {
      key: 'fpx', icon: 'heroicons:building-library', name: r.fpx.name,
      detail: 'Maybank, CIMB, Public Bank and more',
      feeLabel: `${pct('fpx', 1.5)}%`, instant: true, timing: 'Instant',
    },
    r.ewallet && {
      key: 'ewallet', icon: 'heroicons:device-phone-mobile', name: r.ewallet.name,
      detail: 'TNG, GrabPay, Boost, ShopeePay',
      feeLabel: `${pct('ewallet', 2.0)}%`, instant: true, timing: 'Instant',
    },
    r.manual_bank_transfer && {
      key: 'manual_bank_transfer', icon: 'heroicons:arrows-right-left', name: r.manual_bank_transfer.name,
      detail: 'Transfer to our bank account',
      feeLabel: 'No fees', instant: false, timing: '1–2 days',
    },
  ].filter(Boolean)
})
const feeCalculation = ref(null)

onMounted(async () => {
  console.log('PaymentMethodSelector mounted with amount:', props.amount);
  console.log('Initial rails:', rails.value);
  
  try {
    const response = await getPaymentRails()
    console.log('API response:', response);
    // API returns { success: true, payment_rails: {...} }
    let apiRails = response.payment_rails || response.rails
    
    // Transform API structure to match component expectations
    if (apiRails) {
      // Map manual_bank to manual_bank_transfer
      if (apiRails.manual_bank) {
        apiRails.manual_bank_transfer = apiRails.manual_bank
        delete apiRails.manual_bank
      }
      
      // Transform fee structure from API format to component format
      Object.keys(apiRails).forEach(railKey => {
        const rail = apiRails[railKey]
        if (rail.fee_percentage !== undefined || rail.fee_fixed !== undefined) {
          rail.fees = {
            percentage: rail.fee_percentage || 0,
            fixed: rail.fee_fixed || 0
          }
        }
      })
    }
    
    rails.value = apiRails
    console.log('Payment rails loaded from API:', rails.value);
  } catch (err) {
    console.error('Failed to load payment rails from API, using defaults:', err)
    // Use default rails if API fails
    rails.value = defaultRails
    error.value = null // Clear error to show default options
    console.log('Using default rails:', rails.value);
  }
})

const selectRail = (rail) => {
  selectedRail.value = rail
}

// Manual fee calculation function
const calculateFeesManually = (amount, rail) => {
  const railConfig = rails.value[rail]
  if (!railConfig) return null

  const percentageFee = (amount * railConfig.fees.percentage) / 100
  const fixedFee = railConfig.fees.fixed
  const totalFee = percentageFee + fixedFee
  const total = amount + totalFee

  return {
    fees: {
      percentage_fee: percentageFee,
      fixed_fee: fixedFee,
      total_fee: totalFee
    },
    fee: totalFee,
    total: total,
    subtotal: amount
  }
}

// Calculate fees when rail is selected
watch([selectedRail, () => props.amount], async ([newRail, newAmount]) => {
  if (newRail && newAmount > 0) {
    // The server rejects amounts under RM 1 (gateway minimum); don't send a
    // request that is bound to fail. The checkout page explains the minimum.
    if (newAmount < 1) {
      feeCalculation.value = calculateFeesManually(newAmount, newRail)
      return
    }
    try {
      // Try API calculation first
      feeCalculation.value = await calculateFees(newAmount, props.currency, newRail)
    } catch (err) {
      console.error('Failed to calculate fees via API, calculating manually:', err?.data || err, { amount: newAmount, rail: newRail })
      // Fallback to manual calculation
      feeCalculation.value = calculateFeesManually(newAmount, newRail)
    }
  }
}, { immediate: true })

const getRailName = (rail) => {
  const names = {
    card: 'Card',
    fpx: 'FPX',
    ewallet: 'E-Wallet',
    manual_bank_transfer: 'Bank Transfer'
  }
  return names[rail] || rail
}

const continueToPayment = () => {
  console.log('Emitting rail-selected:', selectedRail.value, feeCalculation.value);
  emit('rail-selected', {
    rail: selectedRail.value,
    feeCalculation: feeCalculation.value
  })
}
</script>

<style scoped>
.payment-option {
  transition: all 0.2s ease;
}

.payment-option:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}
</style>
