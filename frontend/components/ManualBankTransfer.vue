<template>
  <div class="manual-bank-transfer space-y-5">
    <!-- Header -->
    <div class="flex items-center gap-3">
      <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-primary-900 text-accent-300" aria-hidden="true">
        <Icon name="heroicons:arrows-right-left" class="h-5 w-5" />
      </span>
      <div class="min-w-0">
        <h3 class="modal-title text-secondary-900">Manual Bank Transfer</h3>
        <p class="text-body-sm text-secondary-600">No processing fee. Confirmed within 1–2 business days.</p>
      </div>
    </div>

    <!-- Amount -->
    <div class="flex items-center justify-between rounded-xl border border-secondary-200 bg-secondary-50 p-4">
      <span class="text-body text-secondary-600">Amount to transfer</span>
      <span class="text-xl font-bold text-primary-900">RM {{ amount.toFixed(2) }}</span>
    </div>

    <!-- Bank Details (after generating a reference) -->
    <template v-if="bankDetails">
      <!-- Reference Code (most important) -->
      <div class="rounded-xl border-2 border-accent-400 bg-accent-50 p-4">
        <p class="text-micro font-semibold uppercase tracking-wider text-accent-800">Payment reference code</p>
        <div class="mt-2 flex items-center justify-between gap-3 rounded-lg border border-accent-200 bg-white px-3 py-2">
          <code class="truncate text-lg font-bold tracking-wide text-primary-900">{{ bankDetails.reference_code }}</code>
          <button
            @click="copyToClipboard(bankDetails.reference_code)"
            type="button"
            class="btn-primary flex-shrink-0 px-3 py-1.5 text-button"
          >
            <Icon name="heroicons:clipboard-document" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Copy
          </button>
        </div>
        <p class="mt-2 flex items-center gap-1.5 text-body-sm font-medium text-accent-800">
          <Icon name="heroicons:exclamation-triangle" class="h-4 w-4 flex-shrink-0" aria-hidden="true" />
          Put this code in your transfer remarks so we can match your payment.
        </p>
      </div>

      <!-- Bank Account Details -->
      <div class="space-y-3">
        <div v-for="bank in bankDetails.banks" :key="bank.name" class="rounded-xl border border-secondary-200 bg-white p-4">
          <div class="mb-3 flex items-center gap-2">
            <Icon name="heroicons:building-library" class="h-5 w-5 text-accent-600" aria-hidden="true" />
            <h4 class="card-title text-secondary-900">{{ bank.name }}</h4>
          </div>
          <dl class="grid gap-3 sm:grid-cols-2">
            <div>
              <dt class="text-caption text-secondary-500">Account name</dt>
              <dd class="font-medium text-secondary-900">{{ bankDetails.account_name }}</dd>
            </div>
            <div>
              <dt class="text-caption text-secondary-500">Account number</dt>
              <dd class="flex items-center justify-between gap-2">
                <code class="font-semibold text-secondary-900">{{ bank.account_number }}</code>
                <button
                  @click="copyToClipboard(bank.account_number)"
                  type="button"
                  class="inline-flex items-center gap-1 text-button text-accent-700 hover:text-accent-800"
                >
                  <Icon name="heroicons:clipboard-document" class="h-4 w-4" aria-hidden="true" />
                  Copy
                </button>
              </dd>
            </div>
          </dl>
        </div>
      </div>

      <!-- Instructions -->
      <div class="rounded-xl border border-secondary-200 bg-secondary-50 p-4">
        <h4 class="card-title mb-3 flex items-center gap-2 text-secondary-900">
          <Icon name="heroicons:list-bullet" class="h-5 w-5 text-accent-600" aria-hidden="true" />
          How to pay
        </h4>
        <ol class="space-y-2 text-body text-secondary-700">
          <li v-for="(step, i) in transferSteps" :key="i" class="flex gap-3">
            <span class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-primary-900 text-micro font-bold text-accent-300">{{ i + 1 }}</span>
            <span class="pt-0.5">{{ step }}</span>
          </li>
        </ol>
      </div>

      <!-- Upload Payment Proof -->
      <div class="rounded-xl border-2 border-dashed border-secondary-300 bg-white p-6">
        <h4 class="card-title mb-3 text-secondary-900">Upload payment receipt</h4>

        <!-- Preview -->
        <div v-if="proofPreview" class="space-y-2">
          <img :src="proofPreview" alt="Receipt preview" class="max-w-sm rounded-lg border border-secondary-200" />
          <button @click="removeProof" type="button" class="inline-flex items-center gap-1 text-button text-error-600 hover:text-error-700">
            <Icon name="heroicons:trash" class="h-4 w-4" aria-hidden="true" />
            Remove
          </button>
        </div>

        <!-- Upload Input -->
        <div v-else class="text-center">
          <Icon name="heroicons:cloud-arrow-up" class="mx-auto mb-3 h-12 w-12 text-secondary-400" aria-hidden="true" />
          <input
            ref="fileInput"
            type="file"
            accept="image/*,.pdf"
            @change="handleFileSelect"
            class="hidden"
          />
          <button @click="$refs.fileInput.click()" type="button" class="btn-primary px-4 py-2 text-button">
            Choose file
          </button>
          <p class="mt-2 text-caption text-secondary-500">JPG, PNG or PDF, up to 5MB</p>
        </div>
      </div>

      <!-- Error Message -->
      <div v-if="error" class="flex items-start gap-2 rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-body text-error-700" role="alert">
        <Icon name="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0" aria-hidden="true" />
        <span>{{ error }}</span>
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
          @click="uploadProof"
          :disabled="!proofFile || uploading"
          class="btn-accent flex-[2] py-3 text-button"
        >
          <span v-if="!uploading">Submit receipt</span>
          <span v-else class="flex items-center justify-center">
            <svg class="mr-2 h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            Uploading…
          </span>
        </button>
      </div>
    </template>

    <!-- Initial: generate a reference -->
    <template v-else>
      <div class="flex items-start gap-3 rounded-xl border border-secondary-200 bg-secondary-50 p-4">
        <Icon name="heroicons:information-circle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-accent-600" aria-hidden="true" />
        <p class="text-body text-secondary-700">
          Generate your payment reference code to see our bank account details.
        </p>
      </div>

      <!-- Error Message -->
      <div v-if="error" class="flex items-start gap-2 rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-body text-error-700" role="alert">
        <Icon name="heroicons:exclamation-circle" class="mt-0.5 h-5 w-5 flex-shrink-0" aria-hidden="true" />
        <span>{{ error }}</span>
      </div>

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
          @click="generateReference"
          :disabled="processing || disabled"
          :title="disabled ? 'Complete the steps listed below first' : undefined"
          class="btn-accent flex-[2] py-3 text-button"
        >
          <span v-if="!processing">Generate reference code</span>
          <span v-else class="flex items-center justify-center">
            <svg class="mr-2 h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            Generating…
          </span>
        </button>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { usePayment } from '~/composables/usePayment'

