<!-- pages/AdminManagement/configuration.vue -->
<template>
  <div>
    <AdminPageHeader
      eyebrow="Settings"
      eyebrow-icon="heroicons:cog-6-tooth"
      title="System Configuration"
      description="Manage branding, pricing, legal documents, payments and email delivery from one central location."
    />

    <!-- Section switcher -->
    <div class="admin-panel mb-6">
      <div class="admin-panel-body">
        <nav class="flex flex-wrap gap-1.5" aria-label="Configuration sections">
          <button
            v-for="tab in mainTabs"
            :key="tab.id"
            type="button"
            class="admin-btn admin-btn--sm"
            :class="activeMainTab === tab.id ? 'admin-btn--primary' : 'admin-btn--ghost'"
            @click="activeMainTab = tab.id"
          >
            <Icon :name="tab.icon" class="h-4 w-4" />
            {{ tab.name }}
          </button>
        </nav>
      </div>
    </div>

    <!-- ================= GENERAL SETTINGS TAB ================= -->
    <div v-show="activeMainTab === 'general'">
      <form class="space-y-6" @submit.prevent="saveGeneralSettings">
        <!-- Brand identity -->
        <AdminSectionCard
          title="Brand identity"
          subtitle="Logo and favicon shown across the console, sidebar and public pages."
        >
          <div class="grid grid-cols-1 gap-8 md:grid-cols-2">
            <!-- System Logo -->
            <div>
              <label class="admin-label">System logo</label>
              <p class="admin-hint mb-3">
                PNG/SVG with transparency, 512×512px, max 2MB.
              </p>
              <div
                class="rounded-xl border-2 border-dashed p-6 transition-colors"
                :class="
                  generalSettings.system_logo_url
                    ? 'border-accent-400 bg-accent-50/40'
                    : 'border-secondary-300 bg-white'
                "
              >
                <div class="flex flex-col items-center justify-center">
                  <div
                    v-if="generalSettings.system_logo_url"
                    class="mb-4 flex h-32 w-32 items-center justify-center overflow-hidden rounded-xl border border-secondary-200 bg-secondary-100 shadow-sm"
                  >
                    <img
                      :src="generalSettings.system_logo_url + '?v=' + Date.now()"
                      alt="System Logo"
                      class="max-h-full max-w-full object-contain"
                    />
                  </div>
                  <div
                    v-else
                    class="mb-4 flex h-32 w-32 items-center justify-center rounded-xl border border-secondary-200 bg-secondary-100"
                  >
                    <Icon name="heroicons:photo" class="h-12 w-12 text-secondary-400" />
                  </div>
                  <div class="flex w-full flex-wrap items-center justify-center gap-3">
                    <input
                      ref="logoFileInput"
                      type="file"
                      accept="image/png,image/svg+xml,image/jpeg,image/webp"
                      class="hidden"
                      @change="handleLogoFileSelect"
                    />
                    <button
                      type="button"
                      :disabled="uploadingLogo || __uploadLogoSubmitLock"
                      class="admin-btn admin-btn--sm admin-btn--primary"
                      @click="$refs.logoFileInput.click()"
                    >
                      <Icon
                        :name="uploadingLogo ? 'heroicons:arrow-path' : 'heroicons:arrow-up-tray'"
                        class="h-4 w-4"
                        :class="{ 'animate-spin': uploadingLogo }"
                      />
                      {{ uploadingLogo ? 'Uploading…' : 'Upload logo' }}
                    </button>
                    <button
                      v-if="generalSettings.system_logo_url"
                      type="button"
                      class="admin-btn admin-btn--sm admin-btn--outline !text-error-600"
                      @click="removeLogo"
                    >
                      <Icon name="heroicons:trash" class="h-4 w-4" />
                      Remove
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- System Favicon -->
            <div>
              <label class="admin-label">System favicon</label>
              <p class="admin-hint mb-3">
                ICO/PNG, 64×64px or 32×32px, max 500KB. Shown in the browser tab.
              </p>
              <div
                class="rounded-xl border-2 border-dashed p-6 transition-colors"
                :class="
                  generalSettings.system_favicon_url
                    ? 'border-accent-400 bg-accent-50/40'
                    : 'border-secondary-300 bg-white'
                "
              >
                <div class="flex flex-col items-center justify-center">
                  <div
                    v-if="generalSettings.system_favicon_url"
                    class="mb-4 flex h-20 w-20 items-center justify-center overflow-hidden rounded-xl border border-secondary-200 bg-secondary-100 shadow-sm"
                  >
                    <img
                      :src="generalSettings.system_favicon_url + '?v=' + Date.now()"
                      alt="System Favicon"
                      class="max-h-full max-w-full object-contain"
                    />
                  </div>
                  <div
                    v-else
                    class="mb-4 flex h-20 w-20 items-center justify-center rounded-xl border border-secondary-200 bg-secondary-100"
                  >
                    <Icon name="heroicons:bookmark-square" class="h-10 w-10 text-secondary-400" />
                  </div>
                  <div class="flex w-full flex-wrap items-center justify-center gap-3">
                    <input
                      ref="faviconFileInput"
                      type="file"
                      accept="image/x-icon,image/png,image/vnd.microsoft.icon"
                      class="hidden"
                      @change="handleFaviconFileSelect"
                    />
                    <button
                      type="button"
                      :disabled="uploadingFavicon || __uploadFaviconSubmitLock"
                      class="admin-btn admin-btn--sm admin-btn--primary"
                      @click="$refs.faviconFileInput.click()"
                    >
                      <Icon
                        :name="uploadingFavicon ? 'heroicons:arrow-path' : 'heroicons:arrow-up-tray'"
                        class="h-4 w-4"
                        :class="{ 'animate-spin': uploadingFavicon }"
                      />
                      {{ uploadingFavicon ? 'Uploading…' : 'Upload favicon' }}
                    </button>
                    <button
                      v-if="generalSettings.system_favicon_url"
                      type="button"
                      class="admin-btn admin-btn--sm admin-btn--outline !text-error-600"
                      @click="removeFavicon"
                    >
                      <Icon name="heroicons:trash" class="h-4 w-4" />
                      Remove
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </AdminSectionCard>

        <!-- Application information -->
        <AdminSectionCard
          title="Application information"
          subtitle="Public identity and support contact details."
        >
          <div class="admin-form-section">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div>
                <label class="admin-label">
                  App name <span class="text-error-600">*</span>
                </label>
                <input
                  v-model="generalSettings.app_name"
                  type="text"
                  class="admin-field"
                  placeholder="NFCGo"
                  required
                />
              </div>
              <div>
                <label class="admin-label">App URL</label>
                <input
                  v-model="generalSettings.app_url"
                  type="url"
                  class="admin-field"
                  placeholder="https://nfcgo.com"
                />
              </div>
              <div>
                <label class="admin-label">Support email</label>
                <input
                  v-model="generalSettings.support_email"
                  type="email"
                  class="admin-field"
                  placeholder="support@nfcgo.com"
                />
              </div>
              <div>
                <label class="admin-label">Support phone</label>
                <input
                  v-model="generalSettings.support_phone"
                  type="tel"
                  class="admin-field"
                  placeholder="+60 12-345 6789"
                />
              </div>
            </div>
          </div>
        </AdminSectionCard>

        <!-- Company information -->
        <AdminSectionCard
          title="Company information"
          subtitle="Legal entity details used on invoices and documents."
        >
          <div class="admin-form-section">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div class="md:col-span-2">
                <label class="admin-label">Company name</label>
                <input
                  v-model="generalSettings.company_name"
                  type="text"
                  class="admin-field"
                  placeholder="NFCGo Sdn Bhd"
                />
              </div>
              <div class="md:col-span-2">
                <label class="admin-label">Company address</label>
                <textarea
                  v-model="generalSettings.company_address"
                  rows="2"
                  class="admin-field"
                  placeholder="123 Jalan Contoh, 50000 Kuala Lumpur, Malaysia"
                ></textarea>
              </div>
              <div>
                <label class="admin-label">Registration no.</label>
                <input
                  v-model="generalSettings.company_reg_no"
                  type="text"
                  class="admin-field"
                  placeholder="1234567-X"
                />
              </div>
              <div>
                <label class="admin-label">Tax ID / SST no.</label>
                <input
                  v-model="generalSettings.company_tax_id"
                  type="text"
                  class="admin-field"
                  placeholder="C1234567890"
                />
              </div>
            </div>
          </div>
        </AdminSectionCard>

        <!-- System defaults -->
        <AdminSectionCard
          title="System defaults"
          subtitle="Default currency, language and timezone for new users."
        >
          <div class="admin-form-section">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div>
                <label class="admin-label">Default currency</label>
                <select v-model="generalSettings.default_currency" class="admin-field">
                  <option value="MYR">Malaysian Ringgit (MYR)</option>
                  <option value="SGD">Singapore Dollar (SGD)</option>
                  <option value="USD">US Dollar (USD)</option>
                </select>
              </div>
              <div>
                <label class="admin-label">Default language</label>
                <select v-model="generalSettings.default_language" class="admin-field">
                  <option value="en">English</option>
                  <option value="ms">Bahasa Melayu</option>
                  <option value="zh">中文</option>
                </select>
              </div>
              <div>
                <label class="admin-label">Default timezone</label>
                <select v-model="generalSettings.default_timezone" class="admin-field">
                  <option value="Asia/Kuala_Lumpur">Asia/Kuala_Lumpur (GMT+8)</option>
                  <option value="Asia/Singapore">Asia/Singapore (GMT+8)</option>
                  <option value="UTC">UTC</option>
                </select>
              </div>
            </div>
          </div>
        </AdminSectionCard>

        <!-- Actions -->
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button
            type="button"
            class="admin-btn admin-btn--outline"
            @click="loadGeneralSettings"
          >
            <Icon name="heroicons:arrow-path" class="h-4 w-4" />
            Reset
          </button>
          <button
            type="submit"
            :disabled="savingGeneral"
            class="admin-btn admin-btn--primary"
          >
            <Icon
              :name="savingGeneral ? 'heroicons:arrow-path' : 'heroicons:check'"
              class="h-4 w-4"
              :class="{ 'animate-spin': savingGeneral }"
            />
            {{ savingGeneral ? 'Saving…' : 'Save general settings' }}
          </button>
        </div>
      </form>
    </div>

    <!-- ================= APPEARANCE TAB ================= -->
    <div v-show="activeMainTab === 'appearance'">
      <form class="space-y-6" @submit.prevent="saveAppearanceSettings">
        <AdminSectionCard
          title="System appearance"
          subtitle="Colour theme applied across the entire system for every visitor. Only administrators can change this — end users cannot."
        >
          <div
            v-if="loadingAppearance"
            class="flex items-center justify-center py-10 text-secondary-500"
          >
            <Icon name="heroicons:arrow-path" class="h-5 w-5 animate-spin" />
            <span class="ml-2 text-body-sm">Loading appearance…</span>
          </div>

          <div
            v-else
            class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
          >
            <button
              v-for="t in availableThemes"
              :key="t.key"
              type="button"
              class="relative rounded-xl border-2 p-4 text-left transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-accent-500 focus:ring-offset-2"
              :class="
                appearanceSettings.system_theme === t.key
                  ? 'border-accent-500 bg-accent-50/70 shadow-md'
                  : 'border-secondary-200 hover:border-accent-300 hover:bg-secondary-50'
              "
              :aria-pressed="appearanceSettings.system_theme === t.key"
              @click="appearanceSettings.system_theme = t.key"
            >
              <div class="mb-3 flex items-start justify-between">
                <div class="flex items-center gap-3">
                  <div
                    class="flex h-10 w-10 items-center justify-center rounded-lg border border-secondary-200 shadow-sm"
                    :style="{ backgroundColor: t.previewColor + '1A' }"
                  >
                    <Icon
                      :name="t.icon"
                      class="h-5 w-5"
                      :style="{ color: t.previewColor }"
                    />
                  </div>
                  <div>
                    <h4 class="text-label text-secondary-900">{{ t.name }}</h4>
                    <div class="mt-1 flex gap-1" :title="`Navigation ${t.swatches.ink} · Accent ${t.swatches.accent} · Background ${t.swatches.paper}`">
                      <span
                        v-for="(colour, role) in t.swatches"
                        :key="role"
                        class="h-3 w-3 rounded-full border border-secondary-200"
                        :style="{ backgroundColor: colour }"
                      ></span>
                    </div>
                  </div>
                </div>
                <div
                  v-if="appearanceSettings.system_theme === t.key"
                  class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-accent-600 text-white shadow"
                >
                  <Icon name="heroicons:check" class="h-4 w-4" />
                </div>
              </div>
              <p class="min-h-[32px] text-caption leading-relaxed text-secondary-600">
                {{ t.description }}
              </p>
            </button>
          </div>

          <div
            v-if="!loadingAppearance && availableThemes.length === 0"
            class="py-8 text-center text-body text-secondary-500"
          >
            Unable to load the theme list.
          </div>

          <div class="mt-5 rounded-xl border border-secondary-200 bg-secondary-50 p-4 text-caption leading-relaxed text-secondary-600">
            <p class="font-semibold text-secondary-800">Where the theme applies</p>
            <p class="mt-1">
              Admin panel, user portal (all plans), homepage and public pages, sign in / sign up,
              onboarding and checkout, notifications and the chatbot.
            </p>
            <p class="mt-1">
              Stays fixed on purpose: the NFCGo logo, status colours (success, warning, error),
              and each user's own public profile, which uses the profile theme they pick in the
              Profile Builder.
            </p>
          </div>
        </AdminSectionCard>

        <div class="flex items-center justify-end gap-3">
          <p class="mr-auto text-caption text-secondary-500">
            Changes apply immediately to all visitors once saved.
          </p>
          <button
            type="submit"
            class="admin-btn admin-btn--primary"
            :disabled="savingAppearance || loadingAppearance"
          >
            <Icon
              :name="savingAppearance ? 'heroicons:arrow-path' : 'heroicons:check'"
              class="h-4 w-4"
              :class="{ 'animate-spin': savingAppearance }"
            />
            {{ savingAppearance ? 'Saving…' : 'Save appearance' }}
          </button>
        </div>
      </form>
    </div>

    <!-- ================= PLAN PRICING TAB ================= -->
    <div v-show="activeMainTab === 'pricing'" class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h2 class="admin-panel-title">Subscription plan pricing</h2>
          <p class="text-body-sm text-secondary-500">
            Manage pricing for Basic, Premium and Business NFC card plans.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button
            class="admin-btn admin-btn--outline admin-btn--sm"
            :disabled="loadingPrices"
            @click="loadPrices"
          >
            <Icon name="heroicons:arrow-path" class="h-4 w-4" :class="{ 'animate-spin': loadingPrices }" />
            Refresh
          </button>
          <button
            class="admin-btn admin-btn--primary admin-btn--sm"
            :disabled="!hasPlanChanges || savingPlans"
            @click="saveAllPlanChanges"
          >
            <Icon name="heroicons:check" class="h-4 w-4" />
            {{ savingPlans ? 'Saving…' : 'Save all changes' }}
          </button>
        </div>
      </div>

      <AdminLoadingState v-if="loadingPrices" variant="cards" :rows="3" />

      <div v-else class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="plan in plans"
          :key="plan.id"
          class="overflow-hidden rounded-2xl border-2 bg-white shadow-sm transition-all"
          :class="getPlanBorderClass(plan.plan_type)"
        >
          <div class="p-5" :class="getPlanHeaderClass(plan.plan_type)">
            <div class="flex items-center justify-between gap-3">
              <h3 class="text-h5 capitalize text-white">{{ plan.plan_type }} plan</h3>
              <AdminStatusBadge
                :tone="plan.is_active ? 'success' : 'neutral'"
                :label="plan.is_active ? 'Active' : 'Inactive'"
              />
            </div>
            <p class="mt-1 text-body-sm text-white/85">
              {{ plan.description || 'NFC Card Plan' }}
            </p>
          </div>

          <div class="space-y-5 p-5">
            <div>
              <label class="admin-label">Price ({{ plan.currency }})</label>
              <div class="relative">
                <span
                  class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm font-medium text-secondary-500"
                >
                  {{ plan.currency }}
                </span>
                <input
                  v-model.number="plan.price"
                  type="number"
                  step="0.01"
                  min="0"
                  class="admin-field !pl-16 text-2xl font-bold"
                  :class="{ '!border-warning-400 !bg-warning-50': isPlanChanged(plan) }"
                  @input="markPlanAsChanged(plan)"
                />
              </div>
              <p
                v-if="isPlanChanged(plan)"
                class="admin-hint flex items-center text-warning-600"
              >
                <Icon name="heroicons:exclamation-triangle" class="mr-1 h-4 w-4" />
                Unsaved changes
              </p>
            </div>

            <div>
              <label class="admin-label">Description</label>
              <textarea
                v-model="plan.description"
                rows="2"
                class="admin-field text-body-sm"
                :class="{ '!border-warning-400 !bg-warning-50': isPlanChanged(plan) }"
                @input="markPlanAsChanged(plan)"
              ></textarea>
            </div>

            <div>
              <label class="admin-label">Features</label>
              <div class="space-y-2">
                <div
                  v-for="(feature, index) in plan.features"
                  :key="index"
                  class="flex items-center gap-2"
                >
                  <Icon name="heroicons:check-circle" class="h-5 w-5 shrink-0 text-success-500" />
                  <input
                    v-model="plan.features[index]"
                    type="text"
                    class="admin-field flex-1 !py-1 text-body-sm"
                    :class="{ '!border-warning-400 !bg-warning-50': isPlanChanged(plan) }"
                    @input="markPlanAsChanged(plan)"
                  />
                  <button
                    type="button"
                    title="Remove feature"
                    class="admin-icon-btn !text-error-600"
                    @click="removePlanFeature(plan, index)"
                  >
                    <Icon name="heroicons:x-mark" class="h-5 w-5" />
                  </button>
                </div>
              </div>
              <button
                type="button"
                class="admin-btn admin-btn--ghost admin-btn--sm mt-2"
                @click="addPlanFeature(plan)"
              >
                <Icon name="heroicons:plus-circle" class="h-4 w-4" />
                Add feature
              </button>
            </div>

            <div class="flex items-center justify-between border-t border-secondary-200 pt-4">
              <div>
                <p class="text-body-sm font-semibold text-secondary-900">Active status</p>
                <p class="admin-hint">Visible to users at checkout.</p>
              </div>
              <button
                type="button"
                class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                :class="plan.is_active ? 'bg-accent-500' : 'bg-secondary-300'"
                @click="togglePlanStatus(plan)"
              >
                <span
                  class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                  :class="plan.is_active ? 'translate-x-6' : 'translate-x-1'"
                ></span>
              </button>
            </div>

            <button
              v-if="isPlanChanged(plan)"
              type="button"
              :disabled="savingPlans"
              class="admin-btn admin-btn--primary w-full"
              @click="saveSinglePlan(plan)"
            >
              {{ savingPlans ? 'Saving…' : 'Save this plan' }}
            </button>
          </div>

          <div class="border-t border-secondary-200 px-5 py-3">
            <p class="text-caption text-secondary-500">
              Last updated: {{ formatPlanDate(plan.updated_at) }}
            </p>
          </div>
        </div>
      </div>

      <!-- Change summary -->
      <div
        v-if="hasPlanChanges && !loadingPrices"
        class="admin-panel admin-panel-accent"
      >
        <div class="admin-panel-body">
          <div class="flex items-start gap-3">
            <span
              class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-warning-50 text-warning-600"
            >
              <Icon name="heroicons:exclamation-triangle" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
              <p class="admin-panel-title">Unsaved changes</p>
              <p class="admin-panel-subtitle">
                You have changes in {{ changedPlansList.length }} plan(s). Save all changes to apply them.
              </p>
              <ul class="mt-3 space-y-1.5">
                <li
                  v-for="plan in changedPlansList"
                  :key="plan.id"
                  class="text-body-sm text-secondary-700"
                >
                  <span class="font-semibold capitalize text-secondary-900">{{ plan.plan_type }}</span>:
                  <span v-if="plan.originalPrice !== plan.price">
                    price {{ plan.currency }} {{ plan.originalPrice }} → {{ plan.currency }} {{ plan.price }}
                  </span>
                  <span
                    v-if="plan.originalDescription !== plan.description && plan.originalPrice !== plan.price"
                  >
                    ·
                  </span>
                  <span v-if="plan.originalDescription !== plan.description">
                    description updated
                  </span>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- Important notes -->
      <div v-if="!loadingPrices" class="admin-panel">
        <div class="admin-panel-body">
          <div class="flex items-start gap-3">
            <span
              class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-info-50 text-info-600"
            >
              <Icon name="heroicons:information-circle" class="h-5 w-5" />
            </span>
            <div>
              <p class="admin-panel-title">Important notes</p>
              <ul class="mt-2 space-y-1 text-body-sm text-secondary-600">
                <li>Price changes affect new orders immediately after saving.</li>
                <li>Existing users keep their current plan prices.</li>
                <li>Inactive plans are hidden from users during checkout.</li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- Physical card types + shipping fee -->
      <div class="border-t border-secondary-200 pt-6">
        <AdminCardTypesPricing :currency="plans[0]?.currency || 'MYR'" />
      </div>
    </div>

    <!-- ================= LEGAL DOCUMENTS TAB ================= -->
    <div v-show="activeMainTab === 'legal'" class="space-y-6">
      <div class="admin-panel">
        <div class="admin-panel-body flex flex-wrap items-center justify-between gap-3">
          <nav class="flex flex-wrap gap-1.5" aria-label="Legal document tabs">
            <button
              v-for="doc in legalDocs"
              :key="doc.slug"
              type="button"
              class="admin-btn admin-btn--sm"
              :class="activeLegalTab === doc.slug ? 'admin-btn--primary' : 'admin-btn--ghost'"
              @click="activeLegalTab = doc.slug"
            >
              {{ doc.title }}
            </button>
          </nav>
          <p class="text-caption text-secondary-500">
            Saved content goes live at <code>/legal/terms</code>, <code>/legal/privacy</code> and <code>/legal/refund</code>.
          </p>
        </div>
      </div>

      <!-- :class, not v-show: v-show on a v-for element compiled without a patch
           flag here, so switching tabs never updated the DOM. -->
      <div v-for="doc in legalDocs" :key="doc.slug" :class="{ hidden: activeLegalTab !== doc.slug }">
        <AdminLegalDocEditor :slug="doc.slug" :type="doc.type" :title="doc.title" :subtitle="doc.subtitle" />
      </div>
    </div>

    <!-- ================= PAYMENT SETTINGS TAB ================= -->
    <!-- Gateway credentials are read from the server environment (.env) and are
         shown here read-only. Everything editable below is used by checkout
         immediately. -->
    <div v-show="activeMainTab === 'payment'">
      <form class="space-y-6" @submit.prevent="savePaymentSettings">
        <AdminSectionCard
          title="Payment gateway"
          subtitle="Fiuu credentials are managed on the server, not in this panel."
        >
          <div class="admin-form-section">
            <div class="flex flex-wrap items-center gap-2">
              <AdminStatusBadge
                :status="paymentGateway.configured ? 'active' : 'inactive'"
                :label="paymentGateway.configured ? 'Connected' : 'Not configured'"
                :tone="paymentGateway.configured ? 'success' : 'danger'"
              />
              <AdminStatusBadge
                v-if="paymentGateway.environment"
                :status="paymentGateway.environment"
                :label="paymentGateway.environment === 'production' ? 'Live' : 'Sandbox'"
                :tone="paymentGateway.environment === 'production' ? 'success' : 'warning'"
              />
            </div>
            <dl class="mt-4 grid grid-cols-1 gap-3 text-body-sm sm:grid-cols-3">
              <div class="rounded-lg border border-secondary-200 bg-secondary-50 p-3">
                <dt class="text-caption uppercase tracking-wide text-secondary-500">Merchant ID</dt>
                <dd class="mt-1 font-mono text-secondary-900">{{ paymentGateway.merchant_id_masked || 'Not set' }}</dd>
              </div>
              <div class="rounded-lg border border-secondary-200 bg-secondary-50 p-3">
                <dt class="text-caption uppercase tracking-wide text-secondary-500">Verify key</dt>
                <dd class="mt-1 text-secondary-900">{{ paymentGateway.verify_key_set ? 'Set' : 'Not set' }}</dd>
              </div>
              <div class="rounded-lg border border-secondary-200 bg-secondary-50 p-3">
                <dt class="text-caption uppercase tracking-wide text-secondary-500">Secret key</dt>
                <dd class="mt-1 text-secondary-900">{{ paymentGateway.secret_key_set ? 'Set' : 'Not set' }}</dd>
              </div>
            </dl>
            <p class="mt-3 text-caption text-secondary-500">
              To change credentials or switch between sandbox and live, update
              <code>{{ (paymentGateway.env_keys || []).join(', ') }}</code> in the server's
              <code>.env</code> and reload the application. Keys are never stored in the database or sent to the browser.
            </p>
          </div>
        </AdminSectionCard>

        <AdminSectionCard
          title="Payment methods at checkout"
          subtitle="Switch off a method to hide it from customers. Changes apply immediately."
        >
          <div class="space-y-3">
            <label class="flex items-start justify-between gap-4 rounded-xl border border-secondary-200 p-4">
              <span class="min-w-0">
                <span class="block text-body-sm font-semibold text-secondary-900">Online payment</span>
                <span class="block text-caption text-secondary-500">Card, FPX online banking, DuitNow and e-wallets through Fiuu.</span>
                <span v-if="!paymentGateway.configured" class="mt-1 block text-caption text-amber-700">
                  The gateway is not configured on the server, so online payment cannot work until it is.
                </span>
              </span>
              <input v-model="paymentSettings.online_payment_enabled" type="checkbox" class="mt-1 h-5 w-5 shrink-0 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
            </label>

            <div v-if="paymentSettings.online_payment_enabled" class="rounded-xl border border-secondary-200 p-4">
              <p class="text-body-sm font-semibold text-secondary-900">E-wallets offered</p>
              <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <label
                  v-for="wallet in walletOptions"
                  :key="wallet.key"
                  class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-body-sm transition"
                  :class="paymentSettings[wallet.key] ? 'border-accent-500 bg-accent-50 text-secondary-900' : 'border-secondary-200 text-secondary-600'"
                >
                  <input v-model="paymentSettings[wallet.key]" type="checkbox" class="h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
                  {{ wallet.label }}
                </label>
              </div>
            </div>

            <label class="flex items-start justify-between gap-4 rounded-xl border border-secondary-200 p-4">
              <span class="min-w-0">
                <span class="block text-body-sm font-semibold text-secondary-900">Manual bank transfer</span>
                <span class="block text-caption text-secondary-500">Customers transfer to your account and upload a receipt for an admin to verify.</span>
              </span>
              <input v-model="paymentSettings.bank_transfer_enabled" type="checkbox" class="mt-1 h-5 w-5 shrink-0 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
            </label>
          </div>
          <p v-if="availableMethodsSummary" class="mt-3 text-caption text-secondary-500">
            Currently offered: {{ availableMethodsSummary }}
          </p>
        </AdminSectionCard>

        <AdminSectionCard
          v-if="paymentSettings.bank_transfer_enabled"
          title="Bank account for transfers"
          subtitle="Shown to customers who choose bank transfer, and on unpaid invoices."
        >
          <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
              <label class="admin-label">Bank name</label>
              <input v-model="paymentSettings.bank_name" type="text" class="admin-field" placeholder="Maybank" maxlength="100" />
              <p v-if="paymentErrors.bank_name" class="mt-1 text-caption text-red-600">{{ paymentErrors.bank_name }}</p>
            </div>
            <div>
              <label class="admin-label">Account holder</label>
              <input v-model="paymentSettings.bank_account_name" type="text" class="admin-field" placeholder="NFCGo Sdn Bhd" maxlength="150" />
            </div>
            <div>
              <label class="admin-label">Account number</label>
              <input v-model="paymentSettings.bank_account_number" type="text" inputmode="numeric" class="admin-field font-mono" placeholder="5140 1234 5678" maxlength="40" />
              <p v-if="paymentErrors.bank_account_number" class="mt-1 text-caption text-red-600">{{ paymentErrors.bank_account_number }}</p>
            </div>
            <div>
              <label class="admin-label">SWIFT code <span class="text-secondary-400">(optional)</span></label>
              <input v-model="paymentSettings.bank_swift" type="text" class="admin-field font-mono uppercase" placeholder="MBBEMYKL" maxlength="11" />
              <p v-if="paymentErrors.bank_swift" class="mt-1 text-caption text-red-600">{{ paymentErrors.bank_swift }}</p>
            </div>
          </div>
          <p v-if="!paymentSettings.bank_account_number" class="mt-3 text-caption text-amber-700">
            No account entered here, so checkout uses the accounts configured on the server. If there are none, bank transfer is hidden.
          </p>
        </AdminSectionCard>

        <AdminSectionCard
          title="Customer payment instructions"
          subtitle="Optional note shown with the bank transfer details at checkout."
        >
          <textarea
            v-model="paymentSettings.payment_instructions"
            rows="3"
            maxlength="1000"
            class="admin-field"
            placeholder="Use your order number as the transfer reference. Orders are confirmed within 1 business day."
          ></textarea>
          <p class="mt-1 text-right text-caption text-secondary-500">{{ (paymentSettings.payment_instructions || '').length }} / 1,000</p>
        </AdminSectionCard>

        <div class="flex justify-end">
          <button type="submit" :disabled="savingPayment" class="admin-btn admin-btn--primary">
            <Icon :name="savingPayment ? 'heroicons:arrow-path' : 'heroicons:check'" class="h-4 w-4" :class="{ 'animate-spin': savingPayment }" />
            {{ savingPayment ? 'Saving…' : 'Save payment settings' }}
          </button>
        </div>
      </form>
    </div>

    <!-- ================= INVOICE SETTINGS TAB ================= -->
    <!-- Letterhead used on invoice PDFs. Each invoice keeps a copy of these
         details from the day it was issued, so edits never change old invoices. -->
    <div v-show="activeMainTab === 'invoice'">
      <form class="space-y-6" @submit.prevent="saveInvoiceSettings">
        <AdminSectionCard
          title="Letterhead"
          subtitle="Company name, address, registration and tax numbers come from General → Company information. The logo is the system logo."
        >
          <div class="grid grid-cols-1 gap-3 text-body-sm sm:grid-cols-2">
            <div class="rounded-lg border border-secondary-200 bg-secondary-50 p-3">
              <p class="text-caption uppercase tracking-wide text-secondary-500">Company</p>
              <p class="mt-1 font-semibold text-secondary-900">{{ invoiceLetterhead.name || '—' }}</p>
              <p class="text-secondary-600">
                <span v-if="invoiceLetterhead.reg_no">Reg. No. {{ invoiceLetterhead.reg_no }}</span>
                <span v-if="invoiceLetterhead.reg_no && invoiceLetterhead.tax_id"> · </span>
                <span v-if="invoiceLetterhead.tax_id">Tax ID {{ invoiceLetterhead.tax_id }}</span>
              </p>
              <p class="whitespace-pre-line text-secondary-600">{{ invoiceLetterhead.address || 'No address set' }}</p>
            </div>
            <div class="rounded-lg border border-secondary-200 bg-secondary-50 p-3">
              <p class="text-caption uppercase tracking-wide text-secondary-500">Logo</p>
              <p class="mt-1 text-secondary-900">
                {{ invoiceLetterhead.has_logo ? 'System logo is printed on invoices.' : 'No PNG or JPG system logo uploaded — the company name is used instead.' }}
              </p>
              <button type="button" class="mt-2 text-body-sm font-medium text-accent-700 hover:underline" @click="activeMainTab = 'general'">
                Edit company details and logo
              </button>
            </div>
          </div>
        </AdminSectionCard>

        <AdminSectionCard title="Contact lines" subtitle="Leave blank to use the support phone, support email and app URL from General.">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
              <label class="admin-label">Billing phone</label>
              <input v-model="invoiceSettings.company_phone" type="tel" class="admin-field" maxlength="50" placeholder="+60 3-1234 5678" />
            </div>
            <div>
              <label class="admin-label">Billing email</label>
              <input v-model="invoiceSettings.company_email" type="email" class="admin-field" maxlength="150" placeholder="billing@nfcgo.com" />
              <p v-if="invoiceErrors.company_email" class="mt-1 text-caption text-red-600">{{ invoiceErrors.company_email }}</p>
            </div>
            <div>
              <label class="admin-label">Website</label>
              <input v-model="invoiceSettings.company_website" type="url" class="admin-field" maxlength="200" placeholder="https://nfcgo.com" />
              <p v-if="invoiceErrors.company_website" class="mt-1 text-caption text-red-600">{{ invoiceErrors.company_website }}</p>
            </div>
          </div>
        </AdminSectionCard>

        <AdminSectionCard title="Payment and footer" subtitle="Printed at the bottom of every invoice.">
          <div class="space-y-4">
            <label class="flex items-start justify-between gap-4 rounded-xl border border-secondary-200 p-4">
              <span>
                <span class="block text-body-sm font-semibold text-secondary-900">Show bank details on unpaid invoices</span>
                <span class="block text-caption text-secondary-500">Uses the bank account from Payment Settings.</span>
              </span>
              <input v-model="invoiceSettings.show_bank_details" type="checkbox" class="mt-1 h-5 w-5 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
            </label>
            <div>
              <label class="admin-label">Payment notes</label>
              <textarea v-model="invoiceSettings.payment_notes" rows="2" maxlength="600" class="admin-field" placeholder="Please include the invoice number as your payment reference."></textarea>
            </div>
            <div>
              <label class="admin-label">Terms</label>
              <textarea v-model="invoiceSettings.terms" rows="2" maxlength="600" class="admin-field" placeholder="Payment due upon receipt."></textarea>
            </div>
            <div>
              <label class="admin-label">Footer note</label>
              <input v-model="invoiceSettings.footer_note" type="text" maxlength="300" class="admin-field" placeholder="Thank you for choosing NFCGo." />
            </div>
          </div>
        </AdminSectionCard>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button type="button" class="admin-btn admin-btn--outline" :disabled="previewingInvoice" @click="previewInvoiceBranding">
            <Icon :name="previewingInvoice ? 'heroicons:arrow-path' : 'heroicons:eye'" class="h-4 w-4" :class="{ 'animate-spin': previewingInvoice }" />
            Preview sample invoice
          </button>
          <button type="submit" :disabled="savingInvoice" class="admin-btn admin-btn--primary">
            <Icon :name="savingInvoice ? 'heroicons:arrow-path' : 'heroicons:check'" class="h-4 w-4" :class="{ 'animate-spin': savingInvoice }" />
            {{ savingInvoice ? 'Saving…' : 'Save invoice settings' }}
          </button>
        </div>
        <p class="text-right text-caption text-secondary-500">The preview uses saved settings — save first to see your changes.</p>
      </form>
    </div>

    <!-- ================= EMAIL SETTINGS TAB ================= -->
    <div v-show="activeMainTab === 'email'">
      <form class="space-y-6" @submit.prevent="saveEmailSettings">
        <!-- SMTP Configuration -->
        <AdminSectionCard
          title="SMTP configuration"
          subtitle="Outgoing mail server credentials."
        >
          <div class="admin-form-section">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div>
                <label class="admin-label">SMTP host</label>
                <input
                  v-model="emailSettings.smtp_host"
                  type="text"
                  class="admin-field"
                  placeholder="smtp.example.com"
                />
              </div>
              <div>
                <label class="admin-label">SMTP port</label>
                <input
                  v-model.number="emailSettings.smtp_port"
                  type="number"
                  class="admin-field"
                  placeholder="587"
                />
              </div>
              <div>
                <label class="admin-label">SMTP username</label>
                <input
                  v-model="emailSettings.smtp_username"
                  type="text"
                  class="admin-field"
                  placeholder="no-reply@nfcgo.com"
                />
              </div>
              <div>
                <label class="admin-label">SMTP password</label>
                <input
                  v-model="emailSettings.smtp_password"
                  type="password"
                  class="admin-field"
                  placeholder="Enter new password to change"
                  @focus="clearSmtpPasswordMask"
                />
                <p class="admin-hint mt-1">
                  Leave as-is to keep the current password. Enter a new value to update it.
                </p>
              </div>
              <div>
                <label class="admin-label">Encryption</label>
                <select v-model="emailSettings.smtp_encryption" class="admin-field">
                  <option value="tls">TLS</option>
                  <option value="ssl">SSL</option>
                  <option value="">None</option>
                </select>
              </div>
              <div>
                <label class="admin-label">Mailer</label>
                <select v-model="emailSettings.mailer" class="admin-field">
                  <option value="smtp">SMTP</option>
                  <option value="sendmail">Sendmail</option>
                  <option value="log">Log (Debug)</option>
                </select>
              </div>
            </div>
          </div>
        </AdminSectionCard>

        <!-- From Address -->
        <AdminSectionCard
          title="Sender identity"
          subtitle="How outgoing emails are addressed."
        >
          <div class="admin-form-section">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div>
                <label class="admin-label">
                  From name <span class="text-error-600">*</span>
                </label>
                <input
                  v-model="emailSettings.from_name"
                  type="text"
                  class="admin-field"
                  placeholder="NFCGo"
                />
              </div>
              <div>
                <label class="admin-label">
                  From email <span class="text-error-600">*</span>
                </label>
                <input
                  v-model="emailSettings.from_email"
                  type="email"
                  class="admin-field"
                  :class="emailErrors.from_email ? '!border-error-500' : ''"
                  placeholder="no-reply@nfcgo.com"
                  @input="validateFromEmail"
                  @blur="validateFromEmail"
                />
                <p v-if="emailErrors.from_email" class="admin-hint mt-1 text-error-600">
                  {{ emailErrors.from_email }}
                </p>
              </div>
            </div>
          </div>
        </AdminSectionCard>

        <!-- Test Email -->
        <AdminSectionCard
          title="Test delivery"
          subtitle="Send a test email to confirm your settings."
        >
          <div class="admin-form-section">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
              <div class="flex-1">
                <label class="admin-label">Send test email to</label>
                <input
                  v-model="testEmailAddress"
                  type="email"
                  class="admin-field"
                  placeholder="admin@example.com"
                />
              </div>
              <button
                type="button"
                :disabled="sendingTestEmail"
                class="admin-btn admin-btn--outline"
                @click="sendTestEmail"
              >
                <Icon
                  name="heroicons:paper-airplane"
                  class="h-4 w-4"
                  :class="{ 'animate-pulse': sendingTestEmail }"
                />
                {{ sendingTestEmail ? 'Sending…' : 'Send test email' }}
              </button>
            </div>
          </div>
        </AdminSectionCard>

        <!-- Actions -->
        <div class="flex justify-end">
          <button
            type="submit"
            :disabled="savingEmail"
            class="admin-btn admin-btn--primary"
          >
            <Icon
              v-if="savingEmail"
              name="heroicons:arrow-path"
              class="h-4 w-4 animate-spin"
            />
            <Icon v-else name="heroicons:check" class="h-4 w-4" />
            {{ savingEmail ? 'Saving…' : 'Save email settings' }}
          </button>
        </div>
      </form>
    </div>

    <!-- ================= MAINTENANCE TAB ================= -->
    <div v-show="activeMainTab === 'maintenance'">
      <form class="space-y-6" @submit.prevent="saveMaintenanceSettings">
        <!-- Live status -->
        <div
          class="flex flex-wrap items-start gap-4 rounded-xl border-2 p-5"
          :class="
            maintenanceStatus.active
              ? 'border-error-300 bg-error-50'
              : maintenanceStatus.upcoming
                ? 'border-warning-300 bg-warning-50'
                : 'border-success-200 bg-success-50'
          "
        >
          <Icon
            :name="
              maintenanceStatus.active
                ? 'heroicons:wrench-screwdriver'
                : maintenanceStatus.upcoming
                  ? 'heroicons:clock'
                  : 'heroicons:check-circle'
            "
            class="mt-0.5 h-6 w-6 shrink-0"
            :class="
              maintenanceStatus.active
                ? 'text-error-600'
                : maintenanceStatus.upcoming
                  ? 'text-warning-600'
                  : 'text-success-600'
            "
          />
          <div class="min-w-0 flex-1">
            <p class="text-body-sm font-semibold text-secondary-900">
              <template v-if="maintenanceStatus.active">
                Maintenance is ON ({{ maintenanceStatus.mode === 'manual' ? 'manual' : 'scheduled' }})
              </template>
              <template v-else-if="maintenanceStatus.upcoming">Maintenance scheduled</template>
              <template v-else>System is online</template>
            </p>
            <p class="mt-1 text-body-sm text-secondary-600">
              <template v-if="maintenanceStatus.active && maintenanceStatus.mode === 'manual'">
                Only Super Admins can sign in. It stays on until you switch it off.
              </template>
              <template v-else-if="maintenanceStatus.active">
                Only Super Admins can sign in. Ends automatically at {{ formatMaintenanceTime(maintenanceStatus.ends_at) }}.
              </template>
              <template v-else-if="maintenanceStatus.upcoming">
                From {{ formatMaintenanceTime(maintenanceStatus.starts_at) }} to
                {{ formatMaintenanceTime(maintenanceStatus.ends_at) }}, only Super Admins will be able to sign in.
              </template>
              <template v-else>Everyone can sign in and use the system.</template>
            </p>
            <p v-if="maintenanceSettings.updated_at" class="mt-2 text-caption text-secondary-500">
              Last changed {{ formatMaintenanceTime(maintenanceSettings.updated_at) }}
              <template v-if="maintenanceSettings.updated_by">by {{ maintenanceSettings.updated_by }}</template>
            </p>
          </div>
        </div>

        <!-- Manual maintenance -->
        <AdminSectionCard
          title="Manual maintenance"
          subtitle="Switch maintenance on right now. It stays on until you switch it off."
        >
          <label
            class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-4 transition"
            :class="
              maintenanceForm.manual_enabled
                ? 'border-error-400 bg-error-50'
                : 'border-secondary-200 hover:border-secondary-300'
            "
          >
            <input
              v-model="maintenanceForm.manual_enabled"
              type="checkbox"
              class="mt-0.5 h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500"
            />
            <span class="min-w-0">
              <span class="block text-body-sm font-semibold text-secondary-900">Turn on maintenance mode now</span>
              <span class="block text-caption text-secondary-500">
                Users who are signed in are sent to the maintenance page on their next action. Super Admins keep full access; other admin roles are blocked too.
              </span>
            </span>
          </label>
        </AdminSectionCard>

        <!-- Scheduled maintenance -->
        <AdminSectionCard
          title="Scheduled maintenance"
          subtitle="Set a window. Maintenance turns on at the start time and off at the end time, by itself."
        >
          <div class="admin-form-section space-y-4">
            <label
              class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-4 transition"
              :class="
                maintenanceForm.scheduled_enabled
                  ? 'border-accent-500 bg-accent-50'
                  : 'border-secondary-200 hover:border-secondary-300'
              "
            >
              <input
                v-model="maintenanceForm.scheduled_enabled"
                type="checkbox"
                class="mt-0.5 h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500"
              />
              <span class="min-w-0">
                <span class="block text-body-sm font-semibold text-secondary-900">Use a scheduled window</span>
                <span class="block text-caption text-secondary-500">
                  Users see a notice about the upcoming window before it starts.
                </span>
              </span>
            </label>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div>
                <label class="admin-label">
                  Starts <span v-if="maintenanceForm.scheduled_enabled" class="text-error-600">*</span>
                </label>
                <input
                  v-model="maintenanceForm.scheduled_start"
                  type="datetime-local"
                  class="admin-field"
                  :disabled="!maintenanceForm.scheduled_enabled"
                />
              </div>
              <div>
                <label class="admin-label">
                  Ends <span v-if="maintenanceForm.scheduled_enabled" class="text-error-600">*</span>
                </label>
                <input
                  v-model="maintenanceForm.scheduled_end"
                  type="datetime-local"
                  class="admin-field"
                  :disabled="!maintenanceForm.scheduled_enabled"
                  :min="maintenanceForm.scheduled_start || undefined"
                />
              </div>
            </div>
            <p class="admin-hint">
              Times are in your browser's time zone ({{ browserTimeZone }}).
              <template v-if="maintenanceDuration">Window length: {{ maintenanceDuration }}.</template>
            </p>
            <p v-if="maintenanceError" class="text-body-sm text-error-600">{{ maintenanceError }}</p>
          </div>
        </AdminSectionCard>

        <!-- What users see -->
        <AdminSectionCard
          title="What users see"
          subtitle="Shown on the maintenance page and when someone tries to sign in."
        >
          <div class="admin-form-section space-y-4">
            <div>
              <label class="admin-label">Message</label>
              <textarea
                v-model="maintenanceForm.message"
                rows="3"
                maxlength="1000"
                class="admin-field"
                placeholder="We are performing scheduled maintenance. Please check back shortly."
              />
              <p class="admin-hint mt-1">{{ (maintenanceForm.message || '').length }}/1000</p>
            </div>
            <label
              class="flex cursor-pointer items-start gap-3 rounded-xl border-2 p-4 transition"
              :class="
                maintenanceForm.allow_public_profiles
                  ? 'border-accent-500 bg-accent-50'
                  : 'border-secondary-200 hover:border-secondary-300'
              "
            >
              <input
                v-model="maintenanceForm.allow_public_profiles"
                type="checkbox"
                class="mt-0.5 h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500"
              />
              <span class="min-w-0">
                <span class="block text-body-sm font-semibold text-secondary-900">Keep public profiles online</span>
                <span class="block text-caption text-secondary-500">
                  People who tap an NFC card can still see the card owner's profile. Turn off to show the maintenance page there too.
                </span>
              </span>
            </label>
          </div>
        </AdminSectionCard>

        <!-- Actions -->
        <div class="flex justify-end">
          <button
            type="submit"
            :disabled="savingMaintenance"
            class="admin-btn admin-btn--primary"
          >
            <Icon
              v-if="savingMaintenance"
              name="heroicons:arrow-path"
              class="h-4 w-4 animate-spin"
            />
            <Icon v-else name="heroicons:check" class="h-4 w-4" />
            {{ savingMaintenance ? 'Saving…' : 'Save maintenance settings' }}
          </button>
        </div>
      </form>
    </div>

    <!-- Shared confirmation dialog -->
    <AdminConfirmDialog
      v-model="confirmOpen"
      :title="confirmConfig.title"
      :message="confirmConfig.message"
      :confirm-label="confirmConfig.confirmLabel"
      :tone="confirmConfig.tone"
      :loading="confirmBusy"
      @confirm="runConfirm"
      @cancel="handleConfirmCancel"
    />
  </div>
