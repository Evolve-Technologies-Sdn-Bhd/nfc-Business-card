<!-- components/CardTemplateViewer.vue
     Read-only detailed view of a card template for admins: front and back at
     the template's real proportions, drawn by CardTemplateFace (the same
     renderer the order page and galleries use, sharing the designer's text
     maths), with optional element outlines and a table of every placeholder
     in millimetres. Nothing here can modify the template. -->
<template>
  <Teleport to="body">
    <Transition name="admin-fade">
      <div v-if="show && template" class="admin-dialog-backdrop" @click.self="$emit('close')">
        <div
          class="admin-dialog flex flex-col"
          role="dialog"
          aria-modal="true"
          :aria-label="`Template ${template.name}`"
          style="width: min(64rem, 100%); margin-top: 4vh; max-height: 92vh"
        >
          <div class="admin-dialog-head">
            <div class="min-w-0">
              <p class="admin-panel-title truncate">{{ template.name }}</p>
              <p class="admin-panel-subtitle">
                {{ size.w }} × {{ size.h }} mm · {{ (template.plan_types || []).map(cap).join(', ') || 'No plans' }}
              </p>
            </div>
            <button type="button" class="admin-icon-btn" aria-label="Close" @click="$emit('close')">
              <Icon name="heroicons:x-mark" class="h-5 w-5" />
            </button>
          </div>

          <div class="admin-panel-body min-h-0 flex-1 overflow-y-auto">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
              <div class="inline-flex rounded-lg border border-secondary-200 p-0.5" role="tablist" aria-label="Card side">
                <button
                  v-for="s in ['front', 'back']"
                  :key="s"
                  type="button"
                  role="tab"
                  :aria-selected="side === s"
                  class="rounded-md px-4 py-1.5 text-body-sm font-medium capitalize transition"
                  :class="side === s ? 'bg-secondary-900 text-white' : 'text-secondary-600 hover:text-secondary-900'"
                  @click="side = s"
                >
                  {{ s }} · {{ layoutFor(s).length }}
                </button>
              </div>
              <label class="inline-flex cursor-pointer items-center gap-2 text-body-sm text-secondary-700">
                <input v-model="outlines" type="checkbox" class="h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
                Show element outlines
              </label>
            </div>

            <!-- Preview at true proportions -->
            <div class="mx-auto w-full" :style="{ maxWidth: '44rem' }">
              <div v-if="sideImage || layoutFor(side).length" class="relative overflow-hidden rounded-lg shadow-md ring-1 ring-secondary-200">
                <CardTemplateFace :template="template" :side="side" :image-url="sideImage" :alt="`${template.name} — ${side}`" />
                <div v-if="outlines" class="pointer-events-none absolute inset-0">
                  <span
                    v-for="(el, i) in layoutFor(side)"
                    :key="i"
                    class="absolute border border-dashed border-sky-500/80 bg-sky-400/10"
                    :style="boxStyle(el)"
                  >
                    <span class="absolute -top-4 left-0 whitespace-nowrap rounded bg-sky-600 px-1 text-[10px] leading-4 text-white">{{ fieldLabel(el) }}</span>
                  </span>
                </div>
              </div>
              <AdminEmptyState
                v-else
                icon="heroicons:photo"
                :title="`No ${side} design`"
                :description="`This template has no ${side} artwork or customer fields.`"
              />
              <p class="mt-2 text-center text-caption text-secondary-500">
                Shown with sample customer details. Customer fields are filled per order; everything else is the template artwork.
              </p>
            </div>

            <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
              <!-- Elements -->
              <div class="lg:col-span-3">
                <p class="admin-form-section-title">{{ cap(side) }} customer fields</p>
                <p v-if="!layoutFor(side).length" class="mt-2 text-body-sm text-secondary-500">
                  No customer fields on this side — it prints the artwork only.
                </p>
                <div v-else class="mt-2 overflow-x-auto">
                  <table class="admin-table min-w-full">
                    <thead>
                      <tr>
                        <th>Field</th>
                        <th class="text-right">X</th>
                        <th class="text-right">Y</th>
                        <th class="text-right">W × H</th>
                        <th>Style</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(el, i) in layoutFor(side)" :key="i">
                        <td class="font-medium text-secondary-900">{{ fieldLabel(el) }}</td>
                        <td class="text-right tabular-nums">{{ mm(el.x) }}</td>
                        <td class="text-right tabular-nums">{{ mm(el.y) }}</td>
                        <td class="text-right tabular-nums">{{ mm(el.w) }} × {{ mm(el.h) }}</td>
                        <td class="text-secondary-600">{{ styleSummary(el) }}</td>
                      </tr>
                    </tbody>
                  </table>
                  <p class="mt-1 text-caption text-secondary-500">Millimetres from the card's top-left trim edge.</p>
                </div>
              </div>

              <!-- Details -->
              <div class="lg:col-span-2">
                <p class="admin-form-section-title">Details</p>
                <dl class="mt-2 space-y-2 text-body-sm">
                  <div v-for="row in details" :key="row.label" class="flex justify-between gap-4">
                    <dt class="text-secondary-500">{{ row.label }}</dt>
                    <dd class="text-right text-secondary-900">{{ row.value }}</dd>
                  </div>
                </dl>
                <p v-if="template.description" class="mt-3 text-body-sm text-secondary-600">{{ template.description }}</p>
              </div>
            </div>
          </div>

          <div class="admin-dialog-foot">
            <button type="button" class="admin-btn admin-btn--ghost" @click="$emit('close')">Close</button>
            <button type="button" class="admin-btn admin-btn--outline" @click="$emit('edit', template)">
              <Icon name="heroicons:pencil" class="h-4 w-4" />
              Edit details
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { PROFILE_QR_FIELD } from "~/utils/cardDesign";

