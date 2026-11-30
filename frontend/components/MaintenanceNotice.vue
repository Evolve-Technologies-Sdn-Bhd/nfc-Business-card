<!-- components/MaintenanceNotice.vue
     Heads-up bar for an upcoming scheduled maintenance window.
     Dismissal is remembered per window (keyed by its start time). -->
<template>
  <div
    v-if="visible"
    class="fixed inset-x-0 bottom-0 z-[9999] flex items-start gap-3 border-t border-warning-300 bg-warning-50 px-4 py-3 text-body-sm text-secondary-800 shadow-lg sm:items-center"
    role="status"
  >
    <Icon name="heroicons:clock" class="mt-0.5 h-5 w-5 shrink-0 text-warning-600 sm:mt-0" />
    <p class="min-w-0 flex-1">
      <strong>Scheduled maintenance:</strong>
      {{ formatTime(status.starts_at) }} – {{ formatTime(status.ends_at) }}.
      You won't be able to sign in during this time.
    </p>
    <button
      type="button"
      class="shrink-0 rounded p-1 text-secondary-500 hover:bg-warning-100 hover:text-secondary-800"
      aria-label="Dismiss maintenance notice"
      @click="dismiss"
    >
      <Icon name="heroicons:x-mark" class="h-5 w-5" />
    </button>
  </div>
</template>

<script setup>
import { useMaintenance } from "~/composables/useMaintenance";

const route = useRoute();
const authStore = useAuthStore();
const { status, fetchStatus } = useMaintenance();
const dismissedKey = ref(null);

const storageKey = computed(() =>
  status.value?.starts_at ? `nfcgo-maint-dismissed:${status.value.starts_at}` : null
);

const visible = computed(() => {
  if (!status.value?.upcoming || !status.value.starts_at) return false;
  if (route.path === "/maintenance") return false;
  if (route.path.startsWith("/profile")) return false; // visitors to a card owner's profile
  if (typeof authStore.isSuperAdmin === "function" && authStore.isSuperAdmin()) return false;
  // Only nag within 3 days of the window.
  const msUntil = new Date(status.value.starts_at).getTime() - Date.now();
  if (msUntil > 3 * 24 * 60 * 60 * 1000) return false;
  return dismissedKey.value !== storageKey.value;
});

const formatTime = (iso) =>
  new Date(iso).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });

const dismiss = () => {
  dismissedKey.value = storageKey.value;
  try { localStorage.setItem(storageKey.value, "1"); } catch (_) {}
};

watch(
  storageKey,
  (key) => {
    if (!key || !process.client) return;
    try { if (localStorage.getItem(key)) dismissedKey.value = key; } catch (_) {}
  },
  { immediate: true }
);

onMounted(() => fetchStatus());
</script>
