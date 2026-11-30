<!-- components/CardTemplateFlip.vue
     A template drawn as a two-sided card that turns over (3D) when `side`
     changes. Used by the "Choose Template" grids together with
     CardSideToggle.vue, so the whole grid flips at once and a click on a card
     still means "pick this template". A template without a back design shows
     a quiet placeholder instead of an empty face. -->
<template>
  <div class="ctflip" :class="{ 'is-back': side === 'back' }" :style="{ aspectRatio: ratio }">
    <div class="ctflip__inner">
      <div class="ctflip__face" :aria-hidden="side === 'back'">
        <CardTemplateFace
          :template="template"
          side="front"
          :image-url="resolveUrl(template.thumbnail_url || template.front_image_url)"
          :alt="alt || template.name"
          class="h-full w-full"
        />
      </div>
      <div class="ctflip__face ctflip__back" :aria-hidden="side !== 'back'">
        <CardTemplateFace
          v-if="hasBack"
          :template="template"
          side="back"
          :image-url="resolveUrl(template.back_image_url)"
          :alt="`${alt || template.name} (back)`"
          class="h-full w-full"
        />
        <div v-else class="ctflip__empty">
          <Icon name="heroicons:rectangle-stack" class="h-5 w-5 opacity-60" />
          <span>No back design</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";

const props = defineProps({
  template: { type: Object, required: true },
  side: { type: String, default: "front" }, // front | back
  // Turns a stored image path into a loadable URL (each page has its own).
  resolveUrl: { type: Function, default: (url) => url || "" },
  alt: { type: String, default: "" },
});

const ratio = computed(() => {
  const [w, h] = String(props.template?.card_size || "90x54").split("x").map(Number);
  return `${w || 90} / ${h || 54}`;
});

function layoutOf(list) {
  if (typeof list === "string") {
    try { list = JSON.parse(list); } catch { list = null; }
  }
  return Array.isArray(list) ? list : [];
}

const hasBack = computed(
  () => !!props.template?.back_image_url || layoutOf(props.template?.back_layout).some((el) => el.field)
);
</script>

<style scoped>
.ctflip {
  position: relative;
  width: 100%;
  perspective: 900px;
}
.ctflip__inner {
  position: absolute;
  inset: 0;
  transform-style: preserve-3d;
  transition: transform 0.55s cubic-bezier(0.4, 0.2, 0.2, 1);
}
.ctflip.is-back .ctflip__inner {
  transform: rotateY(180deg);
}
.ctflip__face {
  position: absolute;
  inset: 0;
  overflow: hidden;
  border-radius: inherit;
  backface-visibility: hidden;
  -webkit-backface-visibility: hidden;
}
.ctflip__back {
  transform: rotateY(180deg);
}
.ctflip__empty {
  display: flex;
  height: 100%;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.25rem;
  background: repeating-linear-gradient(135deg, #f4f1ea 0 8px, #ece7dc 8px 16px);
  color: #7a7468;
  font-size: 0.7rem;
  font-weight: 500;
}
@media (prefers-reduced-motion: reduce) {
  .ctflip__inner {
    transition: none;
  }
}
</style>