</template>

<script setup>
useHead({
  title: "System Configuration - Admin - NFCGo",
});

definePageMeta({
  middleware: ["auth", "admin"],
  layout: "admin-management",
});

const { $api, $toast } = useNuxtApp();

// Confirmation dialog state
const confirmOpen = ref(false);
const confirmBusy = ref(false);
const confirmConfig = ref({
  title: "",
  message: "",
  confirmLabel: "Confirm",
  tone: "primary",
});
let confirmAction = null;
let confirmCancelAction = null;

const askConfirm = (config, action, onCancel = null) => {
  confirmConfig.value = { confirmLabel: "Confirm", tone: "primary", ...config };
  confirmAction = action;
  confirmCancelAction = onCancel;
  confirmOpen.value = true;
};

const runConfirm = async () => {
  if (!confirmAction) return;
  confirmBusy.value = true;
  try {
    await confirmAction();
  } finally {
    confirmBusy.value = false;
    confirmOpen.value = false;
    confirmAction = null;
    confirmCancelAction = null;
  }
};

const handleConfirmCancel = () => {
  const cb = confirmCancelAction;
  confirmAction = null;
  confirmCancelAction = null;
  if (cb) cb();
};

// ================= MAIN TABS =================
const mainTabs = [
  { id: 'general', name: 'General', icon: 'heroicons:cog-6-tooth' },
  { id: 'appearance', name: 'Appearance', icon: 'heroicons:swatch' },
  { id: 'pricing', name: 'Plan Pricing', icon: 'heroicons:currency-dollar' },
  { id: 'legal', name: 'Legal Documents', icon: 'heroicons:scale' },
  { id: 'payment', name: 'Payment Settings', icon: 'heroicons:credit-card' },
  { id: 'invoice', name: 'Invoices', icon: 'heroicons:document-text' },
  { id: 'email', name: 'Email Settings', icon: 'heroicons:envelope' },
  { id: 'maintenance', name: 'Maintenance', icon: 'heroicons:wrench-screwdriver' },
];
const route = useRoute();
const activeMainTab = ref(
  mainTabs.some((t) => t.id === route.query.tab) ? route.query.tab : 'general'
);

