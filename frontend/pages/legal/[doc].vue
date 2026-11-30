<!--
  pages/legal/[doc].vue — public Terms of Service, Privacy Policy and Refund
  Policy pages (/legal/terms, /legal/privacy, /legal/refund).

  Content is managed in Admin → Configuration → Legal Documents. Open to
  everyone, signed in or not, and stays reachable during maintenance.
-->
<template>
  <section class="section bg-[color:var(--paper)] pt-28 sm:pt-32">
    <div class="container">
      <!-- Header -->
      <div class="mx-auto max-w-3xl">
        <span class="lp-kicker">Legal</span>
        <h1 class="lp-h2 mt-4 mb-3">{{ current.title }}</h1>
        <p class="lp-lead">{{ current.lead }}</p>

        <!-- Switch between the three documents -->
        <nav class="mt-8 flex flex-wrap gap-2" aria-label="Legal documents">
          <NuxtLink
            v-for="item in DOCS"
            :key="item.slug"
            :to="`/legal/${item.slug}`"
            class="inline-flex items-center gap-2 rounded-full border px-4 py-2 text-body-sm font-semibold transition-colors"
            :class="item.slug === slug
              ? 'border-accent-500 bg-primary-900 text-accent-200'
              : 'border-secondary-300 bg-white text-secondary-700 hover:border-accent-400 hover:text-primary-900'"
            :aria-current="item.slug === slug ? 'page' : undefined"
          >
            <Icon :name="item.icon" class="h-4 w-4" aria-hidden="true" />
            {{ item.title }}
          </NuxtLink>
        </nav>
      </div>

      <!-- Document -->
      <div class="mx-auto mt-8 max-w-3xl rounded-3xl bg-white p-6 shadow-xl ring-1 ring-black/5 sm:p-10">
        <LegalDocumentView :key="slug" :slug="slug" />
      </div>

      <p class="mx-auto mt-8 max-w-3xl text-center text-body-sm text-secondary-600">
        Questions about this policy?
        <NuxtLink to="/Homepage/faq" class="font-semibold text-primary-900 underline decoration-accent-400 underline-offset-4 hover:text-accent-700">Read the FAQ</NuxtLink>
        or contact us from the footer.
      </p>
    </div>
  </section>
</template>

<script setup>
definePageMeta({
  layout: 'public',
  // Only the three known documents; anything else is a 404.
  validate: (route) => ['terms', 'privacy', 'refund'].includes(String(route.params.doc)),
})

const DOCS = [
  { slug: 'terms', title: 'Terms of Service', icon: 'heroicons:scale', lead: 'The rules for using NFCGo, your NFC cards and your digital profile.' },
  { slug: 'privacy', title: 'Privacy Policy', icon: 'heroicons:shield-check', lead: 'What personal data NFCGo collects, why, and the choices you have.' },
  { slug: 'refund', title: 'Refund Policy', icon: 'heroicons:receipt-refund', lead: 'When you can get a refund for NFCGo plans and cards, and how to ask for one.' },
]

const route = useRoute()
const slug = computed(() => String(route.params.doc))
const current = computed(() => DOCS.find((d) => d.slug === slug.value) || DOCS[0])

useSeoMeta({
  title: () => `${current.value.title} - NFCGo`,
  description: () => current.value.lead,
})
</script>
