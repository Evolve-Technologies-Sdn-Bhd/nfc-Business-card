<!--
  pages/Onboarding/checkout.vue
  The single "Checkout" step of the onboarding funnel
  (replaces pages/UserDashboard/Payment.vue).

  Chrome (top bar + step indicator + "Exit setup") comes from
  layouts/onboarding.vue, so this file only renders the step body: a paper
  panel on the dark "Ink" layout. State (picked plan + card draft) comes from
  useOnboardingFlow — never read sessionStorage directly here.

  This page is NOT a completion point: only /Onboarding/complete calls
  POST /complete-onboarding.
-->
<template>
  <div class="relative">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
      <div
        class="bg-white rounded-2xl shadow-xl ring-1 ring-black/5 p-6 sm:p-10 text-secondary-900"
      >
        <!-- Page Header -->
        <div class="text-center mb-12">
          <h1 class="page-title text-secondary-900 mb-4">
            Complete Your Order
          </h1>
          <p class="card-subtitle max-w-2xl mx-auto">
            Review your order details and complete the payment to receive your
            NFC business card.
          </p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
          <!-- Left Panel - Order Summary -->
          <div class="space-y-6">
            <!-- Order Summary -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
              <h2 class="section-title text-secondary-900 mb-6">
                Order Summary
              </h2>

              <div class="space-y-4">
                <!-- Plan Details -->
                <div
                  class="flex justify-between items-center py-3 border-b border-secondary-200"
                >
                  <div>
                    <h3 class="font-semibold text-secondary-900">
                      {{ orderSummary.planName }}
                    </h3>
                    <p class="card-subtitle">
                      {{ orderSummary.planDescription }}
                    </p>
                  </div>
                  <div v-if="cardsOnly" class="text-right">
                    <p class="font-semibold text-secondary-900">Active</p>
                    <p class="text-helper">Already paid. This order is for cards only</p>
                  </div>
                  <div v-else class="text-right">
                    <p class="font-semibold text-secondary-900">
                      {{ formatMoney(orderSummary.planPrice) }}/month
                    </p>
                    <p class="text-helper">Billed monthly</p>
                  </div>
                </div>

                <!-- Extra card, but the subscription is no longer active on this plan -->
                <div
                  v-if="addOnUnavailable"
                  role="alert"
                  class="rounded-xl border border-warning-300 bg-warning-50 p-4 text-body text-warning-900"
                >
                  <p class="font-semibold">Your subscription is not active</p>
                  <p class="mt-1">
                    Another card can be ordered at the card price only while your plan is active.
                    Choose a plan to continue.
                  </p>
                  <NuxtLink to="/Onboarding/plan" class="mt-2 inline-block font-semibold underline">
                    Choose a plan
                  </NuxtLink>
                </div>

                <!-- Moving to a lower plan: say what changes before payment -->
                <div
                  v-if="isDowngrade"
                  id="checkout-plan-change"
                  class="rounded-xl border border-warning-300 bg-warning-50 p-4 text-body text-warning-900 scroll-mt-24"
                >
                  <p class="font-semibold">
                    You are moving from {{ planLabel(planChange.current_plan) }} to {{ planLabel(planChange.target_plan) }}
                  </p>
                  <p class="mt-1">
                    Once this payment goes through, your account and every card you own,
                    including cards bought earlier, switch to the {{ planLabel(planChange.target_plan) }} plan
                    and its limits. Anything over those limits stops showing on your profile.
                  </p>
                  <template v-if="planChange.lost_features?.length">
                    <p class="mt-2 font-medium">You will no longer have:</p>
                    <ul class="mt-1 list-disc pl-5">
                      <li v-for="feature in planChange.lost_features" :key="feature">{{ feature }}</li>
                    </ul>
                  </template>
                  <label class="mt-3 flex items-start gap-2">
                    <input
                      v-model="downgradeAcknowledged"
                      type="checkbox"
                      class="mt-1 h-4 w-4 rounded border-secondary-300 text-primary-600 focus:ring-primary-500"
                    />
                    <span>I understand, and I want to move to the {{ planLabel(planChange.target_plan) }} plan.</span>
                  </label>
                </div>

                <!-- NFC Card -->
                <div class="py-3 border-b border-secondary-200">
                  <div class="flex justify-between items-center">
                    <div>
                      <h3 class="font-semibold text-secondary-900">
                        Physical NFC Card
                      </h3>
                      <p class="card-subtitle">
                        {{ orderSummary.cardType }}
                      </p>
                    </div>
                    <div class="text-right">
                      <p class="font-semibold text-secondary-900">
                        {{ formatMoney(orderSummary.cardPrice) }}
                      </p>
                      <p class="text-helper">One-time</p>
                    </div>
                  </div>
                  <fieldset
                    v-if="cardTypes.length > 1"
                    class="mt-3"
                    :disabled="!!selectedPaymentRail"
                  >
                    <legend class="text-body text-secondary-600 mb-2">
                      Card type
                    </legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                      <label
                        v-for="type in cardTypes"
                        :key="type.id"
                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors"
                        :class="
                          selectedCardTypeId === type.id
                            ? 'border-primary-500 bg-primary-50'
                            : 'border-secondary-200 hover:border-secondary-300'
                        "
                      >
                        <input
                          v-model="selectedCardTypeId"
                          type="radio"
                          name="card-type"
                          :value="type.id"
                          class="mt-1"
                        />
                        <span class="min-w-0 flex-1">
                          <span class="flex items-baseline justify-between gap-2">
                            <span class="font-medium text-secondary-900">{{ type.name }}</span>
                            <span class="text-body-sm font-semibold text-secondary-900">{{ formatMoney(type.price) }}</span>
                          </span>
                          <span v-if="type.description" class="block text-helper">{{ type.description }}</span>
                        </span>
                      </label>
                    </div>
                    <p v-if="selectedPaymentRail" class="text-helper mt-2">
                      Go back to payment methods to change the card type.
                    </p>
                  </fieldset>
                  <div class="flex items-center justify-between mt-3">
                    <span class="text-body text-secondary-600">Quantity</span>
                    <div class="flex items-center gap-2">
                      <button
                        type="button"
                        @click="decreaseQuantity"
                        :disabled="cardQuantity <= 1"
                        class="w-8 h-8 rounded-lg border border-secondary-300 text-secondary-700 hover:bg-secondary-50 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center"
                        aria-label="Decrease card quantity"
                      >
                        <Icon name="heroicons:minus" class="h-4 w-4" />
                      </button>
                      <span
                        class="w-8 text-center font-medium text-secondary-900"
                        >{{ cardQuantity }}</span
                      >
                      <button
                        type="button"
                        @click="increaseQuantity"
                        :disabled="cardQuantity >= maxQuantity"
                        class="w-8 h-8 rounded-lg border border-secondary-300 text-secondary-700 hover:bg-secondary-50 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center"
                        aria-label="Increase card quantity"
                      >
                        <Icon name="heroicons:plus" class="h-4 w-4" />
                      </button>
                    </div>
                  </div>
                  <p v-if="cardQuantity > 1" class="text-helper mt-2">
                    {{ formatMoney(orderSummary.cardUnitPrice) }} ×
                    {{ cardQuantity }} cards
                  </p>
                </div>

                <!-- Shipping -->
                <div
                  class="flex justify-between items-center py-3 border-b border-secondary-200"
                >
                  <div>
                    <h3 class="font-semibold text-secondary-900">Shipping</h3>
                    <p class="card-subtitle">
                      {{ shippingLabel }}
                    </p>
                  </div>
                  <div class="text-right">
                    <p class="font-semibold text-secondary-900">
                      {{ formatMoney(orderSummary.shippingCost) }}
                    </p>
                  </div>
                </div>

                <!-- Total -->
                <div class="flex justify-between items-center py-3">
                  <h3 class="card-title text-secondary-900">Total Today</h3>
                  <div class="text-right">
                    <p class="stat-value text-primary-600">
                      {{ formatMoney(orderSummary.total) }}
                    </p>
                    <p v-if="!cardsOnly" class="text-helper">
                      Then {{ formatMoney(orderSummary.planPrice) }}/month
                    </p>
                  </div>
                </div>
              </div>
            </div>

            <!-- Card Preview -->
            <CardExamples
              view="both"
              title="Your NFC Card"
              :card-info="cardInfo"
              :selected-template="selectedTemplateData"
              :design-method="draft.designMethod || 'template'"
              :custom-design="draft.cardDesign || {}"
            />
          </div>

          <!-- Right Panel - Payment Form -->
          <div class="space-y-6">
            <!-- Shipping Address (shown once a payment method is chosen) -->
            <div
              v-if="selectedPaymentRail"
              id="checkout-address"
              class="bg-white rounded-2xl shadow-lg p-6 scroll-mt-24"
            >
              <h3 class="card-title text-secondary-800">Shipping Address</h3>
              <p class="card-subtitle mb-4">
                We deliver your physical NFC card(s) to this address.
              </p>

              <!-- Guest checkout: this email becomes (or claims) the account
                   and is where the order confirmation + verification link go. -->
              <div v-if="isGuest" class="mb-4">
                <label class="block text-label text-secondary-700 mb-1"
                  >Email Address *</label
                >
                <input
                  v-model="billingAddress.email"
                  type="email"
                  autocomplete="email"
                  class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                  placeholder="your@email.com"
                />
                <p class="text-helper mt-1">
                  We'll create your account with this email and send your order
                  updates there.
                </p>
              </div>

              <!-- The email already belongs to a real account -->
              <div
                v-if="guestAccountError"
                class="mb-4 rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-body text-error-700"
              >
                {{ guestAccountError }}
                <NuxtLink
                  to="/UserAccount/login"
                  class="ml-1 font-semibold underline"
                >
                  Log in
                </NuxtLink>
              </div>

              <div class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-label text-secondary-700 mb-1"
                      >Full Name</label
                    >
                    <input
                      v-model="billingAddress.fullName"
                      type="text"
                      class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                      placeholder="John Doe"
                    />
                  </div>
                  <div>
                    <label class="block text-label text-secondary-700 mb-1"
                      >Phone Number</label
                    >
                    <input
                      v-model="billingAddress.phone"
                      type="tel"
                      class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                      placeholder="0123456789"
                    />
                  </div>
                </div>

                <div>
                  <label class="block text-label text-secondary-700 mb-1"
                    >Address</label
                  >
                  <textarea
                    v-model="billingAddress.address"
                    rows="3"
                    class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                    placeholder="123 Main Street, Unit 4-2"
                  ></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-label text-secondary-700 mb-1"
                      >City</label
                    >
                    <input
                      v-model="billingAddress.city"
                      type="text"
                      class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                      placeholder="City"
                    />
                  </div>
                  <div>
                    <label class="block text-label text-secondary-700 mb-1"
                      >State</label
                    >
                    <input
                      v-model="billingAddress.state"
                      type="text"
                      class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                      placeholder="Selangor"
                    />
                  </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-label text-secondary-700 mb-1"
                      >ZIP / Postcode</label
                    >
                    <input
                      v-model="billingAddress.zipCode"
                      type="text"
                      class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                      placeholder="47300"
                    />
                  </div>
                  <div>
                    <label class="block text-label text-secondary-700 mb-1"
                      >Country</label
                    >
                    <input
                      v-model="billingAddress.country"
                      type="text"
                      class="w-full px-3 py-2 border border-secondary-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                      placeholder="Malaysia"
                    />
                  </div>
                </div>

                <p
                  v-if="!isAddressValid"
                  class="text-error text-warning-600 flex items-center gap-1"
                >
                  <Icon name="heroicons:exclamation-triangle" class="h-4 w-4" />
                  Please complete your shipping address before paying.
                </p>
              </div>
            </div>

            <!-- Payment Method Selection -->
            <div
              v-if="!selectedPaymentRail"
              class="bg-white rounded-2xl shadow-lg p-6"
            >
              <h2 class="section-title text-secondary-900 mb-6">
                Choose Payment Method
              </h2>
              <!-- Payment gateways (FPX, cards, e-wallets) reject anything under
                   RM 1.00, so say so instead of letting the payment fail. -->
              <div
                v-if="belowMinimumPayment"
                role="alert"
                class="mb-5 flex items-start gap-3 rounded-xl border border-warning-300 bg-warning-50 p-4 text-sm text-warning-900"
              >
                <Icon name="heroicons:exclamation-triangle" class="mt-0.5 h-5 w-5 flex-shrink-0 text-warning-600" aria-hidden="true" />
                <p>
                  The order total is {{ formatMoney(orderSummary.total) }}, below the
                  minimum online payment of {{ formatMoney(MIN_PAYMENT_AMOUNT) }}.
                  Please contact support. The plan, card or shipping prices may need updating.
                </p>
              </div>
              <PaymentMethodSelector
                :amount="orderSummary.total"
                currency="MYR"
                @rail-selected="handleRailSelected"
              />
            </div>

            <!-- Card Payment Form (Fiuu) -->
            <div
              v-else-if="selectedPaymentRail === 'card'"
              class="bg-white rounded-2xl shadow-lg p-6"
            >
              <FiuuPaymentForm
                :amount="orderSummary.total"
                :fee="paymentFee"
                payment-rail="card"
                :description="paymentDescription"
                :metadata="orderMetadata"
                :before-pay="beforePay"
                :disabled="!isFormValid"
                @payment-success="handlePaymentSuccess"
                @payment-failed="handlePaymentFailed"
                @back="selectedPaymentRail = null"
              />
            </div>

            <!-- FPX Bank Payment Form (Fiuu) -->
            <div
              v-else-if="selectedPaymentRail === 'fpx'"
              class="bg-white rounded-2xl shadow-lg p-6"
            >
              <FiuuPaymentForm
                :amount="orderSummary.total"
                :fee="paymentFee"
                payment-rail="fpx"
                :description="paymentDescription"
                :metadata="orderMetadata"
                :before-pay="beforePay"
                :disabled="!isFormValid"
                @payment-success="handlePaymentSuccess"
                @payment-failed="handlePaymentFailed"
                @back="selectedPaymentRail = null"
              />
            </div>

            <!-- E-Wallet Payment Form (Fiuu) -->
            <div
              v-else-if="selectedPaymentRail === 'ewallet'"
              class="bg-white rounded-2xl shadow-lg p-6"
            >
              <FiuuPaymentForm
                :amount="orderSummary.total"
                :fee="paymentFee"
                payment-rail="ewallet"
                :description="paymentDescription"
                :metadata="orderMetadata"
                :before-pay="beforePay"
                :disabled="!isFormValid"
                @payment-success="handlePaymentSuccess"
                @payment-failed="handlePaymentFailed"
                @back="selectedPaymentRail = null"
              />
            </div>

            <!-- Manual Bank Transfer Form -->
            <div
              v-else-if="selectedPaymentRail === 'manual_bank_transfer'"
              class="bg-white rounded-2xl shadow-lg p-6"
            >
              <ManualBankTransfer
                :amount="orderSummary.total"
                :description="paymentDescription"
                :metadata="orderMetadata"
                :before-pay="beforePay"
                :disabled="!isFormValid"
                @payment-initiated="handleManualTransferInitiated"
                @proof-uploaded="handleProofUploaded"
                @back="selectedPaymentRail = null"
              />
            </div>

            <!-- Why "Pay" is still disabled: the address sits above the payment
                 form and the consents below it, so list what is missing here. -->
            <div
              v-if="selectedPaymentRail && payBlockers.length"
              role="status"
              class="rounded-2xl border border-accent-300 bg-accent-50 p-5"
            >
              <p class="flex items-center gap-2 text-body font-semibold text-primary-900">
                <Icon name="heroicons:information-circle" class="h-5 w-5 text-accent-600" aria-hidden="true" />
                To enable payment, please complete:
              </p>
              <ul class="mt-3 space-y-2">
                <li v-for="b in payBlockers" :key="b.key">
                  <button
                    type="button"
                    class="flex w-full items-start gap-2 text-left rounded-lg px-2 py-1.5 -mx-2 text-body text-secondary-800 hover:bg-accent-100"
                    @click="goToBlocker(b.target)"
                  >
                    <Icon name="heroicons:arrow-right-circle" class="mt-0.5 h-4 w-4 flex-shrink-0 text-accent-600" aria-hidden="true" />
                    <span>{{ b.label }}</span>
                  </button>
                </li>
              </ul>
            </div>

            <!-- Terms and Conditions -->
            <div id="checkout-consents" class="bg-white rounded-2xl shadow-lg p-6 scroll-mt-24">
              <div class="space-y-4">
                <div class="flex items-start">
                  <input
                    id="terms"
                    v-model="termsAccepted"
                    type="checkbox"
                    required
                    class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-secondary-300 rounded mt-1"
                  />
                  <label
                    for="terms"
                    class="ml-2 block text-body text-secondary-700"
                  >
                    I agree to the
                    <button
                      type="button"
                      @click="legalModalSlug = 'terms'"
                      class="font-semibold text-primary-700 underline decoration-accent-400 underline-offset-2 hover:text-accent-700"
                    >
                      Terms of Service
                    </button>,
                    <button
                      type="button"
                      @click="legalModalSlug = 'privacy'"
                      class="font-semibold text-primary-700 underline decoration-accent-400 underline-offset-2 hover:text-accent-700"
                    >
                      Privacy Policy
                    </button>
                    and
                    <button
                      type="button"
                      @click="legalModalSlug = 'refund'"
                      class="font-semibold text-primary-700 underline decoration-accent-400 underline-offset-2 hover:text-accent-700"
                    >
                      Refund Policy
                    </button>
                  </label>
                </div>

                <div class="flex items-start">
                  <input
                    id="billing"
                    v-model="billingConsent"
                    type="checkbox"
                    required
                    class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-secondary-300 rounded mt-1"
                  />
                  <label
                    for="billing"
                    class="ml-2 block text-body text-secondary-700"
                  >
                    I authorize NFCGo to charge my payment method for the
                    subscription amount
                  </label>
                </div>

                <div class="flex items-start">
                  <input
                    id="marketing"
                    v-model="marketingConsent"
                    type="checkbox"
                    class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-secondary-300 rounded mt-1"
                  />
                  <label
                    for="marketing"
                    class="ml-2 block text-body text-secondary-700"
                  >
                    I would like to receive marketing emails about new features
                    and updates
                  </label>
                </div>
              </div>
            </div>

            <!-- Security Notice -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
              <div class="text-center">
                <div
                  class="flex items-center justify-center space-x-2 text-body text-secondary-600"
                >
                  <Icon name="heroicons:shield-check" class="h-4 w-4" />
                  <span>Your payment is secured with SSL encryption</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Navigation -->
        <div class="flex justify-between items-center mt-12">
          <button
            @click="goBack"
            class="px-6 py-3 border border-secondary-300 text-secondary-700 rounded-xl font-medium hover:bg-secondary-50 transition-colors"
          >
            <Icon name="heroicons:arrow-left" class="h-5 w-5 inline mr-2" />
            Back
          </button>
        </div>
      </div>
    </div>

    <!-- Terms / Privacy / Refund modal (content from Configuration → Legal Documents) -->
    <div
      v-if="legalModalSlug"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4"
      @click.self="legalModalSlug = null"
    >
      <div
        class="bg-white rounded-2xl max-w-4xl w-full max-h-[85vh] overflow-hidden flex flex-col shadow-2xl"
        role="dialog"
        aria-modal="true"
        :aria-label="legalModalTitles[legalModalSlug]"
      >
        <div class="flex items-center justify-between gap-4 border-b border-secondary-200 px-6 py-4">
          <h3 class="modal-title text-secondary-900">{{ legalModalTitles[legalModalSlug] }}</h3>
          <button
            type="button"
            @click="legalModalSlug = null"
            class="rounded-lg p-1 text-secondary-400 hover:bg-secondary-100 hover:text-secondary-600"
            aria-label="Close"
          >
            <Icon name="heroicons:x-mark" class="h-6 w-6" />
          </button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-5">
          <LegalDocumentView :key="legalModalSlug" :slug="legalModalSlug" compact />
        </div>
        <div class="border-t border-secondary-200 px-6 py-4">
          <button
            type="button"
            @click="legalModalSlug = null"
            class="btn-primary w-full py-2.5"
          >
            Close
          </button>
        </div>
      </div>
    </div>

    <!-- Success Modal -->
    <div
      v-if="showSuccessModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm"
    >
      <div class="bg-white rounded-2xl p-8 max-w-md w-full mx-4 text-center">
        <div
          class="w-16 h-16 bg-success-100 rounded-full flex items-center justify-center mx-auto mb-4"
        >
          <Icon name="heroicons:check" class="h-8 w-8 text-success-600" />
        </div>
        <h3 class="modal-title text-secondary-900 mb-2">
          Payment Successful!
        </h3>
        <p class="text-secondary-600 mb-6">
          Your order has been confirmed. We'll start processing your NFC card
          and ship it to you within 5-7 business days.
        </p>
        <button @click="goToUserDashboard" class="btn btn-primary w-full">
          <Icon name="heroicons:arrow-right" class="h-5 w-5 mr-2" />
          Go to dashboard
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
// Import payment components
import PaymentMethodSelector from '~/components/PaymentMethodSelector.vue';
import FiuuPaymentForm from '~/components/FiuuPaymentForm.vue';
import ManualBankTransfer from '~/components/ManualBankTransfer.vue';

