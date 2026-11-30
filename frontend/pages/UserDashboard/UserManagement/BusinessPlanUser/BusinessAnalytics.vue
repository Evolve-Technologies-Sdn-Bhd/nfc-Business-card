<!-- pages/UserDashboard/UserManagement/BusinessPlanUser/BusinessAnalytics.vue
     Business analytics: every card in the business, by card or by team member.
     Access is enforced by middleware/portal-access.global.js; the API limits
     team-wide data to the owner and business admins. -->
<template>
  <ProfileAnalyticsDashboard
    title="Analytics"
    description="Reach across every card in your business, by card or by team member."
    team-mode
  />
</template>

<script setup>
definePageMeta({
  layout: "user-dashboard",
  middleware: ["auth"],
});

useHead({ title: "Business analytics — NFCGo" });
</script>