// ================= MAINTENANCE MODE =================
// Manual switch + scheduled window. While active only Super Admins can sign in.
// Times are edited as <input type="datetime-local"> (browser time zone) and
// sent to the API as ISO strings; the API stores them in UTC.
const maintenanceSettings = reactive({ updated_at: null, updated_by: null });
const maintenanceStatus = reactive({ active: false, mode: null, upcoming: false, starts_at: null, ends_at: null });
const maintenanceForm = reactive({
  manual_enabled: false,
  scheduled_enabled: false,
  scheduled_start: '',
  scheduled_end: '',
  message: '',
  allow_public_profiles: true,
});
const savingMaintenance = ref(false);
const maintenanceError = ref('');
const browserTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'local time';

// ISO (UTC) -> "YYYY-MM-DDTHH:mm" in the browser's time zone
const isoToLocalInput = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};
const localInputToIso = (value) => {
  if (!value) return null;
  const d = new Date(value);
  return Number.isNaN(d.getTime()) ? null : d.toISOString();
};
const formatMaintenanceTime = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
};
const maintenanceDuration = computed(() => {
  if (!maintenanceForm.scheduled_enabled) return '';
  const start = new Date(maintenanceForm.scheduled_start);
  const end = new Date(maintenanceForm.scheduled_end);
  const mins = Math.round((end - start) / 60000);
  if (!Number.isFinite(mins) || mins <= 0) return '';
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  return [h ? `${h}h` : '', m ? `${m}m` : ''].filter(Boolean).join(' ');
});