definePageMeta({
  layout: "onboarding",
  // Guests may walk the funnel for Basic/Premium; everyone else is bounced to
  // register (see middleware/onboarding-access.js).
  middleware: "onboarding-access",
});

// Meta tags
useHead({
  title: "Payment - NFCGo",
  meta: [
    {
      name: "description",
      content: "Complete your NFC business card order with secure payment.",
    },
  ],
});

// Stores
const authStore = useAuthStore();
const { $toast } = useNuxtApp();

// Canonical onboarding state: the picked plan and the card draft live in the
// composable (mirrored to sessionStorage + the server draft), never in
// sessionStorage-only reads.
const { plan, draft, hydrate, guardFor, planForDesign, isGuest, flushDraftToServer, isAddOnOrder } =
  useOnboardingFlow();

// What this purchase means for the account (GET /payment/plan-change), decided
// by the server: "add_on" (subscription active on this plan → card only),
// "upgrade", "downgrade" or "new". A guest has no subscription, so "new".
const planChange = ref(null);
const cardsOnly = computed(() => planChange.value?.kind === "add_on");
const isDowngrade = computed(() => planChange.value?.kind === "downgrade");
const downgradeAcknowledged = ref(false);
// Ordering an extra card needs the subscription to still be active on the plan.
const addOnUnavailable = computed(
  () => isAddOnOrder.value && !!planChange.value && !cardsOnly.value
);

