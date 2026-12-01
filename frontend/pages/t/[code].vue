<!-- pages/t/[code].vue
     The URL written on every NFC chip: /t/{tap_code}. The code is permanent
     for the card, so the chip keeps working when the owner renames their
     profile. The server counts the tap (POST /api/tap/{code}) and returns the
     card's current profile, which opens with src=tapped so the profile page
     records the view without counting the tap twice. The printed QR code
     opens /t/{code}?via=qr and is counted as a QR scan instead (src=scanned). -->
<template>
  <main class="tap-page">
    <div v-if="state === 'loading'" class="tap-card" role="status" aria-live="polite">
      <span class="tap-spinner" aria-hidden="true"></span>
      <p class="tap-title">Opening profile…</p>
    </div>

    <div v-else class="tap-card" role="alert">
      <p class="tap-title">{{ state === 'inactive' ? 'This card is not active right now' : state === 'unknown' ? 'This card link is not recognised' : 'We could not open this card' }}</p>
      <p class="tap-text">
        <template v-if="state === 'inactive'">The owner's profile is offline. Please ask them for their contact details.</template>
        <template v-else-if="state === 'unknown'">Check that the whole link was opened, or ask the card owner for their profile link.</template>
        <template v-else>Check your internet connection and try again.</template>
      </p>
      <button v-if="state === 'error'" type="button" class="tap-btn" @click="open">Try again</button>
      <NuxtLink to="/" class="tap-link">Go to NFCGo</NuxtLink>
    </div>
  </main>
</template>

<script setup>
import { onMounted, ref } from "vue";

const route = useRoute();
const { $api } = useNuxtApp();
const state = ref("loading");

useHead({ title: "Opening profile — NFCGo", meta: [{ name: "robots", content: "noindex" }] });

const open = async () => {
  state.value = "loading";
  const code = String(route.params.code || "").trim();
  if (!/^[A-Za-z0-9]{4,12}$/.test(code)) {
    state.value = "unknown";
    return;
  }
  try {
    const viaQr = String(route.query.via || "").toLowerCase() === "qr";
    const response = await $api.post(`/tap/${encodeURIComponent(code)}`, viaQr ? { via: "qr" } : {});
    if (!response?.profile_path) throw new Error("No profile");
    // replace: the Back button should not return to this hand-off page.
    await navigateTo(
      { path: response.profile_path, query: { src: viaQr ? "scanned" : "tapped" } },
      { replace: true }
    );
  } catch (error) {
    const status = error?.response?.status || error?.status || error?.statusCode;
    const reason = error?.response?.data?.reason || error?.data?.reason;
    state.value = reason === "inactive" || status === 410 ? "inactive" : reason === "unknown" || status === 404 ? "unknown" : "error";
  }
};

onMounted(open);
</script>

<style scoped>
.tap-page {
  display: flex;
  min-height: 100vh;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
  background: #f7f4ee;
  font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
  color: #12162a;
}
.tap-card {
  display: flex;
  max-width: 22rem;
  flex-direction: column;
  align-items: center;
  gap: 0.75rem;
  text-align: center;
}
.tap-title { margin: 0; font-size: 1.05rem; font-weight: 600; }
.tap-text { margin: 0; font-size: 0.9rem; line-height: 1.5; color: #5b6072; }
.tap-spinner {
  height: 2rem;
  width: 2rem;
  border-radius: 9999px;
  border: 3px solid #e4dfd3;
  border-top-color: #c2a068;
  animation: tap-spin 0.8s linear infinite;
}
.tap-btn {
  min-height: 2.75rem;
  border: 0;
  border-radius: 0.6rem;
  background: #12162a;
  padding: 0 1.25rem;
  font-weight: 600;
  color: #fff;
  cursor: pointer;
}
.tap-link { font-size: 0.85rem; color: #8a6a33; text-decoration: underline; }
@keyframes tap-spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .tap-spinner { animation-duration: 2.4s; } }
</style>