const props = defineProps({
  amount: {
    type: Number,
    required: true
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
  // Optional async hook run immediately BEFORE the reference is generated. Used
  // by guest checkout to create the placeholder account first. Returning a
  // falsy value (or throwing) aborts the request.
  beforePay: {
    type: Function,
    default: null
  }
})

const emit = defineEmits(['payment-initiated', 'proof-uploaded', 'back'])

const { initiatePayment, uploadPaymentProof, loading, error } = usePayment()
const { $toast } = useNuxtApp()

const processing = ref(false)
const uploading = ref(false)
const bankDetails = ref(null)

// Numbered steps under the bank details.
const transferSteps = computed(() => {
  const code = bankDetails.value?.reference_code || ''
  return [
    `Transfer exactly RM ${props.amount.toFixed(2)} to one of the accounts above`,
    `Add the reference code ${code} in the transfer remarks`,
    'Save your transaction receipt',
    'Upload the receipt below',
    'We verify and confirm your payment within 1–2 business days',
  ]
})
const transactionId = ref(null)
const proofFile = ref(null)
const proofPreview = ref(null)
const fileInput = ref(null)

const generateReference = async () => {
  if (props.disabled) {
    error.value = 'Please complete the required details above before continuing.'
    return
  }

  processing.value = true
  error.value = null

  try {
    // Guest checkout: the account must exist before /payment/initiate (every
    // transaction needs an owner). A falsy result means "already reported the
    // reason to the user" — stop here.
    if (props.beforePay) {
      const proceed = await props.beforePay()
      if (!proceed) return
    }

    const response = await initiatePayment({
      amount: props.amount,
      currency: 'MYR',
      payment_rail: 'manual_bank',
      description: props.description,
      metadata: props.metadata
    })

    if (response.success) {
      bankDetails.value = response.bank_details
      transactionId.value = response.transaction.transaction_id
      $toast.success('Reference code generated successfully')
      emit('payment-initiated', response.transaction)
    } else {
      throw new Error('Failed to generate reference code')
    }
  } catch (err) {
    console.error('Manual transfer error:', err)
    error.value = err.data?.message || err.message || 'Failed to generate reference code'
    $toast.error(error.value)
  } finally {
    processing.value = false
  }
}

const handleFileSelect = (event) => {
  const file = event.target.files[0]
  if (!file) return

  // Validate file size (5MB max)
  if (file.size > 5 * 1024 * 1024) {
    error.value = 'File size must be less than 5MB'
    return
  }

  // Validate file type
  const validTypes = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf']
  if (!validTypes.includes(file.type)) {
    error.value = 'Invalid file type. Please upload JPG, PNG, or PDF'
    return
  }

  proofFile.value = file
  error.value = null

  // Create preview for images
  if (file.type.startsWith('image/')) {
    const reader = new FileReader()
    reader.onload = (e) => {
      proofPreview.value = e.target.result
    }
    reader.readAsDataURL(file)
  } else {
    proofPreview.value = 'PDF file selected'
  }
}

const removeProof = () => {
  proofFile.value = null
  proofPreview.value = null
  if (fileInput.value) {
    fileInput.value.value = ''
  }
}

const uploadProof = async () => {
  if (!proofFile.value) {
    error.value = 'Please select a receipt to upload'
    return
  }

  uploading.value = true
  error.value = null

  try {
    const response = await uploadPaymentProof(transactionId.value, proofFile.value)

    if (response.success) {
      $toast.success('Receipt uploaded successfully. We will verify your payment soon.')
      emit('proof-uploaded', response.transaction)
    } else {
      throw new Error('Failed to upload receipt')
    }
  } catch (err) {
    console.error('Upload error:', err)
    error.value = err.message || 'Failed to upload receipt'
    $toast.error(error.value)
  } finally {
    uploading.value = false
  }
}

const copyToClipboard = async (text) => {
  try {
    await navigator.clipboard.writeText(text)
    $toast.success('Copied to clipboard')
  } catch (err) {
    console.error('Failed to copy:', err)
    $toast.error('Failed to copy')
  }
}
</script>

<style scoped>
code {
  font-family: 'Courier New', monospace;
}
</style>