const loadPlanChange = async () => {
  if (isGuest.value || !planForDesign.value || planForDesign.value === "free") {
    planChange.value = { kind: "new" };
    return;
  }
  try {
    const res = await useNuxtApp().$api.get("/payment/plan-change", {
      params: { plan: planForDesign.value },
    });
    planChange.value = res?.data || { kind: "new" };
  } catch (error) {
    console.warn("Failed to load plan change:", error);
    planChange.value = { kind: "new" };
  }
};

const planLabel = (value) =>
  ({ basic: "Basic", premium: "Premium", business: "Business" }[value] || value || "");

// Plan prices from API (same source as /Homepage/pricing)
const { planPrices, loadPrices } = usePlanPrices();

// The plan currently being priced (falls back to the account plan for design).
const pricedPlan = computed(() =>
  planPrices.value.find((p) => p.plan_type === planForDesign.value)
);

// Currency-aware money formatter — replaces the page's old hardcoded "$".
// e.g. "RM 99.00" (falls back to MYR when the plan has no currency).
const formatMoney = (amount) =>
  `${pricedPlan.value?.currency || "MYR"} ${Number(amount).toFixed(2)}`;

// Reactive data
const showSuccessModal = ref(false);
// Which legal document the modal shows: 'terms' | 'privacy' | 'refund' | null.
const legalModalSlug = ref(null);
const legalModalTitles = { terms: "Terms of Service", privacy: "Privacy Policy", refund: "Refund Policy" };
const termsAccepted = ref(false);
const billingConsent = ref(false);
const marketingConsent = ref(false);

