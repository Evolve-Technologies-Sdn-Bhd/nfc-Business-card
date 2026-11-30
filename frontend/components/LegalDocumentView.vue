<!--
  LegalDocumentView — shows one published legal document (terms / privacy /
  refund) with a Download PDF action. Used by the /legal/<slug> pages and by
  the Terms / Privacy / Refund modals on sign-up and checkout (`compact`).

  Content comes from Admin → Configuration → Legal Documents via
  GET /legal/page/<slug> (already sanitised HTML). When only a PDF was
  uploaded, that PDF is embedded instead.

  Full page: a sticky side column (details, Download / Print, "On this page"
  section list) next to a wide reading column. Modal: one column.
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

    <!-- ===================== Modal layout ===================== -->
    <template v-else-if="compact">
      <div class="mb-4 flex flex-wrap items-center gap-3 border-b border-secondary-200 pb-4">
        <dl class="mr-auto flex flex-wrap gap-x-6 gap-y-1 text-body-sm">
          <div v-for="m in metaItems" :key="m.label" class="flex gap-1.5">
            <dt class="text-secondary-500">{{ m.label }}</dt>
            <dd class="font-semibold text-secondary-900">{{ m.value }}</dd>
          </div>
        </dl>
        <div class="flex flex-wrap gap-2">
          <NuxtLink
            :to="`/legal/${slug}`"
            target="_blank"
            class="btn border border-secondary-300 bg-white px-3 py-2 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400"
          >
            <Icon name="heroicons:arrow-top-right-on-square" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Open page
          </NuxtLink>
          <a :href="downloadUrl" class="btn-accent px-4 py-2 text-button">
            <Icon name="heroicons:arrow-down-tray" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Download PDF
          </a>
        </div>
      </div>
      <article v-if="prepared.html" class="legal-prose" v-html="prepared.html"></article>
      <iframe v-else-if="doc.pdf" :src="viewUrl" :title="doc.title" class="block w-full rounded-xl border border-secondary-200" style="height: calc(85vh - 260px); min-height: 420px"></iframe>
    </template>

    <!-- ===================== Full-page layout ===================== -->
    <div v-else class="lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10 xl:grid-cols-[15rem_minmax(0,1fr)] xl:gap-12">
      <!-- Side column (desktop): details, actions, sections -->
      <aside class="hidden lg:block">
        <div class="sticky top-28 space-y-6">
          <dl class="space-y-3 rounded-2xl border border-secondary-200 bg-secondary-50 p-4 text-body-sm">
            <div v-for="m in metaItems" :key="m.label">
              <dt class="text-caption uppercase tracking-wider text-secondary-500">{{ m.label }}</dt>
              <dd class="mt-0.5 font-semibold text-secondary-900">{{ m.value }}</dd>
            </div>
          </dl>

          <div class="flex flex-col gap-2">
            <a :href="downloadUrl" class="btn-accent w-full py-2.5 text-button">
              <Icon name="heroicons:arrow-down-tray" class="mr-1.5 h-4 w-4" aria-hidden="true" />
              Download PDF
            </a>
            <button
              type="button"
              class="btn w-full border border-secondary-300 bg-white py-2.5 text-button text-secondary-800 hover:bg-secondary-50 focus:ring-secondary-400"
              @click="printPage"
            >
              <Icon name="heroicons:printer" class="mr-1.5 h-4 w-4" aria-hidden="true" />
              Print
            </button>
          </div>

          <nav v-if="prepared.toc.length > 1" aria-label="On this page" class="max-h-[calc(100vh-24rem)] overflow-y-auto pr-1">
            <p class="mb-2 text-caption font-semibold uppercase tracking-wider text-secondary-500">On this page</p>
            <ul class="space-y-0.5 border-l border-secondary-200">
              <li v-for="item in prepared.toc" :key="item.id">
                <a
                  :href="`#${item.id}`"
                  class="-ml-px block border-l-2 py-1.5 pl-3 text-body-sm leading-snug transition-colors"
                  :class="activeId === item.id
                    ? 'border-accent-500 font-semibold text-primary-900'
                    : 'border-transparent text-secondary-600 hover:border-secondary-300 hover:text-primary-900'"
                  @click.prevent="goTo(item.id)"
                >{{ item.text }}</a>
              </li>
            </ul>
          </nav>
        </div>
      </aside>

      <!-- Reading column -->
      <div class="min-w-0">
        <!-- Details + actions (phones / tablets) -->
        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-secondary-200 bg-secondary-50 px-4 py-3 lg:hidden">
          <dl class="mr-auto flex flex-wrap gap-x-5 gap-y-1 text-body-sm">
            <div v-for="m in metaItems" :key="m.label" class="flex gap-1.5">
              <dt class="text-secondary-500">{{ m.label }}</dt>
              <dd class="font-semibold text-secondary-900">{{ m.value }}</dd>
            </div>
          </dl>
          <a :href="downloadUrl" class="btn-accent px-4 py-2 text-button">
            <Icon name="heroicons:arrow-down-tray" class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Download PDF
          </a>
        </div>

        <article v-if="prepared.html" ref="articleEl" class="legal-prose legal-prose--page" v-html="prepared.html"></article>
        <div v-else-if="doc.pdf" class="overflow-hidden rounded-2xl border border-secondary-200 bg-secondary-50">
          <iframe :src="viewUrl" :title="doc.title" class="block w-full" style="height: 80vh; min-height: 420px"></iframe>
        </div>
      </div>
    </div>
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
const articleEl = ref(null)
const activeId = ref('')

