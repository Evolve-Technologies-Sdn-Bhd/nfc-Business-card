// composables/useMaintenance.js
//
// Shared maintenance-mode status (set by admins in System Configuration →
// Maintenance). The backend is the real gate — it answers 503 MAINTENANCE_MODE
// to everyone but Super Admins — this just lets the UI route people to /maintenance and show
// a notice before a scheduled window starts.

const TTL_MS = 30_000;

export function useMaintenance() {
  const status = useState("maintenance-status", () => null);
  const fetchedAt = useState("maintenance-status-at", () => 0);

  const fetchStatus = async (force = false) => {
    if (!process.client) return status.value;
    if (!force && status.value && Date.now() - fetchedAt.value < TTL_MS) {
      return status.value;
    }
    try {
      const { $api } = useNuxtApp();
      const res = await $api.get("/maintenance/status", { _skipAbort: true });
      if (res?.success) {
        status.value = res.data;
        fetchedAt.value = Date.now();
      }
    } catch (_) {
      // Network trouble: keep whatever we knew; never block navigation on it.
    }
    return status.value;
  };

  // Called by the API plugin when a request comes back 503 MAINTENANCE_MODE.
  const setStatus = (data) => {
    if (!data) return;
    status.value = data;
    fetchedAt.value = Date.now();
  };

  return { status, fetchStatus, setStatus };
}

// Pages anyone may still open while maintenance is on. Everything else —
// including the normal login and register pages — shows the maintenance page,
// so end users see straight away that the system is under maintenance.
// The admin sign-in (/UserAccount/login?admin=1, linked from the maintenance
// page) stays open so a Super Admin can still get in.
export function isMaintenanceExemptPath(to, status) {
  const path = to.path;
  const isAdminLogin = path.startsWith("/UserAccount/login") && to.query?.admin === "1";
  if (
    path === "/maintenance" ||
    isAdminLogin ||
    path.startsWith("/UserAccount/ResetPass") || // reset link from an e-mail
    path.startsWith("/auth/callback") || // OAuth return; a blocked login is redirected after
    path.startsWith("/legal") // Terms / Privacy / Refund stay readable (API: api/legal/* is open too)
  ) {
    return true;
  }
  // NFC chip links (/t/{code}) lead to a public profile, so they follow the same rule.
  if (status?.allow_public_profiles && (path.startsWith("/profile") || path.startsWith("/t/"))) return true;
  return false;
}