// Payment rail selection
const selectedPaymentRail = ref(null);
const feeCalculation = ref(null);
// Fee from /payment/calculate-fees when the rail was picked; used only when
// the response carries no rate to recompute from.
const staticPaymentFee = ref(0);
// Recomputed from the rail's rate whenever the order total changes, with the
// same formula the server uses to check the amount.
const paymentFee = computed(() => {
  const calc = feeCalculation.value;
  const pct = Number(calc?.fee_percentage);
  const fixed = Number(calc?.fee_fixed);
  if (Number.isFinite(pct) && Number.isFinite(fixed)) {
    const raw = (orderSummary.value.total * pct) / 100 + fixed;
    return Math.round((raw + Number.EPSILON) * 100) / 100;
  }
  return staticPaymentFee.value;
});

// Shipping address (delivery address for the physical NFC card). For a guest
// the email doubles as the address of the account created at Pay time.
const billingAddress = reactive({
  fullName: "",
  email: "",
  phone: "",
  address: "",
  city: "",
  state: "",
  zipCode: "",
  country: "Malaysia",
});

// Set when /guest-checkout/start reports the email already belongs to a real
// account — the visitor must log in instead of creating the order as a stranger.
const guestAccountError = ref(null);

// Physical NFC card quantity
const maxQuantity = ref(5);
const cardQuantity = ref(1);
const increaseQuantity = () => {
  if (cardQuantity.value < maxQuantity.value) cardQuantity.value++;
};
const decreaseQuantity = () => {
  if (cardQuantity.value > 1) cardQuantity.value--;
};