const applyMaintenanceResponse = (data) => {
  if (!data) return;
  const s = data.settings || {};
  Object.assign(maintenanceForm, {
    manual_enabled: !!s.manual_enabled,
    scheduled_enabled: !!s.scheduled_enabled,
    scheduled_start: isoToLocalInput(s.scheduled_start),
    scheduled_end: isoToLocalInput(s.scheduled_end),
    message: s.message || '',
    allow_public_profiles: s.allow_public_profiles !== false,
  });
  maintenanceSettings.updated_at = s.updated_at || null;
  maintenanceSettings.updated_by = s.updated_by || null;
  Object.assign(maintenanceStatus, data.status || {});
};

const loadMaintenanceSettings = async () => {
  try {
    const response = await $api.get('/admin/system-settings/maintenance');
    if (response.success) applyMaintenanceResponse(response.data);
  } catch (e) {
    console.error('Failed to load maintenance settings:', e);
  }
};

const submitMaintenanceSettings = async () => {
  savingMaintenance.value = true;
  try {
    const response = await $api.post('/admin/system-settings/maintenance', {
      manual_enabled: maintenanceForm.manual_enabled,
      scheduled_enabled: maintenanceForm.scheduled_enabled,
      scheduled_start: maintenanceForm.scheduled_enabled ? localInputToIso(maintenanceForm.scheduled_start) : null,
      scheduled_end: maintenanceForm.scheduled_enabled ? localInputToIso(maintenanceForm.scheduled_end) : null,
      message: maintenanceForm.message,
      allow_public_profiles: maintenanceForm.allow_public_profiles,
    });
    if (response.success) {
      applyMaintenanceResponse(response.data);
      $toast.success(
        maintenanceStatus.active
          ? 'Maintenance mode is on. Only Super Admins can sign in.'
          : maintenanceStatus.upcoming
            ? 'Maintenance scheduled'
            : 'Maintenance settings saved'
      );
    }
  } catch (e) {
    maintenanceError.value = e?.data?.message || 'Failed to save maintenance settings';
    $toast.error(maintenanceError.value);
  } finally {
    savingMaintenance.value = false;
  }
};