const errorMessage = computed(() =>
  error.value?.response?.status === 404
    ? 'It has not been published yet. Please check back later.'
    : 'We could not load it right now. Please try again.'
)

// Build from the configured API base (not the server's URL) so it works behind proxies.
const downloadUrl = computed(() => `${apiBase}/legal/pdf/${props.slug}/download`)
const viewUrl = computed(() => `${apiBase}/legal/pdf/${props.slug}/view`)

const formatDate = (d) =>
  d ? new Date(d).toLocaleDateString('en-MY', { year: 'numeric', month: 'long', day: 'numeric' }) : ''

const metaItems = computed(() => {
  const d = doc.value || {}
  return [
    d.version && { label: 'Version', value: d.version },
    d.effective_date && { label: 'Effective', value: formatDate(d.effective_date) },
    d.updated_at && { label: 'Last updated', value: formatDate(d.updated_at) },
  ].filter(Boolean)
})

const slugify = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60)

/**
 * Prepare the server HTML for display: drop a leading <h1> that only repeats
 * the page title, and give each section heading an id for "On this page".
 */
const prepared = computed(() => {
  const html = doc.value?.content_html || ''
  if (!html || typeof window === 'undefined') return { html, toc: [] }

  const wrap = document.createElement('div')
  wrap.innerHTML = html

  // The page header / modal bar already shows the title, so a leading <h1>
  // ("NFCGo – Terms & Conditions") would only repeat it.
  const first = wrap.firstElementChild
  if (first && first.tagName === 'H1') first.remove()

  // Sections are the h2s; fall back to h1s for documents written that way.
  let heads = [...wrap.querySelectorAll('h2')]
  if (heads.length < 2) heads = [...wrap.querySelectorAll('h1, h2')]

  const toc = heads.map((h, i) => {
    const text = h.textContent.trim()
    const id = `section-${i + 1}-${slugify(text) || 'part'}`
    h.id = id
    return { id, text }
  })

  return { html: wrap.innerHTML, toc }
})

const goTo = (id) => {
  const el = document.getElementById(id)
  if (!el) return
  el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  activeId.value = id
  history.replaceState(null, '', `#${id}`)
}

// Highlight the section being read.
let observer = null
const watchSections = async () => {
  observer?.disconnect()
  if (props.compact || typeof IntersectionObserver === 'undefined') return
  await nextTick()
  const heads = prepared.value.toc.map((t) => document.getElementById(t.id)).filter(Boolean)
  if (!heads.length) return
  activeId.value = heads[0].id
  observer = new IntersectionObserver(
    (entries) => {
      const visible = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)
      if (visible[0]) activeId.value = visible[0].target.id
    },
    { rootMargin: '-110px 0px -65% 0px' }
  )
  heads.forEach((h) => observer.observe(h))
}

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
  watchSections()
}

const printPage = () => window.print()

watch(() => props.slug, refresh)
onMounted(refresh)
onBeforeUnmount(() => observer?.disconnect())

defineExpose({ doc, refresh })
</script>
