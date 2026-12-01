<!-- components/ProfileAnalyticsDashboard.vue
     Profile & NFC card analytics for the signed-in owner (GET /analytics/summary).
     Shared by the Basic, Premium and Business analytics pages. Every number
     comes from recorded events; anything that cannot be measured is shown as
     "—" with the reason, never estimated. -->
<template>
  <div>
    <AdminPageHeader
      eyebrow="Analytics"
      eyebrow-icon="heroicons:chart-bar"
      :title="title"
      :description="description"
    >
      <template v-if="hasCards" #actions>
        <button type="button" class="admin-btn admin-btn--outline" :disabled="!summary" @click="exportCsv">
          <Icon name="heroicons:arrow-down-tray" class="h-4 w-4" />
          Export CSV
        </button>
      </template>
    </AdminPageHeader>

    <!-- Filters -->
    <div v-if="hasCards" class="admin-panel mb-6">
      <div class="admin-panel-body grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6">
        <div class="col-span-2 md:col-span-1">
          <label class="admin-label" for="pa-period">Period</label>
          <select id="pa-period" v-model="filters.period" class="admin-field">
            <option value="7d">Last 7 days</option>
            <option value="30d">Last 30 days</option>
            <option value="90d">Last 90 days</option>
            <option value="12m">Last 12 months</option>
            <option value="custom">Custom range</option>
          </select>
        </div>
        <template v-if="filters.period === 'custom'">
          <div>
            <label class="admin-label" for="pa-from">From</label>
            <input id="pa-from" v-model="filters.from" type="date" class="admin-field" :max="filters.to || today" />
          </div>
          <div>
            <label class="admin-label" for="pa-to">To</label>
            <input id="pa-to" v-model="filters.to" type="date" class="admin-field" :min="filters.from" :max="today" />
          </div>
        </template>
        <div>
          <label class="admin-label" for="pa-gran">View</label>
          <select id="pa-gran" v-model="filters.granularity" class="admin-field">
            <option value="">Automatic</option>
            <option value="day">Daily</option>
            <option value="week">Weekly</option>
            <option value="month">Monthly</option>
          </select>
        </div>
        <div v-if="cardOptions.length > 1" class="col-span-2 md:col-span-1">
          <label class="admin-label" for="pa-card">Card</label>
          <select id="pa-card" v-model="filters.card_id" class="admin-field">
            <option value="">All cards ({{ cardOptions.length }})</option>
            <option v-for="card in cardOptions" :key="card.id" :value="String(card.id)">{{ card.label }}</option>
          </select>
        </div>
        <div v-if="teamMode && employees.length" class="col-span-2 md:col-span-1">
          <label class="admin-label" for="pa-emp">Team member</label>
          <select id="pa-emp" v-model="filters.employee_id" class="admin-field">
            <option value="">Everyone</option>
            <option v-for="emp in employees" :key="emp.id" :value="String(emp.id)">{{ employeeName(emp) }}</option>
          </select>
        </div>
      </div>
      <p v-if="rangeError" class="px-5 pb-4 text-caption text-red-600">{{ rangeError }}</p>
    </div>

    <!-- No card at all -->
    <div v-if="!loading && !hasCards" class="admin-panel">
      <div class="admin-panel-body">
        <AdminEmptyState
          icon="heroicons:credit-card"
          title="No card yet"
          description="Analytics start once you have a card. Taps, profile views and contact actions will appear here."
        />
        <div class="mt-4 flex justify-center">
          <NuxtLink to="/Onboarding/plan" class="admin-btn admin-btn--primary">Get an NFC card</NuxtLink>
        </div>
      </div>
    </div>

    <AdminLoadingState v-else-if="loading && !summary" variant="cards" />

    <div v-else-if="loadError" class="admin-panel">
      <div class="admin-panel-body">
        <AdminEmptyState icon="heroicons:exclamation-triangle" title="Analytics could not be loaded" :description="loadError" />
        <div class="mt-4 flex justify-center">
          <button type="button" class="admin-btn admin-btn--outline" @click="load">Try again</button>
        </div>
      </div>
    </div>

    <template v-else-if="summary">
      <div v-if="!summary.has_any_data" class="mb-6 rounded-xl border border-accent-200 bg-accent-50 px-4 py-3 text-body-sm text-secondary-700">
        <strong>No activity recorded yet.</strong>
        Taps, QR scans, profile views and contact clicks are recorded from the moment someone opens your profile.
        Share your profile link or tap your card on a phone to see the first numbers.
      </div>

      <!-- Overview -->
      <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4" :class="{ 'opacity-60': loading }">
        <AdminStatTile
          v-for="tile in overviewTiles"
          :key="tile.key"
          :label="tile.label"
          :value="tile.value"
          :icon="tile.icon"
          :hint="tile.hint"
          :trend="tile.trend"
          :trend-value="tile.trendValue"
        />
      </div>

      <!-- Activity over time -->
      <AdminSectionCard title="Activity over time" :subtitle="seriesSubtitle" class="mb-6">
        <div class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Chart metric">
          <button
            v-for="m in chartMetrics"
            :key="m.key"
            type="button"
            role="tab"
            :aria-selected="chartMetric === m.key"
            class="rounded-full border px-3 py-1 text-caption font-medium transition"
            :class="chartMetric === m.key ? 'border-accent-500 bg-accent-50 text-secondary-900' : 'border-secondary-200 text-secondary-600 hover:border-secondary-300'"
            @click="chartMetric = m.key"
          >
            {{ m.label }} · {{ formatNumber(summary.totals[m.key] ?? 0) }}
          </button>
        </div>
        <AnalyticsChart
          type="bar"
          :data="chartData"
          :height="240"
          :title="`${chartMetricLabel} over time`"
          :empty-message="`No ${chartMetricLabel.toLowerCase()} in this period`"
        />
      </AdminSectionCard>

      <div class="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <!-- Engagement -->
        <AdminSectionCard title="Contact interactions" subtitle="What visitors did on the profile.">
          <ul class="space-y-3">
            <li v-for="row in summary.contact_breakdown" :key="row.key">
              <div class="flex items-center justify-between text-body-sm">
                <span class="text-secondary-700">{{ row.label }}</span>
                <span class="font-semibold text-secondary-900">{{ formatNumber(row.count) }}</span>
              </div>
              <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-secondary-100">
                <div class="h-full rounded-full bg-accent-500" :style="{ width: barWidth(row.count, maxContact) }"></div>
              </div>
            </li>
          </ul>
          <p class="mt-4 text-caption text-secondary-500">
            Clicks are counted only while Click Analytics is on in your profile's Links settings.
          </p>
        </AdminSectionCard>

        <AdminSectionCard title="Most clicked links" subtitle="Social and website links on your profile.">
          <AdminEmptyState
            v-if="!summary.top_links.length"
            icon="heroicons:link"
            title="No link clicks in this period"
            description="Clicks on your website and social links will be listed here."
          />
          <ol v-else class="divide-y divide-secondary-100">
            <li v-for="(link, i) in summary.top_links" :key="i" class="flex items-center justify-between py-2.5 text-body-sm">
              <span class="flex min-w-0 items-center gap-3">
                <span class="w-5 text-caption text-secondary-400">{{ i + 1 }}</span>
                <span class="truncate text-secondary-800">{{ link.label }}</span>
              </span>
              <span class="font-semibold text-secondary-900">{{ formatNumber(link.count) }}</span>
            </li>
          </ol>
        </AdminSectionCard>
      </div>

      <!-- Traffic -->
      <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <AdminSectionCard title="How visitors arrived" subtitle="Share of profile views.">
          <BreakdownList :rows="summary.arrival_sources" empty="No profile views in this period" />
          <p class="mt-3 text-caption text-secondary-500">
            Cards and QR codes encoded before this update open the plain profile link, so their visits show as “Direct / typed”.
          </p>
        </AdminSectionCard>
        <AdminSectionCard title="Devices" subtitle="Profile views by device type.">
          <BreakdownList :rows="summary.devices" empty="No profile views in this period" />
        </AdminSectionCard>
        <AdminSectionCard title="Referring sites" subtitle="Where shared links were opened from.">
          <BreakdownList :rows="summary.referrers" empty="No referring sites recorded" :show-percent="false" />
        </AdminSectionCard>
      </div>

      <!-- Card performance -->
      <AdminSectionCard title="Card performance" :subtitle="`${summary.cards.length} card${summary.cards.length === 1 ? '' : 's'} in this view`" flush class="mb-6">
        <div class="overflow-x-auto">
          <table class="admin-table min-w-full">
            <thead>
              <tr>
                <th>Card</th>
                <th class="text-right">NFC taps</th>
                <th class="text-right">QR scans</th>
                <th class="text-right">Profile views</th>
                <th class="text-right">Interactions</th>
                <th>Last tap</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(card, i) in summary.cards" :key="card.id">
                <td>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-secondary-900">{{ card.label }}</span>
                    <AdminStatusBadge v-if="i === 0 && (card.nfc_taps || card.profile_views)" tone="brass" label="Most active" />
                    <AdminStatusBadge v-else-if="!card.nfc_taps && !card.profile_views && !card.interactions" tone="neutral" label="No activity" />
                  </div>
                  <div class="font-mono text-caption text-secondary-500">{{ card.reference }}</div>
                </td>
                <td class="text-right">{{ formatNumber(card.nfc_taps) }}</td>
                <td class="text-right">{{ formatNumber(card.qr_scans) }}</td>
                <td class="text-right">{{ formatNumber(card.profile_views) }}</td>
                <td class="text-right">{{ formatNumber(card.interactions) }}</td>
                <td class="text-secondary-600">{{ card.last_tap_at ? formatDateTime(card.last_tap_at) : 'Never' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </AdminSectionCard>

      <!-- Recent activity -->
      <AdminSectionCard title="Recent activity" subtitle="Latest events across the cards in this view.">
        <AdminEmptyState v-if="!summary.recent.length" icon="heroicons:clock" title="Nothing yet" description="Events appear here as soon as they are recorded." />
        <ul v-else class="divide-y divide-secondary-100">
          <li v-for="(e, i) in summary.recent" :key="i" class="flex items-center justify-between gap-3 py-2.5 text-body-sm">
            <span class="flex min-w-0 items-center gap-3">
              <Icon :name="eventIcon(e.action)" class="h-4 w-4 shrink-0 text-accent-600" />
              <span class="truncate text-secondary-800">
                {{ eventLabel(e) }}
                <span v-if="e.device" class="text-secondary-500"> · {{ capitalize(e.device) }}</span>
              </span>
            </span>
            <span class="shrink-0 text-caption text-secondary-500">{{ formatDateTime(e.at) }}</span>
          </li>
        </ul>
      </AdminSectionCard>
    </template>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onMounted, reactive, ref, watch } from 'vue';

const props = defineProps({
  title: { type: String, default: 'Analytics' },
  description: { type: String, default: 'Taps, profile views and what visitors do on your profile.' },
  // Business owners/admins: adds the team member filter.
  teamMode: { type: Boolean, default: false },
});

const { $api } = useNuxtApp();
const toast = useToast();

const tz = (() => {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
  } catch (_) {
    return 'UTC';
  }
})();
const today = new Date().toISOString().slice(0, 10);

