<template>
  <div class="space-y-6">
    <!-- ================= PHYSICAL CARD TYPES ================= -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h2 class="admin-panel-title">Physical card types</h2>
        <p class="text-body-sm text-secondary-500">
          Materials customers can pick at checkout, and the price per card.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <button
          class="admin-btn admin-btn--outline admin-btn--sm"
          :disabled="loading"
          @click="load"
        >
          <Icon name="heroicons:arrow-path" class="h-4 w-4" :class="{ 'animate-spin': loading }" />
          Refresh
        </button>
        <button class="admin-btn admin-btn--primary admin-btn--sm" @click="openCreate">
          <Icon name="heroicons:plus" class="h-4 w-4" />
          Add card type
        </button>
      </div>
    </div>

    <AdminLoadingState v-if="loading" variant="cards" :rows="2" />

    <div v-else class="admin-panel overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-body-sm">
          <thead class="border-b border-secondary-200 bg-secondary-50 text-caption uppercase tracking-wide text-secondary-500">
            <tr>
              <th class="px-4 py-3">Card type</th>
              <th class="px-4 py-3">Price / card</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Default</th>
              <th class="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-secondary-100">
            <tr v-for="type in cardTypes" :key="type.id">
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <img
                    v-if="type.front_image_url"
                    :src="imageUrl(type.front_image_url)"
                    :alt="`${type.name} front`"
                    class="h-9 w-14 shrink-0 rounded object-cover ring-1 ring-secondary-200"
                  />
                  <span v-else class="h-9 w-14 shrink-0 rounded ring-1 ring-secondary-200" :class="finishSwatch[type.finish] || finishSwatch.pvc"></span>
                  <div class="min-w-0">
                <p class="font-semibold text-secondary-900">
                  {{ type.name }}
                  <span v-if="type.is_active && type.show_on_homepage" class="ml-1 text-caption font-normal text-info-600">· on homepage</span>
                  <span v-else class="ml-1 text-caption font-normal text-secondary-400">· hidden from homepage</span>
                </p>
                <p class="text-caption text-secondary-500">
                  {{ type.material || '—' }}<span v-if="type.description"> · {{ type.description }}</span>
                </p>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3 font-semibold text-secondary-900">
                {{ currency }} {{ Number(type.price).toFixed(2) }}
              </td>
              <td class="px-4 py-3">
                <button
                  type="button"
                  class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors disabled:opacity-50"
                  :class="type.is_active ? 'bg-accent-500' : 'bg-secondary-300'"
                  :disabled="busyId === type.id"
                  :aria-label="type.is_active ? `Deactivate ${type.name}` : `Activate ${type.name}`"
                  @click="patch(type, { is_active: !type.is_active })"
                >
                  <span
                    class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                    :class="type.is_active ? 'translate-x-6' : 'translate-x-1'"
                  ></span>
                </button>
              </td>
              <td class="px-4 py-3">
                <AdminStatusBadge v-if="type.is_default" tone="success" label="Default" />
                <button
                  v-else-if="type.is_active"
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="busyId === type.id"
                  @click="patch(type, { is_default: true })"
                >
                  Make default
                </button>
                <span v-else class="text-caption text-secondary-400">—</span>
              </td>
              <td class="px-4 py-3">
                <div class="flex justify-end gap-1">
                  <button
                    type="button"
                    class="admin-icon-btn"
                    :title="`Edit ${type.name}`"
                    @click="openEdit(type)"
                  >
                    <Icon name="heroicons:pencil-square" class="h-5 w-5" />
                  </button>
                  <button
                    type="button"
                    class="admin-icon-btn !text-error-600"
                    :title="`Delete ${type.name}`"
                    @click="askDelete(type)"
                  >
                    <Icon name="heroicons:trash" class="h-5 w-5" />
                  </button>
                </div>
              </td>
            </tr>
            <tr v-if="!cardTypes.length">
              <td colspan="5" class="px-4 py-6 text-center text-secondary-500">
                No card types yet. Add one so customers can order a physical card.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ================= SHIPPING ================= -->
    <div class="admin-panel">
      <div class="admin-panel-body space-y-4">
        <div>
          <p class="admin-panel-title">Shipping &amp; order limits</p>
          <p class="admin-panel-subtitle">
            Flat shipping fee added once per order, whatever the quantity.
          </p>
        </div>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
          <div>
            <label class="admin-label" for="ship-fee">Shipping fee ({{ currency }})</label>
            <input
              id="ship-fee"
              v-model.number="settings.shipping_fee"
              type="number"
              step="0.01"
              min="0"
              class="admin-field"
            />
          </div>
          <div>
            <label class="admin-label" for="ship-label">Shipping label at checkout</label>
            <input
              id="ship-label"
              v-model="settings.shipping_label"
              type="text"
              maxlength="255"
              class="admin-field"
              placeholder="Standard delivery (5-7 business days)"
            />
          </div>
          <div>
            <label class="admin-label" for="max-qty">Max cards per order</label>
            <input
              id="max-qty"
              v-model.number="settings.max_card_quantity"
              type="number"
              step="1"
              min="1"
              max="50"
              class="admin-field"
            />
          </div>
        </div>
        <div class="flex justify-end">
          <button
            class="admin-btn admin-btn--primary admin-btn--sm"
            :disabled="savingSettings"
            @click="saveSettings"
          >
            <Icon name="heroicons:check" class="h-4 w-4" />
            {{ savingSettings ? 'Saving…' : 'Save shipping settings' }}
          </button>
        </div>
      </div>
    </div>

    <!-- ================= CREATE / EDIT MODAL ================= -->
    <Teleport to="body">
      <div
        v-if="formOpen"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        @click.self="formOpen = false"
      >
        <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-xl" role="dialog" aria-modal="true">
          <div class="border-b border-secondary-200 px-6 py-4">
            <h3 class="admin-panel-title">{{ form.id ? 'Edit card type' : 'Add card type' }}</h3>
          </div>
          <form class="space-y-4 px-6 py-5" @submit.prevent="submitForm">
            <div>
              <label class="admin-label" for="ct-name">Name</label>
              <input id="ct-name" v-model="form.name" type="text" maxlength="100" required class="admin-field" placeholder="e.g. Premium Metal" />
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="admin-label" for="ct-material">Material</label>
                <input id="ct-material" v-model="form.material" type="text" maxlength="100" class="admin-field" placeholder="e.g. Metal" />
              </div>
              <div>
                <label class="admin-label" for="ct-price">Price per card ({{ currency }})</label>
                <input id="ct-price" v-model.number="form.price" type="number" step="0.01" min="0" required class="admin-field" />
              </div>
            </div>
            <div>
              <label class="admin-label" for="ct-desc">Description</label>
              <textarea id="ct-desc" v-model="form.description" rows="2" maxlength="1000" class="admin-field text-body-sm"></textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="admin-label" for="ct-badge">Badge</label>
                <input id="ct-badge" v-model="form.badge" type="text" maxlength="50" class="admin-field" placeholder="e.g. Most Popular" />
              </div>
              <div>
                <label class="admin-label" for="ct-finish">Finish (when no photo)</label>
                <select id="ct-finish" v-model="form.finish" class="admin-field">
                  <option value="pvc">PVC (light)</option>
                  <option value="metal">Metal (dark)</option>
                  <option value="bamboo">Bamboo (wood)</option>
                </select>
              </div>
            </div>

            <!-- Homepage photos (existing card types only: the upload needs an id) -->
            <div v-if="form.id" class="rounded-xl border border-secondary-200 p-3">
              <p class="admin-label !mb-1">Homepage photos</p>
              <p class="admin-hint mb-3">
                Shown in "Premium card materials" on the homepage; the back appears on hover.
                JPG, PNG or WebP up to 5 MB, card ratio (about 85.6 × 54).
              </p>
              <div class="grid grid-cols-2 gap-3">
                <div v-for="side in ['front', 'back']" :key="side">
                  <div
                    class="relative flex aspect-[1.586] items-center justify-center overflow-hidden rounded-lg border border-dashed border-secondary-300 bg-secondary-50"
                  >
                    <img
                      v-if="form[`${side}_image_url`]"
                      :src="imageUrl(form[`${side}_image_url`])"
                      :alt="`${form.name} ${side}`"
                      class="h-full w-full object-cover"
                    />
                    <span v-else class="text-caption capitalize text-secondary-400">{{ side }}: no photo</span>
                  </div>
                  <div class="mt-2 flex gap-1">
                    <label class="admin-btn admin-btn--outline admin-btn--sm cursor-pointer" :class="{ 'opacity-50 pointer-events-none': uploadingSide }">
                      <Icon name="heroicons:arrow-up-tray" class="h-4 w-4" />
                      {{ uploadingSide === side ? 'Uploading…' : form[`${side}_image_url`] ? 'Replace' : 'Upload' }}
                      <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        class="sr-only"
                        @change="uploadImage(side, $event)"
                      />
                    </label>
                    <button
                      v-if="form[`${side}_image_url`]"
                      type="button"
                      class="admin-btn admin-btn--ghost admin-btn--sm !text-error-600"
                      :disabled="!!uploadingSide"
                      @click="removeImage(side)"
                    >
                      Remove
                    </button>
                  </div>
                </div>
              </div>
            </div>
            <p v-else class="admin-hint">Save the card type first, then edit it to upload homepage photos.</p>

            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="admin-label" for="ct-sort">Display order</label>
                <input id="ct-sort" v-model.number="form.sort_order" type="number" min="0" class="admin-field" />
              </div>
              <div class="flex flex-col justify-end gap-2 pb-1">
                <label class="flex items-center gap-2 text-body-sm text-secondary-700">
                  <input v-model="form.is_active" type="checkbox" class="rounded" />
                  Active (shown at checkout)
                </label>
                <label class="flex items-center gap-2 text-body-sm text-secondary-700">
                  <input v-model="form.is_default" type="checkbox" class="rounded" :disabled="!form.is_active" />
                  Default choice
                </label>
                <label class="flex items-center gap-2 text-body-sm text-secondary-700">
                  <input v-model="form.show_on_homepage" type="checkbox" class="rounded" />
                  Show on homepage <span class="text-caption text-secondary-400">(only while active)</span>
                </label>
              </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-secondary-200 pt-4">
              <button type="button" class="admin-btn admin-btn--ghost admin-btn--sm" @click="formOpen = false">Cancel</button>
              <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm" :disabled="savingForm">
                {{ savingForm ? 'Saving…' : form.id ? 'Save changes' : 'Add card type' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>

    <AdminConfirmDialog
      v-model="deleteOpen"
      title="Delete card type?"
      :message="deleteTarget ? `${deleteTarget.name} will no longer be offered at checkout. Past orders keep their card details.` : ''"
      confirm-label="Delete"
      tone="danger"
      :loading="deleting"
      @confirm="confirmDelete"
    />
  </div>
</template>

<script setup>
defineProps({
  currency: { type: String, default: 'MYR' },
});

const { $api, $toast } = useNuxtApp();

const cardTypes = ref([]);
const loading = ref(false);
const busyId = ref(null);

const settings = reactive({ shipping_fee: 0, shipping_label: '', max_card_quantity: 5 });
const savingSettings = ref(false);

const errorMessage = (error, fallback) => {
  const data = error?.response?.data;
  const firstFieldError = data?.errors && Object.values(data.errors)[0]?.[0];
  return firstFieldError || data?.message || fallback;
};

const load = async () => {
  loading.value = true;
  try {
    const [types, checkout] = await Promise.all([
      $api.get('/admin/card-types'),
      $api.get('/admin/checkout-settings'),
    ]);
    cardTypes.value = types?.data || [];
    if (checkout?.data) {
      settings.shipping_fee = Number(checkout.data.shipping_fee);
      settings.shipping_label = checkout.data.shipping_label || '';
      settings.max_card_quantity = Number(checkout.data.max_card_quantity);
    }
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to load card types'));
  } finally {
    loading.value = false;
  }
};

// Quick toggles (active / default) straight from the table.
const patch = async (type, changes) => {
  busyId.value = type.id;
  try {
    await $api.put(`/admin/card-types/${type.id}`, changes);
    await load();
    $toast.success('Card type updated');
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to update card type'));
  } finally {
    busyId.value = null;
  }
};

const saveSettings = async () => {
  savingSettings.value = true;
  try {
    await $api.put('/admin/checkout-settings', { ...settings });
    $toast.success('Shipping settings saved');
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to save shipping settings'));
  } finally {
    savingSettings.value = false;
  }
};

// ---- create / edit ----
const formOpen = ref(false);
const savingForm = ref(false);
const blankForm = () => ({
  id: null,
  name: '',
  material: '',
  description: '',
  price: 0,
  sort_order: (cardTypes.value.at(-1)?.sort_order ?? 0) + 1,
  badge: '',
  finish: 'pvc',
  is_active: true,
  is_default: false,
  show_on_homepage: true,
  front_image_url: null,
  back_image_url: null,
});
const form = reactive(blankForm());

// Small colour chips standing in for the homepage finish when there's no photo.
const finishSwatch = {
  pvc: 'bg-gradient-to-br from-white to-secondary-200',
  metal: 'bg-gradient-to-br from-secondary-600 to-secondary-900',
  bamboo: 'bg-gradient-to-br from-amber-200 to-amber-500',
};

// Uploaded photos are stored as /storage/... on the API host.
const config = useRuntimeConfig();
const imageUrl = (url) => {
  if (!url || /^https?:\/\//.test(url)) return url;
  let base = (config.public?.apiBase || config.public?.apiBaseUrl || '').trim();
  if (!base) base = 'http://localhost:8000/api';
  return `${base.replace(/\/api\/?$/, '')}${url.startsWith('/') ? url : `/${url}`}`;
};

// ---- homepage photos ----
const uploadingSide = ref(null);

const applyImages = (updated) => {
  form.front_image_url = updated?.front_image_url ?? null;
  form.back_image_url = updated?.back_image_url ?? null;
  const row = cardTypes.value.find((t) => t.id === updated?.id);
  if (row) Object.assign(row, updated);
};

const uploadImage = async (side, event) => {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file || !form.id) return;
  if (file.size > 5 * 1024 * 1024) {
    $toast.error('Image must be 5 MB or smaller');
    return;
  }
  const body = new FormData();
  body.append('side', side);
  body.append('image', file);
  uploadingSide.value = side;
  try {
    const response = await $api.post(`/admin/card-types/${form.id}/image`, body);
    applyImages(response?.data);
    $toast.success('Photo uploaded');
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to upload photo'));
  } finally {
    uploadingSide.value = null;
  }
};

const removeImage = async (side) => {
  if (!form.id) return;
  uploadingSide.value = side;
  try {
    const response = await $api.delete(`/admin/card-types/${form.id}/image/${side}`);
    applyImages(response?.data);
    $toast.success('Photo removed');
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to remove photo'));
  } finally {
    uploadingSide.value = null;
  }
};

const openCreate = () => {
  Object.assign(form, blankForm());
  formOpen.value = true;
};

const openEdit = (type) => {
  Object.assign(form, {
    id: type.id,
    name: type.name,
    material: type.material || '',
    description: type.description || '',
    price: Number(type.price),
    sort_order: type.sort_order,
    badge: type.badge || '',
    finish: type.finish || 'pvc',
    is_active: type.is_active,
    is_default: type.is_default,
    show_on_homepage: type.show_on_homepage,
    front_image_url: type.front_image_url,
    back_image_url: type.back_image_url,
  });
  formOpen.value = true;
};

watch(() => form.is_active, (active) => {
  if (!active) form.is_default = false;
});

const submitForm = async () => {
  savingForm.value = true;
  const { id, ...payload } = form;
  try {
    if (id) {
      await $api.put(`/admin/card-types/${id}`, payload);
    } else {
      await $api.post('/admin/card-types', payload);
    }
    formOpen.value = false;
    await load();
    $toast.success(id ? 'Card type updated' : 'Card type added');
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to save card type'));
  } finally {
    savingForm.value = false;
  }
};

// ---- delete ----
const deleteOpen = ref(false);
const deleteTarget = ref(null);
const deleting = ref(false);

const askDelete = (type) => {
  deleteTarget.value = type;
  deleteOpen.value = true;
};

const confirmDelete = async () => {
  if (!deleteTarget.value) return;
  deleting.value = true;
  try {
    await $api.delete(`/admin/card-types/${deleteTarget.value.id}`);
    deleteOpen.value = false;
    await load();
    $toast.success('Card type deleted');
  } catch (error) {
    $toast.error(errorMessage(error, 'Failed to delete card type'));
  } finally {
    deleting.value = false;
  }
};

onMounted(load);
</script>
