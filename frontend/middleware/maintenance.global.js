// middleware/maintenance.global.js
//
// While maintenance mode is on, send everyone except Super Admins to /maintenance.

import { useMaintenance, isMaintenanceExemptPath } from "~/composables/useMaintenance";

export default defineNuxtRouteMiddleware(async (to) => {
  if (!process.client) return;

  const { fetchStatus } = useMaintenance();
  const status = await fetchStatus();
  if (!status?.active) return;

  const authStore = useAuthStore();
  if (typeof authStore.isSuperAdmin === "function" && authStore.isSuperAdmin()) return;

  if (isMaintenanceExemptPath(to, status)) return;

  return navigateTo("/maintenance", { replace: true });
});
