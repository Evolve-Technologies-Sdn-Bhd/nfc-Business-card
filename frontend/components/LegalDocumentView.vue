<!--
  LegalDocumentView — shows one published legal document (terms / privacy /
  refund) with a Download PDF action. Used by the /legal/<slug> pages and by
  the Terms / Privacy / Refund modals on sign-up and checkout.

  Content comes from Admin → Configuration → Legal Documents via
  GET /legal/page/<slug> (already sanitised HTML). When only a PDF was
  uploaded, that PDF is embedded instead.
-->
<template>
  <div class="legal-doc-view">
    <!-- Loading -->
    <div v-if="pending" class="flex items-center justify-center gap-2 py-16 text-body-sm text-secondary-500" role="status">
      <span class="h-5 w-5 animate-spin rounded-full border-2 border-secondary-200 border-t-accent-500"></span>
      Loading {{ fallbackTitle }}…
    </div>

    <!-- Not published / error -->
    <div v-else-if="error || !doc" class="rounded-2xl border border-secondary-200 bg-secondary-50 p-8 text-center">
      <Icon name="heroicons:document-text" class="mx-auto h-10 w-10 text-secondary-400" aria-hidden="true" />
      <p class="mt-3 font-semibold text-secondary-900">{{ fallbackTitle }} is not available yet</p>
      <p class="mt-1 text-body-sm text-secondary-600">{{ errorMessage }}</p>
      <button type="button" class="btn-secondary mt-4 px-4 py-2 text-button" @click="refresh()">Try again</button>
    </div>

    <template v-else>
      <!-- Meta + actions -->
      <div
        class="flex flex-wrap items-center gap-3"
        :class="compact ? 'mb-4 border-b border-secondary-200 pb-4' : 'mb-8 rounded-2xl border border-secondary-200 bg-white px-5 py-4 shadow-sm'"
      >
        <dl class="mr-auto flex flex-wrap gap-x-6 gap-y-1 text-body-sm">
          <div v-if="doc.version" class="flex gap-1.5">
            <dt class="text-secondary-500">Version</dt>
            <dd class="font-semibold text-secondary-900">{{ doc.version }}</dd>
          </div>
          <div v-if="doc.effective_date" class="flex gap-1.5">
            <dt class="text-secondary-500">Effective</dt>
            <dd class="font-semibold text-secondary-900">{{ formatDate(doc.effective_date) }}</dd>
          </div>
          <div v-if="doc.updated_at" class="flex gap-1.5">
            <dt class="text-secondary-500">Last updated</dt>
            <dd class="font-semibold text-secondary-900">{{ formatDate(doc.updated_at) }}</dd>
          </div>
        </dl>
        <div class="flex flex-wrap gap-2">
          <NuxtLink
            v-if="compact"
            :to="`/legal/${slug}`"
            target="_blank"
            class="btn border border-secondary-300 bg-white px-3 py-2 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400"
          >
            <Icon name="heroicons:arrow-top-right-on-square" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Open page
          </NuxtLink>
          <button
            v-if="!compact"
            type="button"
            class="btn border border-secondary-300 bg-white px-3 py-2 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400"
            @click="printPage"
          >
            <Icon name="heroicons:printer" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Print
          </button>
          <a :href="downloadUrl" class="btn-accent px-4 py-2 text-button" :download="downloadName">
            <Icon name="heroicons:arrow-down-tray" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Download PDF
          </a>
        </div>
      </div>

      <!-- Written content -->
      <article v-if="doc.content_html" class="legal-prose" v-html="doc.content_html"></article>

      <!-- PDF-only document -->
      <div v-else-if="doc.pdf" class="overflow-hidden rounded-2xl border border-secondary-200 bg-secondary-50">
        <iframe
          :src="viewUrl"
          :title="doc.title"
          class="block w-full"
          :style="{ height: compact ? 'calc(85vh - 260px)' : '80vh', minHeight: '420px' }"
        ></iframe>
      </div>
    </template>
  </div>
</template>

<script setup>
const props = defineProps({
  slug: { type: String, required: true }, // terms | privacy | refund
  compact: { type: Boolean, default: false }, // modal layout
})

const emit = defineEmits(['loaded'])

const TITLES = { terms: 'Terms of Service', privacy: 'Privacy Policy', refund: 'Refund Policy' }
const fallbackTitle = computed(() => TITLES[props.slug] || 'This document')

const { $api } = useNuxtApp()
const config = useRuntimeConfig()
const apiBase = (config.public.apiBaseUrl || 'http://localhost:8000/api').replace(/\/$/, '')

const doc = ref(null)
const pending = ref(true)
const error = ref(null)

const errorMessage = computed(() =>
  error.value?.response?.status === 404
    ? 'It has not been published yet. Please check back later.'
    : 'We could not load it right now. Please try again.'
)

// Build from the configured API base (not the server's URL) so it works behind proxies.
const downloadUrl = computed(() => `${apiBase}/legal/pdf/${props.slug}/download`)
const viewUrl = computed(() => `${apiBase}/legal/pdf/${props.slug}/view`)
const downloadName = computed(() => `${(doc.value?.title || fallbackTitle.value).replace(/\s+/g, '-')}.pdf`)

const refresh = async () => {
  pending.value = true
  error.value = null
  try {
    const res = await $api.get(`/legal/page/${props.slug}`)
    doc.value = res?.success ? res.data : null
    if (doc.value) emit('loaded', doc.value)
  } catch (e) {
    error.value = e
    doc.value = null
  } finally {
    pending.value = false
  }
}

const formatDate = (d) =>
  d ? new Date(d).toLocaleDateString('en-MY', { year: 'numeric', month: 'long', day: 'numeric' }) : ''

const printPage = () => window.print()

watch(() => props.slug, refresh)
onMounted(refresh)

defineExpose({ doc, refresh })
</script>
