<!-- components/CardLayoutThumb.vue
     A miniature of one card side drawn from real designer elements (the same
     list a Quick Layout applies), so the thumbnail always matches the result.
     Text uses the shared card text rules with sample customer data; the logo
     is the sample logo; a QR is drawn as a QR glyph at its true size. -->
<template>
  <span class="clt" :style="{ aspectRatio: `${size.w} / ${size.h}` }" aria-hidden="true">
    <template v-for="el in elements" :key="el.id">
      <span v-if="el.type === 'text'" class="clt-el" :style="[box(el), textBoxCss(el, unit)]">{{ el.text }}</span>
      <span v-else-if="el.type === 'rect'" class="clt-el" :style="[box(el), shape(el)]"></span>
      <span v-else-if="el.type === 'image'" class="clt-el" :style="box(el)">
        <img :src="SAMPLE_LOGO_URL" alt="" class="h-full w-full object-contain" />
      </span>
      <span v-else-if="el.type === 'qr'" class="clt-el" :style="[box(el), { background: el.qrBg || '#ffffff' }]">
        <svg viewBox="0 0 21 21" class="h-full w-full" :style="{ color: el.qrColor || '#000000' }">
          <path fill="currentColor" d="M0 0h7v7H0zM1 1v5h5V1zM2 2h3v3H2zM14 0h7v7h-7zm1 1v5h5V1zm1 1h3v3h-3zM0 14h7v7H0zm1 1v5h5v-5zm1 1h3v3H2zM9 0h2v2H9zm2 2h2v2h-2zM8 4h2v3H8zm4 1h1v3h-1zM9 9h3v1H9zm4 0h2v2h-2zm3 0h1v3h-1zm2 1h3v1h-3zM8 12h2v2H8zm4 0h2v1h-2zm-2 2h3v2h-3zm5 0h2v2h-2zm3 2h3v1h-3zm-6 2h2v3h-2zm4 1h2v2h-2zm3 1h2v1h-2zM0 9h2v2H0zm3 1h3v1H3zm1 2h2v1H4z" />
        </svg>
      </span>
    </template>
  </span>
</template>

<script setup>
import { textBoxCss } from "~/utils/cardDesign";
import { SAMPLE_LOGO_URL } from "~/utils/cardSampleData";

const props = defineProps({
  elements: { type: Array, default: () => [] },
  size: { type: Object, default: () => ({ w: 90, h: 54 }) },
});

const pct = (mm, of) => `${(mm / of) * 100}%`;
const unit = (mm) => `${(mm / props.size.w) * 100}cqw`;

const box = (el) => ({
  left: pct(el.x, props.size.w),
  top: pct(el.y, props.size.h),
  width: pct(el.w, props.size.w),
  height: pct(el.h, props.size.h),
  transform: el.rotation ? `rotate(${el.rotation}deg)` : undefined,
});

const shape = (el) => ({
  background: el.fill,
  borderRadius: el.shape === "circle" ? "50%" : unit(el.borderRadius || 0),
  border: el.borderWidth ? `max(${unit(el.borderWidth)}, 0.5px) solid ${el.borderColor}` : "none",
  opacity: el.opacity ?? 1,
});
</script>

<style scoped>
.clt {
  position: relative;
  display: block;
  width: 100%;
  overflow: hidden;
  container-type: inline-size;
  background: #ffffff;
  border-radius: 3px;
  box-shadow: 0 0 0 1px rgba(23, 29, 43, 0.12);
}
.clt-el {
  position: absolute;
  display: block;
  overflow: hidden;
}
</style>
