<!-- components/CardSideToggle.vue
     Front / Back switch for a grid of CardTemplateFlip cards (v-model). -->
<template>
  <div class="inline-flex rounded-lg bg-secondary-100 p-0.5" role="group" aria-label="Card side">
    <button
      v-for="opt in options"
      :key="opt.value"
      type="button"
      :aria-pressed="modelValue === opt.value"
      @click="emit('update:modelValue', opt.value)"
      :class="[
        'inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-caption font-medium transition-colors',
        modelValue === opt.value
          ? 'bg-white text-primary-700 shadow-sm'
          : 'text-secondary-600 hover:text-secondary-900',
      ]"
    >
      <Icon :name="opt.icon" class="h-3.5 w-3.5" />
      {{ opt.label }}
    </button>
  </div>
</template>

<script setup>
defineProps({ modelValue: { type: String, default: "front" } });
const emit = defineEmits(["update:modelValue"]);

const options = [
  { value: "front", label: "Front", icon: "heroicons:identification" },
  { value: "back", label: "Back", icon: "heroicons:arrow-path" },
];
</script>
