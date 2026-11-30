<!-- pages/maintenance.vue
     Shown to everyone except Super Admins while maintenance mode is on.
     - The message comes from Admin → System Configuration → Maintenance.
     - Scheduled maintenance shows a live countdown; when it reaches zero the
       page confirms with the server and sends the visitor to the login page.
     - Manual maintenance has no end time, so the page checks every 30s. -->
<template>
  <div class="mt-root ink-surface ink-grid">
    <div class="mt-glow" aria-hidden="true"></div>

    <header class="mt-top">
      <NFCGoLogo variant="dark" size="lg" />
    </header>

    <main class="mt-main">
      <!-- ===== Back online ===== -->
      <div v-if="phase === 'online'" class="mt-center" role="status" aria-live="polite">
        <div class="mt-icon mt-icon--ok">
          <Icon name="heroicons:check" class="h-8 w-8" />
        </div>
        <h1 class="mt-title">We're <span class="brass-grad">back online</span></h1>
        <p class="mt-lead">Taking you to the sign-in page…</p>
        <span class="mt-spinner" aria-hidden="true"></span>
      </div>

      <!-- ===== Under maintenance ===== -->
      <div v-else class="mt-center">
        <span class="eyebrow-brass">
          <span class="dot mt-dot-pulse"></span>
          {{ isScheduled ? 'Scheduled maintenance' : 'System maintenance' }}
        </span>

        <div class="mt-icon">
          <Icon name="heroicons:wrench-screwdriver" class="h-8 w-8" />
        </div>

        <h1 class="mt-title">
          We'll be <span class="brass-grad">right back</span>
        </h1>

        <!-- Admin's message (System Configuration → Maintenance) -->
        <p class="mt-message">{{ message }}</p>

        <!-- Scheduled: countdown -->
        <section v-if="isScheduled && remainingMs > 0" class="mt-panel" aria-label="Time until maintenance ends">
          <p class="mt-panel-label">Back online in</p>
          <div class="mt-countdown" role="timer" :aria-label="countdownLabel">
            <template v-for="(unit, i) in countdownUnits" :key="unit.label">
              <div class="mt-unit">
                <span class="mt-unit-num">{{ unit.value }}</span>
                <span class="mt-unit-label">{{ unit.label }}</span>
              </div>
              <span v-if="i < countdownUnits.length - 1" class="mt-sep" aria-hidden="true">:</span>
            </template>
          </div>

          <div class="mt-progress" aria-hidden="true">
            <div class="mt-progress-bar" :style="{ width: progressPct + '%' }"></div>
          </div>
          <div class="mt-progress-meta">
            <span>Started {{ formatTime(status?.starts_at) }}</span>
            <span>Ends {{ formatTime(status?.ends_at) }}</span>
          </div>
        </section>

        <!-- Scheduled: timer finished, waiting for the server to confirm -->
        <section v-else-if="isScheduled" class="mt-panel" role="status" aria-live="polite">
          <p class="mt-panel-label">Finishing up</p>
          <p class="mt-panel-text">
            <span class="mt-spinner mt-spinner--inline" aria-hidden="true"></span>
            Almost there — this page will refresh by itself.
          </p>
        </section>

        <!-- Manual: no end time -->
        <section v-else class="mt-panel">
          <p class="mt-panel-label">No fixed end time</p>
          <p class="mt-panel-text">
            Our team is working on it. This page checks every 30 seconds and will
            take you to sign in as soon as we're back.
          </p>
        </section>

        <div class="mt-actions">
          <button type="button" class="btn-brass mt-btn" :disabled="checking" @click="check(true)">
            <Icon name="heroicons:arrow-path" class="h-4 w-4" :class="{ 'animate-spin': checking }" />
            {{ checking ? 'Checking…' : 'Check now' }}
          </button>
          <p class="mt-checked" aria-live="polite">
            <template v-if="lastCheckedLabel">Last checked {{ lastCheckedLabel }}</template>
          </p>
        </div>
      </div>
    </main>

    <footer class="mt-foot">
      <span>Thank you for your patience.</span>
      <span class="mt-foot-sep" aria-hidden="true">·</span>
      <button type="button" class="mt-admin-link" @click="goToAdminLogin">
        Administrator sign in
      </button>
    </footer>
  </div>