const saveMaintenanceSettings = () => {
  maintenanceError.value = '';
  if (maintenanceForm.scheduled_enabled) {
    if (!maintenanceForm.scheduled_start || !maintenanceForm.scheduled_end) {
      maintenanceError.value = 'Pick both a start and an end time.';
      return;
    }
    if (new Date(maintenanceForm.scheduled_end) <= new Date(maintenanceForm.scheduled_start)) {
      maintenanceError.value = 'The end time must be after the start time.';
      return;
    }
    if (new Date(maintenanceForm.scheduled_end) <= new Date()) {
      maintenanceError.value = 'The end time is already in the past.';
      return;
    }
  }

  // Turning manual maintenance on locks everyone else out immediately — confirm it.
  const turningOnNow =
    maintenanceForm.manual_enabled && !(maintenanceStatus.active && maintenanceStatus.mode === 'manual');
  const scheduleStartsNow =
    maintenanceForm.scheduled_enabled &&
    !maintenanceStatus.active &&
    new Date(maintenanceForm.scheduled_start) <= new Date();

  if (turningOnNow || scheduleStartsNow) {
    askConfirm(
      {
        title: 'Turn on maintenance mode now?',
        message: 'Everyone except Super Admins (including other admin roles) will be signed out of the app and blocked from signing in until maintenance ends.',
        confirmLabel: 'Turn on',
        tone: 'danger',
      },
      submitMaintenanceSettings
    );
    return;
  }
  submitMaintenanceSettings();
};

