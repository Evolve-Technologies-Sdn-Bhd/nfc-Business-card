<!-- pages/UserDashboard/UserManagement/PremiumPlanUser/PremiumAnalytics.vue
     Premium plan analytics across all of the owner's cards.
     Access is enforced by middleware/portal-access.global.js. -->
<template>
  <ProfileAnalyticsDashboard
    title="Analytics"
    description="Compare taps, profile views and contact actions across your cards, or focus on one."
  />
</template>

<script setup>
definePageMeta({
  layout: "user-dashboard",
  middleware: ["auth"],
});

useHead({ title: "Analytics — NFCGo" });
</script>