// Physical card types + shipping — managed by admins (Configuration → Plan
// Pricing) and served by GET /payment/config. The server re-prices the order
// at /payment/initiate, so these numbers are for display only. Defaults keep
// the summary readable if the config call fails.
const cardTypes = ref([]);
const selectedCardTypeId = ref(null);
const cardUnitPriceFallback = ref(15);
const shippingCost = ref(5);
const shippingLabel = ref("Standard delivery (5-7 business days)");

const selectedCardType = computed(
  () => cardTypes.value.find((t) => t.id === selectedCardTypeId.value) || null
);
const cardUnitPrice = computed(() =>
  selectedCardType.value
    ? Number(selectedCardType.value.price)
    : cardUnitPriceFallback.value
);

// Order summary
const orderSummary = computed(() => {
  const selectedPlan = plan.value;
  const planNames = {
    basic: "Basic Plan",
    premium: "Premium Plan",
    business: "Business Plan",
  };
  const planDescriptions = {
    basic: "Great for small businesses",
    premium: "For growing businesses",
    business: "For large organizations",
  };
  const cardTypeLabels = {
    basic: "Basic NFC Card",
    premium: "Premium NFC Card",
    business: "Business NFC Card",
  };

  // The plan is already paid for while the subscription is active on it.
  const monthlyPlanPrice = Number(pricedPlan.value?.price) || 0;
  const planPrice = cardsOnly.value ? 0 : monthlyPlanPrice;
  const unitPrice = cardUnitPrice.value;
  const shipping = shippingCost.value;
  const cardPrice = unitPrice * cardQuantity.value;
  const total = planPrice + cardPrice + shipping;

  return {
    planName: planNames[selectedPlan] || "Free Plan",
    planDescription:
      planDescriptions[selectedPlan] || "Perfect for getting started",
    planPrice,
    monthlyPlanPrice,
    cardType:
      selectedCardType.value?.name || cardTypeLabels[selectedPlan] || "Physical NFC Card",
    cardUnitPrice: unitPrice,
    cardPrice,
    shippingCost: shipping,
    total,
  };
});