// ================= APPEARANCE (SYSTEM THEME) =================
// Admin-only, system-wide colour theme. Applied to every visitor — end users
// cannot change it, and unset values fall back to Ink & Brass (zoraPro).
const { getThemes, applySystemTheme } = useTheme();
const availableThemes = getThemes();
const appearanceSettings = reactive({ system_theme: 'zoraPro' });
const loadingAppearance = ref(false);
const savingAppearance = ref(false);

const loadAppearanceSettings = async () => {
  loadingAppearance.value = true;
  try {
    const response = await $api.get('/admin/system-settings/appearance');
    if (response.success && response.data?.system_theme) {
      appearanceSettings.system_theme = response.data.system_theme;
    }
  } catch (error) {
    console.error('Error loading appearance settings:', error);
    $toast.error(error?.data?.message || 'Failed to load appearance settings');
  } finally {
    loadingAppearance.value = false;
  }
};

const saveAppearanceSettings = async () => {
  savingAppearance.value = true;
  try {
    const response = await $api.post('/admin/system-settings/appearance', {
      system_theme: appearanceSettings.system_theme,
    });
    if (response.success) {
      applySystemTheme(response.data?.system_theme || appearanceSettings.system_theme);
      $toast.success('System theme updated for all users');
    }
  } catch (error) {
    console.error('Error saving appearance settings:', error);
    $toast.error(error?.data?.message || 'Failed to save appearance settings');
  } finally {
    savingAppearance.value = false;
  }
};

// ================= GENERAL SETTINGS =================
const savingGeneral = ref(false);
const uploadingLogo = ref(false);
const uploadingFavicon = ref(false);
const logoFileInput = ref(null);
const faviconFileInput = ref(null);

// Plain object File storage to bypass Vue 3 reactive() proxy wrapping
// (Native File inside reactive proxy coerces to [object Object] in FormData)
const __brandFiles = Object.create(null);
let __uploadLogoSubmitLock = false;
let __uploadFaviconSubmitLock = false;
const generalSettings = reactive({
  app_name: 'NFCGo',
  app_url: 'https://nfcgo.com',
  support_email: 'support@nfcgo.com',
  support_phone: '+60 12-345 6789',
  company_name: 'NFCGo Sdn Bhd',
  company_address: '',
  company_reg_no: '',
  company_tax_id: '',
  default_currency: 'MYR',
  default_language: 'en',
  default_timezone: 'Asia/Kuala_Lumpur',
  system_logo_url: '',
  system_favicon_url: '',
});

const handleLogoFileSelect = async (event) => {
  const file = event.target.files[0];
  if (!file) return;

  const allowedTypes = ['image/png', 'image/svg+xml', 'image/jpeg', 'image/webp'];
  if (!allowedTypes.includes(file.type)) {
    $toast.error('Invalid file type. Allowed: PNG, SVG, JPEG, WebP');
    if (logoFileInput.value) logoFileInput.value.value = '';
    return;
  }
  if (file.size > 2 * 1024 * 1024) {
    $toast.error('Logo file size must be less than 2MB');
    if (logoFileInput.value) logoFileInput.value.value = '';
    return;
  }

  // Store in plain object (non-reactive) to bypass Vue proxy wrapping
  __brandFiles.logo = file;

  // Sync scalar lock guard FIRST (before any await) to prevent double-submit in same tick
  if (__uploadLogoSubmitLock) return;
  __uploadLogoSubmitLock = true;
  uploadingLogo.value = true;
  try {
    const formData = new FormData();
    // Append DIRECTLY from plain object — use native File, bypass Proxy
    const logoFile = __brandFiles.logo;
    if (logoFile instanceof File && logoFile.size > 0) {
      formData.append('logo', logoFile, logoFile.name);
    }
    const response = await $api.post('/admin/system-settings/brand/upload-logo', formData);
    if (response.success) {
      // Prefer `public_url` when present — it is an APP_URL-based
      // absolute URL that definitely hits the /storage fallback route,
      // so even when the storage:link symlink is missing on Windows
      // or aaPanel, the preview <img> will resolve correctly.
      // Fall back to `url` (Storage::disk('public')->url() output) for
      // environments where a custom S3-compatible disk is in use.
      generalSettings.system_logo_url =
        (response.public_url && String(response.public_url).trim()) ||
        (response.url && String(response.url).trim()) ||
        '';
      // Also store the storage-relative path for sidebar/header consumers
      // that prepend a dynamic base via useRuntimeConfig.
      if (response.path) {
        generalSettings.system_logo_path = response.path;
      }
      $toast.success('System logo uploaded successfully');
      if (window) window.dispatchEvent(new CustomEvent('admin-brand-updated'));
    }
  } catch (e) {
    console.error('Error uploading logo:', e);
    // Flatten Laravel validation errors object
    let errMsg = e?.data?.message || 'Failed to upload logo';
    const valErrors = e?.data?.errors;
    if (valErrors && typeof valErrors === 'object') {
      const firstField = Object.keys(valErrors)[0];
      if (firstField && Array.isArray(valErrors[firstField]) && valErrors[firstField][0]) {
        errMsg = valErrors[firstField][0];
      }
    }
    $toast.error(errMsg);
  } finally {
    uploadingLogo.value = false;
    __uploadLogoSubmitLock = false;
    __brandFiles.logo = null;
    if (logoFileInput.value) logoFileInput.value.value = '';
  }
};

