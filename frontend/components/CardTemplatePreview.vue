<!-- components/CardTemplatePreview.vue
     Both sides of the chosen template side by side, larger than the grid
     thumbnails, so the customer sees the whole card before going on. -->
<template>
  <div class="rounded-xl border border-secondary-200 bg-secondary-50 p-3">
    <p class="text-caption font-medium text-secondary-600 mb-2">
      Selected: <span class="text-secondary-900">{{ template.name }}</span>
    </p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <figure v-for="s in ['front', 'back']" :key="s" class="m-0">
        <CardTemplateFlip
          :template="template"
          :side="s"
          :resolve-url="resolveUrl"
          class="rounded-lg overflow-hidden shadow-sm ring-1 ring-black/5"
        />
        <figcaption class="mt-1 text-center text-caption text-secondary-500 capitalize">{{ s }}</figcaption>
      </figure>
    </div>
  </div>
</template>

<script setup>
defineProps({
  template: { type: Object, required: true },
  resolveUrl: { type: Function, default: (url) => url || "" },
});
</script>