const filters = reactive({ period: '30d', from: '', to: '', granularity: '', card_id: '', employee_id: '' });
const summary = ref(null);
const scope = ref({ card_count: null });
const cardOptions = ref([]);
const employees = ref([]);
const loading = ref(true);
const loadError = ref('');
const rangeError = ref('');
const chartMetric = ref('profile_views');

const hasCards = computed(() => scope.value.card_count === null || scope.value.card_count > 0 || cardOptions.value.length > 0);

const formatNumber = (n) => (n === null || n === undefined ? '—' : new Intl.NumberFormat().format(n));
const capitalize = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : '');
const formatDateTime = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
};
const formatDate = (ymd) => (ymd ? new Date(`${ymd}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const employeeName = (e) => e.full_name || [e.first_name, e.last_name].filter(Boolean).join(' ') || e.name || e.email;

const trendFor = (key) => {
  const change = summary.value?.change?.[key];
  if (change === null || change === undefined) return { trend: '', trendValue: '' };
  return { trend: change < 0 ? 'down' : 'up', trendValue: `${change > 0 ? '+' : ''}${change}% vs previous period` };
};

const overviewTiles = computed(() => {
  const t = summary.value?.totals || {};
  const since = summary.value?.unique_visitors_measured_since;
  return [
    { key: 'nfc_taps', label: 'NFC card taps', value: formatNumber(t.nfc_taps), icon: 'heroicons:signal', ...trendFor('nfc_taps') },
    { key: 'profile_views', label: 'Profile views', value: formatNumber(t.profile_views), icon: 'heroicons:eye', ...trendFor('profile_views') },
    {
      key: 'unique_visitors',
      label: 'Unique visitors',
      value: formatNumber(t.unique_visitors),
      icon: 'heroicons:users',
      hint: t.unique_visitors === null ? 'Not measurable for older visits' : since ? `Counted per day since ${formatDate(since)}` : '',
      trend: '',
      trendValue: '',
    },
    {
      key: 'engagement_rate',
      label: 'Engagement rate',
      value: t.engagement_rate === null || t.engagement_rate === undefined ? '—' : `${t.engagement_rate}%`,
      icon: 'heroicons:cursor-arrow-rays',
      hint: 'Visitors who tapped a contact, link, save or share',
      trend: '',
      trendValue: '',
    },
    { key: 'link_clicks', label: 'Link clicks', value: formatNumber(t.link_clicks), icon: 'heroicons:link', ...trendFor('link_clicks') },
    { key: 'whatsapp_clicks', label: 'WhatsApp clicks', value: formatNumber(t.whatsapp_clicks), icon: 'heroicons:chat-bubble-left-right', ...trendFor('whatsapp_clicks') },
    { key: 'contact_downloads', label: 'Contacts saved', value: formatNumber(t.contact_downloads), icon: 'heroicons:user-plus', ...trendFor('contact_downloads') },
    { key: 'qr_scans', label: 'QR code scans', value: formatNumber(t.qr_scans), icon: 'heroicons:qr-code', ...trendFor('qr_scans') },
  ];
});

const chartMetrics = [
  { key: 'profile_views', label: 'Profile views' },
  { key: 'nfc_taps', label: 'NFC taps' },
  { key: 'qr_scans', label: 'QR scans' },
  { key: 'interactions', label: 'Interactions' },
];
const chartMetricLabel = computed(() => chartMetrics.find((m) => m.key === chartMetric.value)?.label || '');
const chartData = computed(() => (summary.value?.series || []).map((b) => ({ label: b.label, value: b[chartMetric.value] || 0 })));
const seriesSubtitle = computed(() => {
  const r = summary.value?.range;
  if (!r) return '';
  const by = { day: 'per day', week: 'per week', month: 'per month' }[r.granularity] || '';
  return `${formatDate(r.from)} – ${formatDate(r.to)}, ${by} (${r.timezone})`;
});

const maxContact = computed(() => Math.max(1, ...(summary.value?.contact_breakdown || []).map((r) => r.count)));
const barWidth = (count, max) => `${Math.max(count > 0 ? 3 : 0, Math.round((count / max) * 100))}%`;

const EVENT_LABELS = {
  nfc_tap: 'NFC card tapped',
  qr_scan: 'QR code scanned',
  profile_view: 'Profile opened',
  link_click: 'Link opened',
  website_click: 'Website opened',
  whatsapp_click: 'WhatsApp opened',
  phone_click: 'Phone number tapped',
  email_click: 'Email opened',
  map_click: 'Map opened',
  contact_download: 'Contact saved',
  profile_share: 'Profile shared',
};
const EVENT_ICONS = {
  nfc_tap: 'heroicons:signal',
  qr_scan: 'heroicons:qr-code',
  profile_view: 'heroicons:eye',
  whatsapp_click: 'heroicons:chat-bubble-left-right',
  phone_click: 'heroicons:phone',
  email_click: 'heroicons:envelope',
  map_click: 'heroicons:map-pin',
  contact_download: 'heroicons:user-plus',
  profile_share: 'heroicons:share',
};
const SOURCE_LABELS = { nfc: 'via NFC', qr: 'via QR code', link: 'from a shared link', direct: 'directly' };
const eventIcon = (action) => EVENT_ICONS[action] || 'heroicons:link';
const eventLabel = (e) => {
  let label = EVENT_LABELS[e.action] || e.action;
  if (e.action === 'link_click' && e.target) label = `Opened ${e.target}`;
  if (e.action === 'profile_view' && SOURCE_LABELS[e.source]) label += ` ${SOURCE_LABELS[e.source]}`;
  return label;
};

// Small breakdown list used by the traffic cards.
const BreakdownList = defineComponent({
  props: { rows: { type: Array, default: () => [] }, empty: { type: String, default: '' }, showPercent: { type: Boolean, default: true } },
  setup(p) {
    return () =>
      !p.rows.length
        ? h('p', { class: 'py-4 text-center text-body-sm text-secondary-500' }, p.empty)
        : h(
            'ul',
            { class: 'space-y-3' },
            p.rows.map((row) =>
              h('li', { key: row.key || row.label }, [
                h('div', { class: 'flex items-center justify-between text-body-sm' }, [
                  h('span', { class: 'text-secondary-700' }, row.label),
                  h('span', { class: 'font-semibold text-secondary-900' }, [
                    new Intl.NumberFormat().format(row.count),
                    p.showPercent && row.percentage !== undefined ? h('span', { class: 'ml-1 font-normal text-secondary-500' }, `(${row.percentage}%)`) : null,
                  ]),
                ]),
                p.showPercent
                  ? h('div', { class: 'mt-1 h-1.5 overflow-hidden rounded-full bg-secondary-100' }, [
                      h('div', { class: 'h-full rounded-full bg-accent-500', style: { width: `${row.percentage || 0}%` } }),
                    ])
                  : null,
              ]),
            ),
          );
  },
});

let requestId = 0;
const load = async () => {
  rangeError.value = '';
  if (filters.period === 'custom') {
    if (!filters.from || !filters.to) {
      rangeError.value = 'Choose a start and end date.';
      return;
    }
    if (filters.from > filters.to) {
      rangeError.value = 'The start date must be before the end date.';
      return;
    }
  }

  const params = { period: filters.period, tz };
  if (filters.period === 'custom') Object.assign(params, { from: filters.from, to: filters.to });
  if (filters.granularity) params.granularity = filters.granularity;
  if (filters.card_id) params.card_id = filters.card_id;
  if (filters.employee_id) params.employee_id = filters.employee_id;

  const id = ++requestId;
  loading.value = true;
  loadError.value = '';
  try {
    const response = await $api.get('/analytics/summary', { params });
    if (id !== requestId) return; // a newer request superseded this one
    if (!response?.success) throw new Error(response?.message || 'Failed to load analytics');
    summary.value = response.data;
    scope.value = response.scope || { card_count: 0 };
    // Remember the full card list from an unfiltered view for the card picker.
    if (!filters.card_id && !filters.employee_id) {
      cardOptions.value = (response.data.cards || []).map((c) => ({ id: c.id, label: c.label }));
    }
  } catch (error) {
    if (id !== requestId) return;
    const message = error?.data?.message || error?.response?.data?.message || error?.message;
    loadError.value = message || 'Please try again in a moment.';
  } finally {
    if (id === requestId) loading.value = false;
  }
};

const loadEmployees = async () => {
  if (!props.teamMode) return;
  try {
    const response = await $api.get('/business/employees');
    if (response?.success) employees.value = response.employees || [];
  } catch (_) {
    employees.value = [];
  }
};

watch(
  () => [filters.period, filters.from, filters.to, filters.granularity, filters.card_id, filters.employee_id],
  () => load(),
);

const csvCell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
const exportCsv = () => {
  const s = summary.value;
  if (!s) return;
  const lines = [];
  lines.push(['NFCGo analytics', `${s.range.from} to ${s.range.to}`, s.range.timezone].map(csvCell).join(','));
  lines.push('');
  lines.push(['Metric', 'Value'].map(csvCell).join(','));
  Object.entries(s.totals).forEach(([k, v]) => lines.push([k, v === null ? '' : v].map(csvCell).join(',')));
  lines.push('');
  lines.push(['Period', 'NFC taps', 'QR scans', 'Profile views', 'Interactions'].map(csvCell).join(','));
  s.series.forEach((b) => lines.push([b.label, b.nfc_taps, b.qr_scans, b.profile_views, b.interactions].map(csvCell).join(',')));
  lines.push('');
  lines.push(['Card', 'Reference', 'NFC taps', 'QR scans', 'Profile views', 'Interactions', 'Last tap'].map(csvCell).join(','));
  s.cards.forEach((c) => lines.push([c.label, c.reference, c.nfc_taps, c.qr_scans, c.profile_views, c.interactions, c.last_tap_at || ''].map(csvCell).join(',')));

  const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `nfcgo-analytics-${s.range.from}-to-${s.range.to}.csv`;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  setTimeout(() => URL.revokeObjectURL(url), 1000);
  toast?.success?.('Analytics exported');
};

onMounted(() => {
  load();
  loadEmployees();
});
</script>