const removeLogo = () => {
  askConfirm(
    {
      title: 'Remove system logo',
      message: 'Remove the system logo? The default logo will be used instead.',
      confirmLabel: 'Remove',
      tone: 'danger',
    },
    async () => {
      try {
        const response = await $api.post('/admin/system-settings/brand/remove-logo');
        if (response.success) {
          generalSettings.system_logo_url = '';
          $toast.success('System logo removed successfully');
          if (window) window.dispatchEvent(new CustomEvent('admin-brand-updated'));
        }
      } catch (e) {
        console.error('Error removing logo:', e);
        $toast.error(e?.data?.message || 'Failed to remove logo');
      }
    }
  );
};

const handleFaviconFileSelect = async (event) => {
  const file = event.target.files[0];
  if (!file) return;

  const allowedTypes = ['image/x-icon', 'image/png', 'image/vnd.microsoft.icon'];
  if (!allowedTypes.includes(file.type)) {
    $toast.error('Invalid file type. Allowed: ICO, PNG');
    if (faviconFileInput.value) faviconFileInput.value.value = '';
    return;
  }
  if (file.size > 500 * 1024) {
    $toast.error('Favicon file size must be less than 500KB');
    if (faviconFileInput.value) faviconFileInput.value.value = '';
    return;
  }

  // Store in plain object (non-reactive) to bypass Vue proxy wrapping
  __brandFiles.favicon = file;

  // Sync scalar lock guard FIRST (before any await) to prevent double-submit in same tick
  if (__uploadFaviconSubmitLock) return;
  __uploadFaviconSubmitLock = true;
  uploadingFavicon.value = true;
  try {
    const formData = new FormData();
    // Append DIRECTLY from plain object — use native File, bypass Proxy
    const faviconFile = __brandFiles.favicon;
    if (faviconFile instanceof File && faviconFile.size > 0) {
      formData.append('favicon', faviconFile, faviconFile.name);
    }
    const response = await $api.post('/admin/system-settings/brand/upload-favicon', formData);
    if (response.success) {
      generalSettings.system_favicon_url = response.url;
      $toast.success('System favicon uploaded successfully');
      if (window) window.dispatchEvent(new CustomEvent('admin-brand-updated'));
    }
  } catch (e) {
    console.error('Error uploading favicon:', e);
    // Flatten Laravel validation errors object
    let errMsg = e?.data?.message || 'Failed to upload favicon';
    const valErrors = e?.data?.errors;
    if (valErrors && typeof valErrors === 'object') {
      const firstField = Object.keys(valErrors)[0];
      if (firstField && Array.isArray(valErrors[firstField]) && valErrors[firstField][0]) {
        errMsg = valErrors[firstField][0];
      }
    }
    $toast.error(errMsg);
  } finally {
    uploadingFavicon.value = false;
    __uploadFaviconSubmitLock = false;
    __brandFiles.favicon = null;
    if (faviconFileInput.value) faviconFileInput.value.value = '';
  }
};

const removeFavicon = () => {
  askConfirm(
    {
      title: 'Remove system favicon',
      message: 'Remove the system favicon? The default favicon will be used instead.',
      confirmLabel: 'Remove',
      tone: 'danger',
    },
    async () => {
      try {
        const response = await $api.post('/admin/system-settings/brand/remove-favicon');
        if (response.success) {
          generalSettings.system_favicon_url = '';
          $toast.success('System favicon removed successfully');
          if (window) window.dispatchEvent(new CustomEvent('admin-brand-updated'));
        }
      } catch (e) {
        console.error('Error removing favicon:', e);
        $toast.error(e?.data?.message || 'Failed to remove favicon');
      }
    }
  );
};

const loadGeneralSettings = async () => {
  try {
    const response = await $api.get('/admin/system-settings/general');
    if (response.success && response.data) {
      // Merge raw response into reactive model
      Object.assign(generalSettings, response.data);

      // If `system_logo_public_url` exists (generated by the new backend
      // upload flow which builds an APP_URL-prefixed absolute URL) and
      // `system_logo_url` is either empty or a same-host /storage path
      // that the SPA on a different port may not reach, upgrade to the
      // reachable public URL so preview loads reliably.
      if (
        response.data.system_logo_public_url &&
        String(response.data.system_logo_public_url).trim()
      ) {
        const currentUrl = String(generalSettings.system_logo_url || '').trim();
        const isRelativeOrEmpty =
          !currentUrl ||
          currentUrl.startsWith('/') ||
          currentUrl.startsWith('data:') === false &&
            !/^https?:\/\//i.test(currentUrl);
        if (isRelativeOrEmpty) {
          generalSettings.system_logo_url = String(
            response.data.system_logo_public_url
          ).trim();
        }
      }
      if (response.data.system_logo_path) {
        generalSettings.system_logo_path = response.data.system_logo_path;
      }
      if (
        response.data.system_favicon_public_url &&
        String(response.data.system_favicon_public_url).trim() &&
        !String(generalSettings.system_favicon_url || '').trim().startsWith('http')
      ) {
        generalSettings.system_favicon_url = String(
          response.data.system_favicon_public_url
        ).trim();
      }
    }
  } catch (error) {
    console.log('No saved general settings found, using defaults');
  }
};

const saveGeneralSettings = async () => {
  savingGeneral.value = true;
  try {
    const response = await $api.post('/admin/system-settings/general', generalSettings);
    if (response.success) {
      $toast.success('General settings saved successfully');
    }
  } catch (error) {
    console.error('Error saving general settings:', error);
    $toast.error(error?.data?.message || 'Failed to save general settings');
  } finally {
    savingGeneral.value = false;
  }
};

// ================= PLAN PRICING =================
const plans = ref([]);
const loadingPrices = ref(false);
const savingPlans = ref(false);
const changedPlanIds = ref(new Set());

const loadPrices = async () => {
  loadingPrices.value = true;
  try {
    const response = await $api.get('/admin/plan-prices');
    if (response.success) {
      plans.value = response.data.map(plan => ({
        ...plan,
        originalPrice: plan.price,
        originalDescription: plan.description,
        originalFeatures: [...(plan.features || [])],
        originalIsActive: plan.is_active,
      }));
      changedPlanIds.value.clear();
    }
  } catch (error) {
    console.error('Error loading plan prices:', error);
    $toast.error('Failed to load plan prices');
  } finally {
    loadingPrices.value = false;
  }
};

const isPlanChanged = (plan) => changedPlanIds.value.has(plan.id);

const markPlanAsChanged = (plan) => {
  const featuresChanged = JSON.stringify(plan.features) !== JSON.stringify(plan.originalFeatures);
  const hasChanges =
    plan.price !== plan.originalPrice ||
    plan.description !== plan.originalDescription ||
    plan.is_active !== plan.originalIsActive ||
    featuresChanged;

  if (hasChanges) {
    changedPlanIds.value.add(plan.id);
  } else {
    changedPlanIds.value.delete(plan.id);
  }
};

const addPlanFeature = (plan) => {
  if (!plan.features) plan.features = [];
  plan.features.push('New feature');
  markPlanAsChanged(plan);
};

const removePlanFeature = (plan, index) => {
  plan.features.splice(index, 1);
  markPlanAsChanged(plan);
};

const togglePlanStatus = (plan) => {
  plan.is_active = !plan.is_active;
  markPlanAsChanged(plan);
};

const saveSinglePlan = async (plan) => {
  savingPlans.value = true;
  try {
    const response = await $api.put(`/admin/plan-prices/${plan.id}`, {
      price: plan.price,
      description: plan.description,
      features: plan.features,
      is_active: plan.is_active,
    });
    if (response.success) {
      plan.originalPrice = plan.price;
      plan.originalDescription = plan.description;
      plan.originalFeatures = [...plan.features];
      plan.originalIsActive = plan.is_active;
      changedPlanIds.value.delete(plan.id);
      $toast.success(`${plan.plan_type} plan updated successfully`);
    }
  } catch (error) {
    console.error('Error saving plan:', error);
    $toast.error(error.data?.message || 'Failed to update plan');
  } finally {
    savingPlans.value = false;
  }
};

const saveAllPlanChanges = async () => {
  if (!hasPlanChanges.value) return;
  savingPlans.value = true;
  try {
    const updates = changedPlansList.value.map(plan => ({
      id: plan.id,
      price: plan.price,
      description: plan.description,
      features: plan.features,
      is_active: plan.is_active,
    }));
    const promises = updates.map(update =>
      $api.put(`/admin/plan-prices/${update.id}`, update)
    );
    await Promise.all(promises);
    await loadPrices();
    $toast.success('All plan prices updated successfully');
  } catch (error) {
    console.error('Error saving all changes:', error);
    $toast.error('Failed to save all changes');
  } finally {
    savingPlans.value = false;
  }
};