</template>

<script setup>
import { useMaintenance } from "~/composables/useMaintenance";

definePageMeta({ layout: false });
useHead({ title: "Under maintenance - NFCGo" });

const { status, fetchStatus } = useMaintenance();
const authStore = useAuthStore();

const checking = ref(false);
const phase = ref("maintenance"); // 'maintenance' | 'online'
const now = ref(Date.now());
const lastCheckedAt = ref(0);
// Server clock minus browser clock, so the countdown matches the server even
// if the visitor's clock is off.
const clockOffset = ref(0);

const DEFAULT_MESSAGE = "We are performing maintenance to improve NFCGo. Please check back shortly.";
const message = computed(() => status.value?.message || DEFAULT_MESSAGE);
const isScheduled = computed(() => status.value?.mode === "scheduled" && !!status.value?.ends_at);

const serverNow = computed(() => now.value + clockOffset.value);
const remainingMs = computed(() => {
  if (!isScheduled.value) return 0;
  return Math.max(0, new Date(status.value.ends_at).getTime() - serverNow.value);
});

const countdownUnits = computed(() => {
  const total = Math.floor(remainingMs.value / 1000);
  const d = Math.floor(total / 86400);
  const h = Math.floor((total % 86400) / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  const pad = (n) => String(n).padStart(2, "0");
  const units = [];
  if (d > 0) units.push({ label: d === 1 ? "Day" : "Days", value: pad(d) });
  units.push({ label: "Hours", value: pad(h) });
  units.push({ label: "Minutes", value: pad(m) });
  units.push({ label: "Seconds", value: pad(s) });
  return units;
});

// Screen readers: a coarse label instead of announcing every second.
const countdownLabel = computed(() => {
  const mins = Math.ceil(remainingMs.value / 60000);
  if (mins >= 60) return `About ${Math.floor(mins / 60)} hours ${mins % 60} minutes remaining`;
  return `About ${mins} minutes remaining`;
});

const progressPct = computed(() => {
  if (!isScheduled.value || !status.value?.starts_at) return 0;
  const start = new Date(status.value.starts_at).getTime();
  const end = new Date(status.value.ends_at).getTime();
  if (end <= start) return 100;
  return Math.min(100, Math.max(0, ((serverNow.value - start) / (end - start)) * 100));
});

const lastCheckedLabel = computed(() => {
  if (!lastCheckedAt.value) return "";
  const secs = Math.round((now.value - lastCheckedAt.value) / 1000);
  if (secs < 10) return "just now";
  if (secs < 60) return `${secs}s ago`;
  return `${Math.floor(secs / 60)} min ago`;
});

const formatTime = (iso) =>
  iso ? new Date(iso).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" }) : "";

const isSuperAdmin = () =>
  typeof authStore.isSuperAdmin === "function" && authStore.isSuperAdmin();

let tickTimer = null;
let pollTimer = null;
let finishTimer = null;
const stopTimers = () => {
  clearInterval(tickTimer);
  clearInterval(pollTimer);
  clearInterval(finishTimer);
  tickTimer = pollTimer = finishTimer = null;
};

// Maintenance is over → show "back online" briefly, then do a full reload into
// the sign-in page (signed-in users go to their dashboard instead).
const goOnline = () => {
  if (phase.value === "online") return;
  phase.value = "online";
  stopTimers();
  const target = isSuperAdmin()
    ? "/AdminManagement"
    : authStore.isAuthenticated && typeof authStore.getRedirectPathByPlan === "function"
      ? authStore.getRedirectPathByPlan()
      : "/UserAccount/login";
  setTimeout(() => window.location.replace(target), 1500);
};

const check = async (force = true) => {
  if (checking.value) return;
  checking.value = true;
  try {
    const s = await fetchStatus(force);
    lastCheckedAt.value = Date.now();
    if (s?.server_time) {
      clockOffset.value = new Date(s.server_time).getTime() - Date.now();
    }
    if (isSuperAdmin()) return navigateTo("/AdminManagement", { replace: true });
    if (s && !s.active) goOnline();
  } finally {
    checking.value = false;
  }
};

// The login page sends signed-in users away, so sign out anyone who isn't a
// Super Admin first.
const goToAdminLogin = async () => {
  if (authStore.isAuthenticated) {
    try {
      await authStore.logout();
    } catch (_) {
      authStore.clearAuth?.();
    }
  }
  return navigateTo({ path: "/UserAccount/login", query: { admin: "1" } });
};

// When the countdown hits zero, ask the server every 3s until it confirms.
watch(remainingMs, (ms, prev) => {
  if (isScheduled.value && ms === 0 && prev > 0 && !finishTimer && phase.value !== "online") {
    check(true);
    finishTimer = setInterval(() => check(true), 3000);
  }
});

onMounted(async () => {
  tickTimer = setInterval(() => (now.value = Date.now()), 1000);
  pollTimer = setInterval(() => check(true), 30_000);
  await check(true);
});

onBeforeUnmount(stopTimers);
</script>

<style scoped>
.mt-root {
  position: relative;
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  isolation: isolate;
}

.mt-glow {
  position: absolute;
  inset: auto -20% -40% -20%;
  height: 70%;
  background: radial-gradient(50% 50% at 50% 50%, color-mix(in srgb, var(--brass) 18%, transparent) 0%, transparent 70%);
  filter: blur(40px);
  z-index: -1;
  pointer-events: none;
}

.mt-top {
  display: flex;
  justify-content: center;
  padding: 2rem 1.5rem 0;
}

.mt-main {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1.25rem;
}

.mt-center {
  width: 100%;
  max-width: 40rem;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 1.5rem;
}

.mt-icon {
  display: grid;
  place-items: center;
  width: 4.5rem;
  height: 4.5rem;
  border-radius: 1.25rem;
  color: var(--brass-200);
  background: linear-gradient(180deg, color-mix(in srgb, var(--brass) 22%, transparent), color-mix(in srgb, var(--brass) 6%, transparent));
  border: 1px solid color-mix(in srgb, var(--brass) 40%, transparent);
  box-shadow: 0 18px 40px -18px color-mix(in srgb, var(--brass) 60%, transparent);
}
.mt-icon--ok {
  color: #bfe6d0;
  background: color-mix(in srgb, #3f9d6b 22%, transparent);
  border-color: color-mix(in srgb, #3f9d6b 50%, transparent);
  box-shadow: none;
}

.mt-title {
  font-size: clamp(2.1rem, 5vw, 3.25rem);
  font-weight: 800;
  line-height: 1.08;
  letter-spacing: -0.02em;
  color: #f4f6fa;
  margin: 0;
}

.mt-message,
.mt-lead {
  max-width: 34rem;
  margin: 0;
  font-size: 1.0625rem;
  line-height: 1.65;
  color: #c9d0db;
  white-space: pre-line;
  overflow-wrap: anywhere;
}

/* Glass panel */
.mt-panel {
  width: 100%;
  padding: 1.5rem;
  border-radius: 1.25rem;
  background: color-mix(in srgb, #ffffff 5%, transparent);
  border: 1px solid color-mix(in srgb, #ffffff 10%, transparent);
  backdrop-filter: blur(10px);
}
.mt-panel-label {
  margin: 0 0 0.85rem;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.16em;
  text-transform: uppercase;
  color: var(--brass);
}
.mt-panel-text {
  margin: 0;
  color: #c9d0db;
  line-height: 1.6;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;
  flex-wrap: wrap;
}

/* Countdown */
.mt-countdown {
  display: flex;
  align-items: flex-start;
  justify-content: center;
  gap: 0.5rem;
}
.mt-unit {
  display: flex;
  flex-direction: column;
  align-items: center;
  min-width: 4.75rem;
  padding: 0.85rem 0.5rem 0.7rem;
  border-radius: 1rem;
  background: color-mix(in srgb, var(--ink-950) 60%, transparent);
  border: 1px solid color-mix(in srgb, var(--brass) 22%, transparent);
}
.mt-unit-num {
  font-size: clamp(1.9rem, 6vw, 2.6rem);
  font-weight: 800;
  line-height: 1;
  color: #f4f6fa;
  font-variant-numeric: tabular-nums;
}
.mt-unit-label {
  margin-top: 0.45rem;
  font-size: 0.68rem;
  font-weight: 600;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: #8f99a8;
}
.mt-sep {
  padding-top: 0.9rem;
  font-size: 1.8rem;
  font-weight: 700;
  color: color-mix(in srgb, var(--brass) 70%, transparent);
}

.mt-progress {
  margin-top: 1.25rem;
  height: 6px;
  border-radius: 999px;
  background: color-mix(in srgb, #ffffff 10%, transparent);
  overflow: hidden;
}
.mt-progress-bar {
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--brass-600), var(--brass), #f0dcaf);
  transition: width 1s linear;
}
.mt-progress-meta {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  margin-top: 0.6rem;
  font-size: 0.78rem;
  color: #8f99a8;
}

.mt-actions {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.6rem;
}
.mt-btn {
  gap: 0.5rem;
  min-width: 11rem;
}
.mt-btn:disabled {
  opacity: 0.7;
  cursor: progress;
}
.mt-checked {
  margin: 0;
  min-height: 1.1em;
  font-size: 0.78rem;
  color: #8f99a8;
}

.mt-foot {
  display: flex;
  justify-content: center;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.5rem;
  padding: 1.25rem 1.5rem 1.75rem;
  font-size: 0.82rem;
  color: #8f99a8;
}
.mt-foot-sep {
  opacity: 0.6;
}
.mt-admin-link {
  color: var(--brass-200);
  font-weight: 600;
  text-decoration: underline;
  text-decoration-color: color-mix(in srgb, var(--brass) 50%, transparent);
  text-underline-offset: 3px;
}
.mt-admin-link:hover {
  color: #fff;
}
.mt-admin-link:focus-visible,
.mt-btn:focus-visible {
  outline: 2px solid var(--brass);
  outline-offset: 3px;
  border-radius: 0.5rem;
}

/* Spinner + pulse */
.mt-spinner {
  width: 1.75rem;
  height: 1.75rem;
  border-radius: 999px;
  border: 3px solid color-mix(in srgb, var(--brass) 25%, transparent);
  border-top-color: var(--brass);
  animation: mt-spin 0.9s linear infinite;
}
.mt-spinner--inline {
  width: 1rem;
  height: 1rem;
  border-width: 2px;
}
.mt-dot-pulse {
  animation: mt-pulse 1.8s ease-in-out infinite;
}
@keyframes mt-spin {
  to { transform: rotate(360deg); }
}
@keyframes mt-pulse {
  50% { opacity: 0.35; }
}

@media (max-width: 480px) {
  .mt-unit { min-width: 3.9rem; padding: 0.7rem 0.35rem 0.6rem; }
  .mt-sep { display: none; }
  .mt-countdown { gap: 0.4rem; }
  .mt-progress-meta { flex-direction: column; align-items: center; gap: 0.2rem; }
}

@media (prefers-reduced-motion: reduce) {
  .mt-spinner, .mt-dot-pulse { animation: none; }
  .mt-progress-bar { transition: none; }
}
</style>
