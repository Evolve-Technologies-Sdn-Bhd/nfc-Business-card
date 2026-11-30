<!-- pages/UserDashboard/Analytics.vue
     Basic plan analytics. Access is enforced by middleware/portal-access.global.js. -->
<template>
  <ProfileAnalyticsDashboard
    title="Analytics"
    description="Taps on your card, visits to your profile and what visitors do there."
  />
</template>

<script setup>
definePageMeta({
  layout: "user-dashboard",
});

useHead({ title: "Analytics — NFCGo" });
</script>