const props = defineProps({
  show: { type: Boolean, default: false },
  template: { type: Object, default: null },
  // Resolves stored artwork paths to URLs (the page's getImageUrl).
  imageUrl: { type: Function, default: (u) => u },
});
defineEmits(["close", "edit"]);

const side = ref("front");
const outlines = ref(false);
watch(
  () => props.template?.id,
  () => {
    side.value = "front";
    outlines.value = false;
  }
);

const FIELD_LABELS = {
  name: "Full name",
  position: "Job title",
  company: "Company name",
  phone: "Phone number",
  email: "Email",
  website: "Website",
  address: "Address",
  logo: "Company logo",
  [PROFILE_QR_FIELD]: "Profile QR code",
  about: "Company background (Premium)",
  services: "Services offered (Premium)",
  linkedin: "LinkedIn (Premium)",
  twitter: "Twitter/X (Premium)",
  facebook: "Facebook (Premium)",
  instagram: "Instagram (Premium)",
};
const cap = (s) => (s ? String(s).charAt(0).toUpperCase() + String(s).slice(1) : "");
const mm = (v) => (Math.round((Number(v) || 0) * 10) / 10).toString();

const size = computed(() => {
  const [w, h] = String(props.template?.card_size || "90x54").split("x").map(Number);
  return { w: w || 90, h: h || 54 };
});

const layoutFor = (s) => {
  let list = s === "back" ? props.template?.back_layout : props.template?.front_layout;
  if (typeof list === "string") {
    try {
      list = JSON.parse(list);
    } catch {
      list = null;
    }
  }
  return Array.isArray(list) ? list : [];
};

const sideImage = computed(() => {
  const url = side.value === "back" ? props.template?.back_image_url : props.template?.front_image_url;
  return url ? props.imageUrl(url) : "";
});

const fieldLabel = (el) => FIELD_LABELS[el.field] || cap(el.field || el.type);

const styleSummary = (el) => {
  if (el.type === "text") {
    return [
      el.fontSize ? `${el.fontSize} pt` : "",
      el.fontWeight === "bold" ? "bold" : "",
      el.align && el.align !== "left" ? el.align : "",
      el.color || "",
    ]
      .filter(Boolean)
      .join(" · ");
  }
  if (el.type === "qr") return "QR of the customer's profile";
  return el.fit ? `fit: ${el.fit}` : "";
};

const boxStyle = (el) => ({
  left: `${(el.x / size.value.w) * 100}%`,
  top: `${(el.y / size.value.h) * 100}%`,
  width: `${(el.w / size.value.w) * 100}%`,
  height: `${(el.h / size.value.h) * 100}%`,
  transform: el.rotation ? `rotate(${el.rotation}deg)` : undefined,
});

const fmtDate = (v) => (v ? new Date(v).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" }) : "—");
const details = computed(() => {
  const t = props.template || {};
  return [
    { label: "Card size", value: `${size.value.w} × ${size.value.h} mm` },
    { label: "Category", value: t.category || "—" },
    { label: "Plans", value: (t.plan_types || []).map(cap).join(", ") || "—" },
    { label: "Status", value: cap(t.processing_status) || "—" },
    { label: "Visible to customers", value: t.is_hidden ? "No (hidden)" : t.is_active === false ? "No (inactive)" : "Yes" },
    { label: "Front / back artwork", value: `${t.front_image_url ? "Yes" : "No"} / ${t.back_image_url ? "Yes" : "No"}` },
    { label: "Made in Card Designer", value: t.card_design_id ? `Yes (design #${t.card_design_id})` : "No (uploaded)" },
    { label: "Created", value: fmtDate(t.created_at) },
    { label: "Last updated", value: fmtDate(t.updated_at) },
  ];
});
</script>