const paymentDescription = computed(() =>
  cardsOnly.value
    ? `Additional NFC card (${orderSummary.value.planName})`
    : `${orderSummary.value.planName} + NFC Card`
);

// Order metadata for payment components
const orderMetadata = computed(() => ({
  plan: plan.value,
  // The plan the summary is priced from; the server prices the order from it.
  priced_plan: planForDesign.value,
  plan_price: orderSummary.value.planPrice,
  // The server re-checks both: an extra card is refused if the subscription
  // lapsed, and a lower plan is refused unless the notice was confirmed.
  order_kind: isAddOnOrder.value ? "add_on" : undefined,
  downgrade_acknowledged: isDowngrade.value ? downgradeAcknowledged.value : undefined,
  card_type_id: selectedCardTypeId.value,
  card_type: orderSummary.value.cardType,
  card_unit_price: orderSummary.value.cardUnitPrice,
  card_quantity: cardQuantity.value,
  shipping_cost: orderSummary.value.shippingCost,
  card_info: cardInfo.value,
  // The server snapshots the template + layout from this id at fulfilment.
  design_method: draft.value.designMethod || "template",
  card_template_id: draft.value.designMethod === "custom" ? null : draft.value.selectedTemplate || null,
  billing_address: {
    full_name: billingAddress.fullName,
    email: billingAddress.email,
    phone: billingAddress.phone,
    address: billingAddress.address,
    city: billingAddress.city,
    state: billingAddress.state,
    zip_code: billingAddress.zipCode,
    country: billingAddress.country,
  },
}));

// Card info from the onboarding draft
const cardInfo = computed(() => draft.value.cardInfo || {});

// The draft keeps only the template id; load the full template (images +
// designer layout) so the preview shows the actual card being ordered.
const selectedTemplateData = ref(null);
const loadSelectedTemplate = async () => {
  const id = draft.value.selectedTemplate;
  if (!id || draft.value.designMethod === "custom") return;
  try {
    const { $api } = useNuxtApp();
    const res = await $api.get(`/card-templates/${id}`);
    if (res?.success) selectedTemplateData.value = res.data;
  } catch (err) {
    console.warn("Could not load the selected card template", err);
  }
};

