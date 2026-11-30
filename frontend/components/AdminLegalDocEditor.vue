<!--
  AdminLegalDocEditor — edit one legal document (Terms / Privacy / Refund) in
  Admin → Configuration → Legal Documents.

  The written content (Markdown, or pasted HTML) is what the public page at
  /legal/<slug> shows. An uploaded PDF is optional: when present, "Download"
  serves it; otherwise the server generates a PDF from the written content.
-->
<template>
  <form class="space-y-6" @submit.prevent="save">
    <AdminSectionCard :title="title" :subtitle="subtitle">
      <!-- Loading -->
      <div v-if="loading" class="flex items-center gap-2 py-6 text-body-sm text-secondary-500">
        <Icon name="heroicons:arrow-path" class="h-4 w-4 animate-spin" />
        Loading document…
      </div>

      <template v-else>
        <!-- Public links -->
        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-secondary-200 bg-secondary-50 p-3">
          <span class="mr-auto flex items-center gap-2 text-body-sm text-secondary-600">
            <Icon name="heroicons:globe-alt" class="h-4 w-4 text-accent-600" />
            Public page:
            <code class="rounded bg-white px-1.5 py-0.5 text-caption text-secondary-800">/legal/{{ slug }}</code>
            <AdminStatusBadge v-if="isPublished" tone="success" label="Published" />
            <AdminStatusBadge v-else tone="warning" label="Not published" />
          </span>
          <NuxtLink
            :to="`/legal/${slug}`"
            target="_blank"
            class="admin-btn admin-btn--sm admin-btn--ghost"
            :class="{ 'pointer-events-none opacity-50': !isPublished }"
          >
            <Icon name="heroicons:arrow-top-right-on-square" class="h-4 w-4" />
            View page
          </NuxtLink>
          <a
            :href="publicDownloadUrl"
            class="admin-btn admin-btn--sm admin-btn--ghost"
            :class="{ 'pointer-events-none opacity-50': !isPublished }"
          >
            <Icon name="heroicons:arrow-down-tray" class="h-4 w-4" />
            Download PDF
          </a>
        </div>

        <!-- Metadata -->
        <div class="admin-form-section">
          <p class="admin-form-section-title">Document details</p>
          <p class="admin-form-section-desc">Shown at the top of the page and in the downloaded PDF.</p>
          <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
              <label class="admin-label" :for="`${slug}-version`">Version <span class="text-error-600">*</span></label>
              <input
                :id="`${slug}-version`"
                v-model.trim="form.version"
                type="text"
                required
                maxlength="20"
                class="admin-field"
                placeholder="1.0"
              />
            </div>
            <div>
              <label class="admin-label" :for="`${slug}-date`">Effective date <span class="text-error-600">*</span></label>
              <input
                :id="`${slug}-date`"
                v-model="form.effective_date"
                type="date"
                required
                class="admin-field"
              />
            </div>
          </div>
        </div>

        <!-- Content -->
        <div class="admin-form-section">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <p class="admin-form-section-title">Content</p>
              <p class="admin-form-section-desc">
                What visitors read on the page. Use Markdown (<code>## Heading</code>, <code>- list</code>,
                <code>**bold**</code>, <code>[link](https://…)</code>) or paste HTML.
              </p>
            </div>
            <div class="flex gap-1 rounded-lg bg-secondary-100 p-1" role="tablist">
              <button
                type="button"
                role="tab"
                :aria-selected="mode === 'write'"
                class="admin-btn admin-btn--sm"
                :class="mode === 'write' ? 'admin-btn--primary' : 'admin-btn--ghost'"
                @click="mode = 'write'"
              >
                <Icon name="heroicons:pencil-square" class="h-4 w-4" />
                Write
              </button>
              <button
                type="button"
                role="tab"
                :aria-selected="mode === 'preview'"
                class="admin-btn admin-btn--sm"
                :class="mode === 'preview' ? 'admin-btn--primary' : 'admin-btn--ghost'"
                @click="mode = 'preview'"
              >
                <Icon name="heroicons:eye" class="h-4 w-4" />
                Preview
              </button>
            </div>
          </div>

          <textarea
            v-show="mode === 'write'"
            v-model="form.content"
            rows="22"
            class="admin-field mt-4 font-mono text-body-sm leading-relaxed"
            :placeholder="`## 1. Introduction\n\nWrite the ${title} here…`"
          ></textarea>
          <div
            v-show="mode === 'preview'"
            class="legal-prose mt-4 max-h-[560px] overflow-y-auto rounded-xl border border-secondary-200 bg-white p-6"
          >
            <div v-if="previewHtml" v-html="previewHtml"></div>
            <p v-else class="text-body-sm text-secondary-500">Nothing written yet.</p>
          </div>
          <p class="admin-hint mt-2">
            {{ wordCount }} words.
            <template v-if="pdf.exists && !form.content.trim()">The page will show the uploaded PDF until you write content.</template>
          </p>
        </div>

        <!-- Optional PDF -->
        <div class="admin-form-section">
          <p class="admin-form-section-title">PDF version (optional)</p>
          <p class="admin-form-section-desc">
            Upload your own PDF (max 10MB) and visitors download that. Without one, the download is generated from the content above.
          </p>

          <input ref="fileInput" type="file" accept="application/pdf" class="hidden" @change="upload" />

          <div
            v-if="pdf.exists"
            class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-success-200 bg-success-50 p-3"
          >
            <div class="flex min-w-0 items-center gap-2 text-body-sm text-success-700">
              <Icon name="heroicons:document-check" class="h-5 w-5 shrink-0 text-success-500" />
              <span class="truncate">{{ pdf.fileInfo?.original_filename }} ({{ formatSize(pdf.fileInfo?.size) }})</span>
            </div>
            <div class="flex gap-2">
              <button type="button" class="admin-btn admin-btn--sm admin-btn--outline" :disabled="uploading" @click="fileInput?.click()">
                <Icon name="heroicons:arrow-up-tray" class="h-4 w-4" />
                Replace
              </button>
              <button type="button" class="admin-btn admin-btn--sm admin-btn--ghost text-error-600" :disabled="removing" @click="removePdf">
                <Icon name="heroicons:trash" class="h-4 w-4" />
                Remove
              </button>
            </div>
          </div>
          <div v-else class="mt-4 flex flex-wrap items-center gap-3">
            <button type="button" class="admin-btn admin-btn--sm admin-btn--outline" :disabled="uploading" @click="fileInput?.click()">
              <Icon :name="uploading ? 'heroicons:arrow-path' : 'heroicons:arrow-up-tray'" class="h-4 w-4" :class="{ 'animate-spin': uploading }" />
              {{ uploading ? 'Uploading…' : 'Upload PDF' }}
            </button>
            <span class="text-helper text-secondary-500">No PDF uploaded. Downloads use the written content.</span>
          </div>
        </div>
      </template>

      <template #footer>
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end">
          <p v-if="meta.updated_at" class="text-caption text-secondary-500 sm:mr-auto">
            Last updated {{ formatDate(meta.updated_at) }}
            <span v-if="meta.updater">by {{ meta.updater.first_name }} {{ meta.updater.last_name }}</span>
          </p>
          <button type="submit" :disabled="saving || loading" class="admin-btn admin-btn--primary admin-btn--sm">
            <Icon v-if="saving" name="heroicons:arrow-path" class="h-4 w-4 animate-spin" />
            {{ saving ? 'Saving…' : 'Save & publish' }}
          </button>
        </div>
      </template>
    </AdminSectionCard>
  </form>
</template>

<script setup>
import { marked } from 'marked'

const props = defineProps({
  slug: { type: String, required: true }, // terms | privacy | refund
  type: { type: String, required: true }, // terms_of_service | privacy_policy | refund_policy
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
})

const { $api, $toast } = useNuxtApp()
const config = useRuntimeConfig()
const apiBase = (config.public.apiBaseUrl || 'http://localhost:8000/api').replace(/\/$/, '')

// Text the old PDF-only screen saved as "content" — not real document text.
const PLACEHOLDER = /^PDF document uploaded\. Version:/

const loading = ref(true)
const saving = ref(false)
const uploading = ref(false)
const removing = ref(false)
const mode = ref('write')
const fileInput = ref(null)

const today = () => new Date().toISOString().split('T')[0]
const form = reactive({ content: '', version: '1.0', effective_date: today() })
const meta = reactive({ updated_at: null, updater: null, savedContent: '' })
const pdf = reactive({ exists: false, fileInfo: null })

const publicDownloadUrl = computed(() => `${apiBase}/legal/pdf/${props.slug}/download`)
const isPublished = computed(() => !!meta.savedContent.trim() || pdf.exists)
const wordCount = computed(() => (form.content.trim() ? form.content.trim().split(/\s+/).length : 0))

// Admin-only preview of their own text; scripts and inline handlers stripped.
const previewHtml = computed(() => {
  const src = form.content.trim()
  if (!src) return ''
  // Same rule as the server: HTML (even a whole pasted page) is shown as
  // HTML; anything else is Markdown.
  const html = src.startsWith('<') ? src : marked.parse(src)
  if (typeof window === 'undefined') return html
  const doc = new DOMParser().parseFromString(html, 'text/html')
  doc.querySelectorAll('script,style,iframe,object,embed,title,meta,link').forEach((n) => n.remove())
  doc.querySelectorAll('*').forEach((el) => {
    ;[...el.attributes].forEach((a) => {
      if (/^on/i.test(a.name) || (a.name === 'href' && /^\s*javascript:/i.test(a.value))) el.removeAttribute(a.name)
    })
  })
  return doc.body.innerHTML
})

const load = async () => {
  loading.value = true
  try {
    const [docRes, pdfRes] = await Promise.allSettled([
      $api.get(`/legal/documents/${props.type}`),
      $api.get(`/admin/legal/pdf/${props.slug}/status`),
    ])
    const doc = docRes.status === 'fulfilled' && docRes.value?.success ? docRes.value.data : null
    if (doc) {
      const content = PLACEHOLDER.test(doc.content || '') ? '' : doc.content || ''
      Object.assign(form, {
        content,
        version: String(doc.version || '1.0'),
        effective_date: doc.effective_date ? String(doc.effective_date).slice(0, 10) : today(),
      })
      Object.assign(meta, { updated_at: doc.updated_at, updater: doc.updater || null, savedContent: content })
    }
    if (pdfRes.status === 'fulfilled' && pdfRes.value?.success) {
      Object.assign(pdf, { exists: pdfRes.value.exists, fileInfo: pdfRes.value.file_info })
    }
  } finally {
    loading.value = false
  }
}

const save = async () => {
  if (!form.content.trim() && !pdf.exists) {
    $toast.error(`Write the ${props.title} content or upload a PDF first.`)
    return
  }
  saving.value = true
  try {
    const res = await $api.put(`/admin/legal/documents/${props.type}`, {
      content: form.content,
      version: form.version || '1.0',
      effective_date: form.effective_date,
    })
    if (res.success) {
      $toast.success(`${props.title} saved and published`)
      Object.assign(meta, {
        updated_at: res.data?.updated_at,
        updater: res.data?.updater || meta.updater,
        savedContent: form.content,
      })
    }
  } catch (e) {
    const msg = e?.response?.data?.errors?.content?.[0] || e?.response?.data?.message
    $toast.error(msg || `Failed to save ${props.title}. Please try again.`)
  } finally {
    saving.value = false
  }
}

const upload = async (event) => {
  const file = event.target.files?.[0]
  if (!file) return
  if (file.type !== 'application/pdf') { $toast.error('Please select a PDF file'); return }
  if (file.size > 10 * 1024 * 1024) { $toast.error('File size must be less than 10MB'); return }

  uploading.value = true
  try {
    const formData = new FormData()
    formData.append('pdf', toRaw(file))
    const res = await $api.post(`/admin/legal/pdf/${props.slug}/upload`, formData)
    if (res.success) {
      $toast.success(`${props.title} PDF uploaded`)
      Object.assign(pdf, { exists: true, fileInfo: { original_filename: res.original_filename, size: res.size } })
    }
  } catch (e) {
    $toast.error('Failed to upload PDF. Please try again.')
  } finally {
    uploading.value = false
    if (fileInput.value) fileInput.value.value = ''
  }
}

const removePdf = async () => {
  if (!window.confirm(`Remove the uploaded ${props.title} PDF? Downloads will then use the written content.`)) return
  removing.value = true
  try {
    const res = await $api.delete(`/admin/legal/pdf/${props.slug}`)
    if (res.success) {
      Object.assign(pdf, { exists: false, fileInfo: null })
      $toast.success(`${props.title} PDF removed`)
    }
  } catch (e) {
    $toast.error('Failed to remove PDF.')
  } finally {
    removing.value = false
  }
}

const formatSize = (bytes) => {
  if (!bytes) return '0 KB'
  return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}
const formatDate = (d) =>
  d ? new Date(d).toLocaleDateString('en-MY', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''

onMounted(load)
</script>
