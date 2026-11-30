<template>
  <div class="min-h-screen flex items-center justify-center bg-secondary-50 px-4 py-12 sm:px-6 lg:px-8">
    <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-black/5">
      <!-- Brass hairline -->
      <div class="h-1 bg-gradient-to-r from-accent-300 via-accent-500 to-accent-700" aria-hidden="true"></div>

      <div class="space-y-6 p-8">
        <div class="text-center">
          <!-- State icon -->
          <div
            class="mx-auto flex h-14 w-14 items-center justify-center rounded-full ring-8"
            :class="isSuccess
              ? 'bg-success-100 text-success-600 ring-success-50'
              : isPending
                ? 'bg-warning-100 text-warning-600 ring-warning-50'
                : 'bg-error-100 text-error-600 ring-error-50'"
            aria-hidden="true"
          >
            <Icon :name="isSuccess ? 'heroicons:check' : isPending ? 'heroicons:clock' : 'heroicons:x-mark'" class="h-7 w-7" />
          </div>

          <h2 class="page-title mt-5 text-secondary-900">{{ heading }}</h2>
          <p class="mt-2 text-body text-secondary-600">{{ subheading }}</p>

          <!-- Fiuu's own reason, so the buyer knows whether to retry or switch method -->
          <div
            v-if="!isSuccess && !isPending && failReason"
            class="mt-5 rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-left text-body text-error-800"
          >
            <p class="flex items-center gap-2 font-semibold">
              <Icon name="heroicons:exclamation-circle" class="h-5 w-5 flex-shrink-0" aria-hidden="true" />
              Reason from the payment gateway
            </p>
            <p class="mt-1">{{ failReason }}<span v-if="failCode" class="text-error-600"> ({{ failCode }})</span></p>
            <p class="mt-2 text-body-sm text-error-700">The payment did not go through. You can try again, or pick another bank or payment method.</p>
          </div>
        </div>

        <!-- Receipt -->
        <dl class="divide-y divide-secondary-200 rounded-xl border border-secondary-200 bg-secondary-50 px-4">
          <div class="flex items-center justify-between gap-4 py-3 text-body">
            <dt class="text-secondary-600">Order ID</dt>
            <dd class="truncate font-medium text-secondary-900">{{ orderId }}</dd>
          </div>
          <div class="flex items-center justify-between gap-4 py-3 text-body">
            <dt class="text-secondary-600">Status</dt>
            <dd>
              <span
                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-caption font-semibold"
                :class="isSuccess ? 'bg-success-100 text-success-700' : isPending ? 'bg-warning-100 text-warning-700' : 'bg-error-100 text-error-700'"
              >{{ status }}</span>
            </dd>
          </div>
          <div class="flex items-center justify-between gap-4 py-3 text-body">
            <dt class="text-secondary-600">Amount</dt>
            <dd class="font-semibold text-primary-900">{{ currency }} {{ amount }}</dd>
          </div>
          <div v-if="tranId" class="flex items-center justify-between gap-4 py-3 text-body">
            <dt class="text-secondary-600">Transaction ID</dt>
            <dd class="font-medium text-secondary-900">{{ tranId }}</dd>
          </div>
        </dl>

        <div class="space-y-3">
          <!-- Success: invoice -->
          <template v-if="isSuccess">
            <button
              @click="downloadInvoice"
              :disabled="isDownloading"
              class="btn w-full border border-secondary-300 bg-white py-3 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400"
            >
              <Icon
                :name="isDownloading ? 'heroicons:arrow-path' : 'heroicons:document-arrow-down'"
                class="mr-2 h-5 w-5 text-accent-600"
                :class="{ 'animate-spin': isDownloading }"
                aria-hidden="true"
              />
              {{ isDownloading ? 'Generating invoice…' : 'Download invoice' }}
            </button>

            <label for="sendEmailCheckbox" class="flex cursor-pointer select-none items-center gap-2 px-1 text-body text-secondary-600">
              <input
                type="checkbox"
                id="sendEmailCheckbox"
                v-model="sendEmail"
                class="h-4 w-4 rounded border-secondary-300 text-primary-600 focus:ring-2 focus:ring-accent-500"
              />
              Email me a copy of this invoice
            </label>
          </template>

          <!-- Failed: offer a straight retry instead of dropping the buyer on the homepage -->
          <button
            v-if="!isSuccess && !isPending"
            @click="navigateTo('/Onboarding/checkout')"
            class="btn-accent w-full py-3 text-button"
          >
            <Icon name="heroicons:arrow-path" class="mr-2 h-4 w-4" aria-hidden="true" />
            Try again
          </button>

          <button
            @click="handleReturn"
            :class="isSuccess || isPending
              ? 'btn-primary w-full py-3 text-button'
              : 'btn w-full border border-secondary-300 bg-white py-3 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400'"
          >
            {{ isSuccess || isPending ? 'Continue' : 'Back to home' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useAuthStore } from '~/stores/auth'

const route = useRoute()
const config = useRuntimeConfig()

const orderId = route.query.order_id
const status = route.query.status
const statusCode = route.query.status_code
const amount = route.query.amount
const currency = route.query.currency
const tranId = route.query.tran_id
const failReason = route.query.reason || ''
const failCode = route.query.error_code || ''

const isSuccess = computed(() => statusCode === '00')
const isPending = computed(() => ['22', '33'].includes(statusCode))

const heading = computed(() =>
  isSuccess.value ? 'Payment successful' : isPending.value ? 'Payment pending' : 'Payment failed'
)
const subheading = computed(() =>
  isSuccess.value
    ? 'Your transaction has been completed successfully.'
    : isPending.value
      ? 'Your bank is still confirming the payment. We will update your order once it clears.'
      : 'There was an issue processing your payment.'
)
const sendEmail = ref(false)
const isDownloading = ref(false)

const downloadInvoice = async () => {
    if (isDownloading.value) return
    
    // Validate transaction data
    if (!orderId || !tranId || !amount || !status) {
        const { $toast } = useNuxtApp()
        $toast.error('Transaction data is missing. Please contact support.')
        return
    }

    // Check if payment was successful
    if (statusCode !== '00') {
        const { $toast } = useNuxtApp()
        $toast.error('Invoice can only be downloaded for successful payments.')
        return
    }

    isDownloading.value = true
    const { $toast } = useNuxtApp()

    try {
        // Get auth token for the request
        const authStore = useAuthStore()
        const token = authStore.token || useCookie('auth-token').value

        // Build the API URL
        const apiBase = config.public.apiBase || 'http://localhost:8000/api'
        const downloadUrl = `${apiBase}/invoices/download-by-order`

        // Make request to generate and download invoice
        const response = await fetch(downloadUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/pdf',
                'Authorization': `Bearer ${token}`
            },
            body: JSON.stringify({
                order_id: orderId,
                send_email: sendEmail.value
            })
        })

        if (!response.ok) {
            // Try to parse error message
            const contentType = response.headers.get('content-type')
            if (contentType && contentType.includes('application/json')) {
                const errorData = await response.json()
                throw new Error(errorData.message || 'Failed to generate invoice')
            }
            throw new Error('Failed to generate invoice')
        }

        // Get the PDF blob
        const blob = await response.blob()
        
        if (!blob || blob.size === 0) {
            throw new Error('Generated invoice is empty')
        }

        // Create download link and trigger download
        const url = window.URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = `Invoice-${orderId}.pdf`
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
        window.URL.revokeObjectURL(url)

        // Show success message
        if (sendEmail.value) {
            $toast.success('Invoice downloaded and sent to your email!')
        } else {
            $toast.success('Invoice downloaded to your computer!')
        }

    } catch (e) {
        console.error('Failed to download invoice', e)
        $toast.error(e.message || 'Unable to download invoice. Please try again later.')
    } finally {
        isDownloading.value = false
    }
}

const handleReturn = async () => {
    const authStore = useAuthStore()
    const { $toast } = useNuxtApp()
    
    // Payment status validation
    if (statusCode === '00' || status === 'Success') {
        // Payment succeeded. Finish the funnel in the one place that owns the
        // outcome — /Onboarding/complete shows the receipt and, for a guest
        // account created at Pay time, the "set your password" step.
        try {
            await authStore.fetchProfile()
        } catch (error) {
            console.error('Failed to refresh user data:', error)
        }
        await navigateTo('/Onboarding/complete?status=paid')
    } else if (['22', 'Pending', 'Processing', '33'].includes(statusCode)) {
        // Payment pending - go to homepage
        navigateTo('/Homepage')
        $toast.info('Your payment is pending. We will notify you once it is confirmed.')
    } else {
        // Payment failed or cancelled - go to homepage
        navigateTo('/Homepage')
        $toast.warning('Payment was not completed. Please try again if needed.')
    }
}
</script>