// Shipping address completeness. A guest has no account yet, so the email they
// type here is what creates it — it is required for them, optional otherwise.
const isAddressValid = computed(() => {
  const complete = !!(
    billingAddress.fullName &&
    billingAddress.phone &&
    billingAddress.address &&
    billingAddress.city &&
    billingAddress.state &&
    billingAddress.zipCode &&
    billingAddress.country
  );
  if (!complete) return false;
  if (isGuest.value) return !!billingAddress.email;
  return true;
});

// Form validation
// Lowest amount the payment gateways accept (backend config/payment.php min_amount).
const MIN_PAYMENT_AMOUNT = 1;
const belowMinimumPayment = computed(
  () => orderSummary.value.total > 0 && orderSummary.value.total < MIN_PAYMENT_AMOUNT
);
const isFormValid = computed(() => {
  if (!selectedPaymentRail.value || belowMinimumPayment.value || !planChange.value || addOnUnavailable.value) {
    return false;
  }
  if (isDowngrade.value && !downgradeAcknowledged.value) {
    return false;
  }

  return isAddressValid.value && termsAccepted.value && billingConsent.value;
});

// What still blocks "Pay" (mirrors isFormValid), shown under the payment form.
const ADDRESS_FIELD_LABELS = {
  fullName: 'full name',
  phone: 'phone',
  address: 'address',
  city: 'city',
  state: 'state',
  zipCode: 'postcode',
  country: 'country',
};
const payBlockers = computed(() => {
  const out = [];
  if (belowMinimumPayment.value) {
    out.push({ key: 'min', label: `Order total must be at least ${formatMoney(MIN_PAYMENT_AMOUNT)}`, target: null });
  }
  const missing = Object.keys(ADDRESS_FIELD_LABELS).filter((k) => !String(billingAddress[k] || '').trim());
  if (isGuest.value && !String(billingAddress.email || '').trim()) missing.unshift('email');
  if (missing.length) {
    const names = missing.map((k) => (k === 'email' ? 'email' : ADDRESS_FIELD_LABELS[k]));
    out.push({ key: 'address', label: `Shipping address: fill in ${names.join(', ')}`, target: 'checkout-address' });
  }
  if (isDowngrade.value && !downgradeAcknowledged.value) {
    out.push({ key: 'downgrade', label: `Confirm the move to the ${planLabel(planChange.value?.target_plan)} plan`, target: 'checkout-plan-change' });
  }
  if (!termsAccepted.value) {
    out.push({ key: 'terms', label: 'Agree to the Terms of Service and Privacy Policy', target: 'checkout-consents' });
  }
  if (!billingConsent.value) {
    out.push({ key: 'billing', label: 'Authorize NFCGo to charge your payment method', target: 'checkout-consents' });
  }
  return out;
});
const goToBlocker = (id) => {
  if (!id || !process.client) return;
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

/**
 * Guest checkout: create (or claim) the placeholder account and store its token
 * before any payment request is sent — every transaction needs an owner, so the
 * account must exist first. Returns false when the visitor must not proceed.
 */
const ensureGuestAccount = async () => {
  guestAccountError.value = null;

  const email = (billingAddress.email || "").trim();
  if (!email) {
    $toast.error("Please enter your email address before paying.");
    return false;
  }

  const [firstName, ...restName] = (billingAddress.fullName || "")
    .trim()
    .split(/\s+/)
    .filter(Boolean);

  try {
    const { $api } = useNuxtApp();
    const response = await $api.post("/guest-checkout/start", {
      email,
      plan: plan.value,
      first_name: firstName || "",
      last_name: restName.join(" "),
    });

    // Persist the token exactly like a normal login so every later request
    // (/payment/initiate, /onboarding/*) resolves auth()->user() as usual.
    const tokenCookie = useCookie("auth-token", {
      httpOnly: false,
      secure: process.env.NODE_ENV === "production",
      sameSite: "lax",
      maxAge: 60 * 60 * 24 * 7,
    });
    tokenCookie.value = response.token;

    authStore.token = response.token;
    authStore.user = response.user;
    authStore.isAuthenticated = true;

    // An account now exists: replay the draft/uploads the funnel held locally.
    await flushDraftToServer();

    return true;
  } catch (error) {
    const data = error?.response?.data || error?.response?._data || error?.data || {};
    guestAccountError.value =
      data.message ||
      "We could not start your checkout. Please check your email and try again.";
    return false;
  }
};

// Runs immediately before any payment request: a signed-in user proceeds as
// before, a guest first gets an account (and token) created for them.
const beforePay = async () =>
  authStore.isAuthenticated ? true : ensureGuestAccount();

// Handle payment rail selection
const handleRailSelected = ({ rail, feeCalculation: fee }) => {
  console.log('Rail selected:', rail, 'Fee calculation:', fee);
  selectedPaymentRail.value = rail;
  feeCalculation.value = fee;

  // Handle different fee calculation structures
  if (fee?.fees?.total_fee !== undefined) {
    staticPaymentFee.value = fee.fees.total_fee;
  } else if (fee?.fee !== undefined) {
    staticPaymentFee.value = fee.fee;
  } else {
    staticPaymentFee.value = 0;
    console.warn('Fee calculation missing total_fee:', fee);
  }

  $toast.success(`Selected ${rail.toUpperCase()} payment method`);
};

// Handle payment success
const handlePaymentSuccess = async (data) => {
  console.log('Payment successful:', data);

  // Store order details (other pages still read these flags)
  sessionStorage.setItem("orderCompleted", "true");
  sessionStorage.setItem("onboarding_completed", "true");
  sessionStorage.setItem(
    "orderDetails",
    JSON.stringify({
      plan: plan.value,
      cardInfo: cardInfo.value,
      paymentMethod: selectedPaymentRail.value,
      total: orderSummary.value.total,
      transactionId: data.transaction_id,
      orderDate: new Date().toISOString(),
      orderId: data.order_id || `ORD-${Date.now()}`,
      estimatedDelivery: "5-7 business days",
    })
  );

  $toast.success("Payment successful!");
  await navigateTo("/Onboarding/complete?status=paid", { replace: true });
};

// Handle payment failure
const handlePaymentFailed = (error) => {
  console.error('Payment failed:', error);
  $toast.error(error.message || "Payment failed. Please try again.");

  // Reset payment rail selection to allow user to try again
  selectedPaymentRail.value = null;

  // The subscription may have changed since the page loaded (lapsed, or a
  // different plan): re-read it so the price and notices match the server.
  void loadPlanChange();
};

// Handle manual transfer initiated
const handleManualTransferInitiated = (data) => {
  console.log('Manual transfer initiated:', data);
  $toast.success("Transfer reference created. Please complete the bank transfer and upload proof.");
};

// Handle proof uploaded
const handleProofUploaded = async (data) => {
  console.log('Payment proof uploaded:', data);

  // Store pending order details
  sessionStorage.setItem("orderPending", "true");
  sessionStorage.setItem(
    "pendingOrderDetails",
    JSON.stringify({
      plan: plan.value,
      cardInfo: cardInfo.value,
      paymentMethod: 'manual_bank_transfer',
      total: orderSummary.value.total,
      transactionId: data.transaction_id,
      orderDate: new Date().toISOString(),
      orderId: `ORD-${Date.now()}`,
      status: 'pending_verification',
    })
  );

  $toast.success("Payment proof uploaded. We'll verify it within 24 hours.");

  await navigateTo("/Onboarding/complete?status=pending", { replace: true });
};

// Load physical-card / shipping pricing from the backend
const loadCheckoutConfig = async () => {
  try {
    const { $api } = useNuxtApp();
    const response = await $api.get("/payment/config");
    const data = response?.data ?? response;
    if (data?.card_unit_price != null) {
      cardUnitPriceFallback.value = Number(data.card_unit_price);
    }
    if (Array.isArray(data?.card_types)) {
      cardTypes.value = data.card_types;
      if (!cardTypes.value.some((t) => t.id === selectedCardTypeId.value)) {
        selectedCardTypeId.value =
          data.default_card_type_id ?? cardTypes.value[0]?.id ?? null;
      }
    }
    if (data?.shipping_fee !== undefined) {
      shippingCost.value = Number(data.shipping_fee);
    }
    if (data?.shipping_label) {
      shippingLabel.value = data.shipping_label;
    }
    if (data?.max_card_quantity) {
      maxQuantity.value = Number(data.max_card_quantity);
      if (cardQuantity.value > maxQuantity.value) {
        cardQuantity.value = maxQuantity.value;
      }
    }
  } catch (error) {
    // Non-critical: keep the backend-matching defaults
    console.warn("Failed to load checkout config, using defaults:", error);
  }
};

onMounted(async () => {
  // Auth + step gating is handled by middleware + the onboarding guard below.
  await hydrate();

  const redirect = guardFor("checkout");
  if (redirect) {
    await navigateTo(redirect, { replace: true });
    return;
  }

  // Card preview: fetch the chosen template in the background
  loadSelectedTemplate();

  // Card-only pricing / downgrade notice depend on the account's subscription.
  await loadPlanChange();

  // Load plan prices from API
  await loadPrices();

  // Load physical-card / shipping pricing from the backend config
  await loadCheckoutConfig();

  // Prefill shipping address from the user profile
  if (authStore.user) {
    billingAddress.fullName =
      authStore.user.full_name || authStore.user.name || "";
    billingAddress.phone = authStore.user.phone || "";
    billingAddress.city = authStore.user.city || "";
    billingAddress.state = authStore.user.state || "";
    billingAddress.zipCode =
      authStore.user.postcode || authStore.user.zip_code || "";
    billingAddress.country = authStore.user.country || "Malaysia";
  }
});

// Go back to the design step
const goBack = () => {
  // If a payment rail is selected, go back to rail selection
  if (selectedPaymentRail.value) {
    selectedPaymentRail.value = null;
    return;
  }

  // Otherwise go back to the previous onboarding step
  navigateTo("/Onboarding/design");
};

// Go to UserDashboard
const goToUserDashboard = async () => {
  showSuccessModal.value = false;

  // Set flag to indicate payment was just completed
  sessionStorage.setItem("just_completed_payment", "true");

  $toast.success("Onboarding complete! Redirecting to your dashboard.");
  await navigateTo("/UserDashboard");
};
</script>