const hasPlanChanges = computed(() => changedPlanIds.value.size > 0);
const changedPlansList = computed(() =>
  plans.value.filter(plan => changedPlanIds.value.has(plan.id))
);

const getPlanBorderClass = (planType) => {
  switch (planType) {
    case 'basic': return 'border-info-300 hover:border-info-400';
    case 'premium': return 'border-accent-300 hover:border-accent-400';
    case 'business': return 'border-success-300 hover:border-success-400';
    default: return 'border-secondary-300';
  }
};

const getPlanHeaderClass = (planType) => {
  switch (planType) {
    case 'basic': return 'bg-gradient-to-r from-info-500 to-info-600';
    case 'premium': return 'bg-gradient-to-r from-accent-500 to-accent-600';
    case 'business': return 'bg-gradient-to-r from-success-500 to-success-600';
    default: return 'bg-secondary-500';
  }
};

const formatPlanDate = (dateString) => {
  if (!dateString) return 'Never';
  return new Date(dateString).toLocaleDateString('en-MY', {
    year: 'numeric', month: 'short', day: 'numeric',
    hour: '2-digit', minute: '2-digit',
  });
};

// ================= LEGAL DOCUMENTS =================
// Each document is edited by <AdminLegalDocEditor>, which loads and saves it
// itself and publishes it at /legal/<slug>.
const legalDocs = [
  { slug: 'terms', type: 'terms_of_service', title: 'Terms of Service', subtitle: 'Rules for using NFCGo. Linked from the footer, sign-up and checkout.' },
  { slug: 'privacy', type: 'privacy_policy', title: 'Privacy Policy', subtitle: 'How NFCGo collects and uses personal data. Linked from the footer, sign-up and checkout.' },
  { slug: 'refund', type: 'refund_policy', title: 'Refund Policy', subtitle: 'When and how customers can get a refund. Linked from the footer and checkout.' },
];
const activeLegalTab = ref('terms');


// ================= PAYMENT SETTINGS =================
// Only non-secret options are editable; gateway keys live in the server .env
// and come back masked in `gateway`.
const savingPayment = ref(false);
const paymentSettings = reactive({
  online_payment_enabled: true,
  bank_transfer_enabled: true,
  bank_name: '',
  bank_account_name: '',
  bank_account_number: '',
  bank_swift: '',
  ewallet_tng: true,
  ewallet_grabpay: true,
  ewallet_boost: true,
  ewallet_shopeepay: true,
  payment_instructions: '',
});
const paymentGateway = reactive({});
const paymentAvailable = ref({});
const paymentErrors = reactive({ bank_name: '', bank_account_number: '', bank_swift: '' });
const walletOptions = [
  { key: 'ewallet_tng', label: "Touch 'n Go" },
  { key: 'ewallet_grabpay', label: 'GrabPay' },
  { key: 'ewallet_boost', label: 'Boost' },
  { key: 'ewallet_shopeepay', label: 'ShopeePay' },
];
const methodLabels = { card: 'Card', fpx: 'FPX', duitnow: 'DuitNow', ewallet: 'E-wallet', manual_bank: 'Bank transfer' };
const availableMethodsSummary = computed(() =>
  Object.entries(paymentAvailable.value || {})
    .filter(([, on]) => on)
    .map(([key]) => methodLabels[key] || key)
    .join(', ') || 'none'
);

const applyPaymentResponse = (response) => {
  if (response?.data) Object.assign(paymentSettings, response.data);
  if (response?.gateway) Object.assign(paymentGateway, response.gateway);
  if (response?.available_methods) paymentAvailable.value = response.available_methods;
};

const loadPaymentSettings = async () => {
  try {
    const response = await $api.get('/admin/system-settings/payment');
    if (response.success) applyPaymentResponse(response);
  } catch (e) {
    console.error('Failed to load payment settings', e);
    $toast.error('Failed to load payment settings');
  }
};

const savePaymentSettings = async () => {
  Object.keys(paymentErrors).forEach((k) => (paymentErrors[k] = ''));
  savingPayment.value = true;
  try {
    const response = await $api.post('/admin/system-settings/payment', { ...paymentSettings });
    if (response.success) {
      $toast.success(response.message || 'Payment settings saved');
      await loadPaymentSettings();
    }
  } catch (e) {
    const errors = e?.data?.errors || e?.response?.data?.errors || {};
    Object.keys(paymentErrors).forEach((k) => (paymentErrors[k] = errors[k]?.[0] || ''));
    $toast.error(e?.data?.message || e?.response?.data?.message || 'Failed to save payment settings');
  } finally {
    savingPayment.value = false;
  }
};

// ================= INVOICE SETTINGS =================
const savingInvoice = ref(false);
const previewingInvoice = ref(false);
const invoiceSettings = reactive({
  company_phone: '',
  company_email: '',
  company_website: '',
  footer_note: '',
  payment_notes: '',
  terms: '',
  show_bank_details: true,
});
const invoiceLetterhead = reactive({});
const invoiceErrors = reactive({ company_email: '', company_website: '' });

const loadInvoiceSettings = async () => {
  try {
    const response = await $api.get('/admin/system-settings/invoice');
    if (response.success) {
      Object.assign(invoiceSettings, response.data || {});
      Object.assign(invoiceLetterhead, response.letterhead || {});
    }
  } catch (e) {
    console.error('Failed to load invoice settings', e);
  }
};

const saveInvoiceSettings = async () => {
  Object.keys(invoiceErrors).forEach((k) => (invoiceErrors[k] = ''));
  savingInvoice.value = true;
  try {
    const response = await $api.post('/admin/system-settings/invoice', { ...invoiceSettings });
    if (response.success) {
      $toast.success(response.message || 'Invoice settings saved');
      await loadInvoiceSettings();
    }
  } catch (e) {
    const errors = e?.data?.errors || e?.response?.data?.errors || {};
    Object.keys(invoiceErrors).forEach((k) => (invoiceErrors[k] = errors[k]?.[0] || ''));
    $toast.error(e?.data?.message || e?.response?.data?.message || 'Failed to save invoice settings');
  } finally {
    savingInvoice.value = false;
  }
};

// The PDF needs the bearer token, so fetch it and open a blob URL.
const previewInvoiceBranding = async () => {
  previewingInvoice.value = true;
  const tab = window.open('', '_blank');
  try {
    const token = useCookie('auth-token').value;
    const res = await fetch(`${useRuntimeConfig().public.apiBaseUrl}/admin/system-settings/invoice/preview`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/pdf' },
    });
    if (!res.ok) throw new Error('Preview failed');
    const url = URL.createObjectURL(await res.blob());
    if (tab) tab.location.href = url;
    else window.open(url, '_blank');
  } catch (e) {
    if (tab) tab.close();
    $toast.error('The sample invoice could not be generated');
  } finally {
    previewingInvoice.value = false;
  }
};

// ================= EMAIL SETTINGS =================
const savingEmail = ref(false);
const sendingTestEmail = ref(false);
const testEmailAddress = ref('');
const emailErrors = reactive({ from_email: '' });
const emailSettings = reactive({
  smtp_host: '',
  smtp_port: 587,
  smtp_username: '',
  smtp_password: '',
  smtp_encryption: 'tls',
  mailer: 'smtp',
  from_name: 'NFCGo',
  from_email: 'no-reply@nfcgo.com',
});

const clearSmtpPasswordMask = () => {
  if (emailSettings.smtp_password === '********') {
    emailSettings.smtp_password = '';
  }
};

const validateFromEmail = () => {
  const email = String(emailSettings.from_email || '').trim();
  if (!email) {
    emailErrors.from_email = 'From email is required';
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    emailErrors.from_email = 'Please enter a valid email address';
  } else {
    emailErrors.from_email = '';
  }
  return !emailErrors.from_email;
};

const loadEmailSettings = async () => {
  try {
    const response = await $api.get('/admin/system-settings/email');
    if (response.success && response.data) {
      Object.assign(emailSettings, response.data);
    }
  } catch (e) { console.log('No saved email settings found, using defaults'); }
};

const saveEmailSettings = async () => {
  if (!validateFromEmail()) {
    $toast.error('Please fix the errors in the email settings form');
    return;
  }
  savingEmail.value = true;
  try {
    const response = await $api.post('/admin/system-settings/email', emailSettings);
    if (response.success) {
      $toast.success('Email settings saved successfully');
    }
  } catch (e) {
    console.error('Error saving email settings:', e);
    $toast.error(e?.data?.message || 'Failed to save email settings');
  } finally {
    savingEmail.value = false;
  }
};

const sendTestEmail = async () => {
  if (!testEmailAddress.value) {
    $toast.error('Please enter an email address');
    return;
  }
  sendingTestEmail.value = true;
  try {
    const response = await $api.post('/admin/system-settings/email/test', {
      to: testEmailAddress.value,
    });
    if (response.success) {
      $toast.success('Test email sent successfully! Please check your inbox.');
    }
  } catch (e) {
    console.error('Error sending test email:', e);
    $toast.error(e?.data?.message || 'Failed to send test email');
  } finally {
    sendingTestEmail.value = false;
  }
};

// ================= LIFECYCLE =================
onMounted(async () => {
  await loadGeneralSettings();
  await loadAppearanceSettings();
  await loadPrices();
  await loadPaymentSettings();
  await loadInvoiceSettings();
  await loadEmailSettings();
  await loadMaintenanceSettings();
});

onBeforeRouteLeave(async (to, from) => {
  if (!hasPlanChanges.value) return true;
  return await new Promise((resolve) => {
    askConfirm(
      {
        title: 'Discard unsaved changes?',
        message: 'You have unsaved plan changes. Leave without saving?',
        confirmLabel: 'Leave',
        tone: 'danger',
      },
      () => resolve(true),
      () => resolve(false)
    );
  });
});
</script>
