<!-- pages/AdminManagement/card-designer.vue
     Card Designer studio: compose NFC card artwork (front & back) with
     draggable elements, smart guides, alignment, layers, rich text, undo,
     keyboard shortcuts, PDF export and "Save as template". Text measuring and
     canvas drawing live in utils/cardDesign.js so previews match exports. -->
<template>
  <div class="cd">
    <!-- ── Top bar ─────────────────────────────────────────── -->
    <header class="cd-top">
      <div class="flex min-w-0 items-center gap-3">
        <span class="cd-badge"><Icon name="heroicons:paint-brush" class="h-5 w-5" /></span>
        <div class="min-w-0">
          <p class="cd-eyebrow">Card Designer</p>
          <input
            v-model="design.name"
            type="text"
            class="cd-name"
            placeholder="Untitled design"
            maxlength="120"
            aria-label="Design name"
          />
        </div>
        <span class="cd-state" :class="{ 'is-dirty': dirty }">
          <span class="cd-state-dot"></span>
          {{ dirty ? 'Unsaved changes' : design.id ? 'All changes saved' : 'Not saved yet' }}
        </span>
      </div>

      <div class="flex items-center gap-1">
        <button type="button" class="cd-tool" :disabled="!canUndo" title="Undo (Ctrl+Z)" @click="undo">
          <Icon name="lucide:undo-2" class="h-4 w-4" />
        </button>
        <button type="button" class="cd-tool" :disabled="!canRedo" title="Redo (Ctrl+Shift+Z)" @click="redo">
          <Icon name="lucide:redo-2" class="h-4 w-4" />
        </button>
        <span class="cd-sep"></span>
        <button type="button" class="cd-tool" title="Keyboard shortcuts (?)" @click="showShortcuts = true">
          <Icon name="lucide:keyboard" class="h-4 w-4" />
        </button>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2">
        <button type="button" class="admin-btn admin-btn--outline admin-btn--sm" @click="openLibrary">
          <Icon name="lucide:folder-open" class="h-4 w-4" />
          Library
        </button>
        <button type="button" class="admin-btn admin-btn--outline admin-btn--sm" @click="confirmNewDesign">
          <Icon name="lucide:file-plus" class="h-4 w-4" />
          New
        </button>
        <button type="button" class="admin-btn admin-btn--outline admin-btn--sm" :disabled="exporting" @click="exportPdf">
          <Icon :name="exporting ? 'heroicons:arrow-path' : 'lucide:download'" class="h-4 w-4" :class="{ 'animate-spin': exporting }" />
          PDF
        </button>
        <button
          type="button"
          class="admin-btn admin-btn--outline admin-btn--sm"
          :title="design.template ? `Linked to template “${design.template.name}”${autoSync ? ' — updates when you save' : ' — auto-update off'}` : 'Publish this design as a card template'"
          @click="openTemplateModal"
        >
          <Icon
            :name="syncingTemplate ? 'heroicons:arrow-path' : design.template ? 'lucide:link' : 'lucide:layout-template'"
            class="h-4 w-4"
            :class="{ 'animate-spin': syncingTemplate, 'text-emerald-600': design.template && autoSync && !syncingTemplate }"
          />
          <span class="max-w-[10rem] truncate">{{ design.template ? design.template.name : 'Publish as template' }}</span>
        </button>
        <button type="button" class="admin-btn admin-btn--primary admin-btn--sm" :disabled="saving" title="Save (Ctrl+S)" @click="saveDesign">
          <Icon :name="saving ? 'heroicons:arrow-path' : 'lucide:save'" class="h-4 w-4" :class="{ 'animate-spin': saving }" />
          {{ design.id ? 'Update' : 'Save' }}
        </button>
      </div>
    </header>

    <div class="cd-shell">
      <!-- ── Left panel ─────────────────────────────────────── -->
      <aside class="cd-panel">
        <nav class="cd-tabs" role="tablist">
          <button
            v-for="t in LEFT_TABS"
            :key="t.key"
            type="button"
            role="tab"
            :aria-selected="leftTab === t.key"
            class="cd-tab"
            :class="{ 'is-active': leftTab === t.key }"
            @click="leftTab = t.key"
          >
            <Icon :name="t.icon" class="h-4 w-4" />
            {{ t.label }}
          </button>
        </nav>

        <div class="cd-scroll">
          <!-- Elements -->
          <template v-if="leftTab === 'elements'">
            <p class="cd-h">Basic</p>
            <div class="grid grid-cols-3 gap-1.5">
              <button
                v-for="p in PALETTE"
                :key="p.type"
                type="button"
                class="cd-tile"
                draggable="true"
                :title="`Add ${p.label.toLowerCase()} — or drag onto the card`"
                @click="addElement(p.type)"
                @dragstart="onPaletteDragStart($event, p.type)"
              >
                <Icon :name="p.icon" class="h-5 w-5" />
                <span>{{ p.label }}</span>
              </button>
            </div>
            <p class="cd-hint">Tip: drop an image file from your computer straight onto the card.</p>

            <p class="cd-h mt-5">Customer data</p>
            <p class="cd-hint -mt-1 mb-2">Filled with each customer's own details.</p>
            <div v-for="group in [BASIC_DATA_PALETTE, PREMIUM_DATA_PALETTE]" :key="group[0].field">
              <template v-if="group === PREMIUM_DATA_PALETTE">
                <p class="cd-h mt-4">Premium back side</p>
                <p class="cd-hint -mt-1 mb-2">From the "Back Side Information" a Premium customer fills in when ordering.</p>
              </template>
              <div class="flex flex-col gap-1">
                <button
                  v-for="f in group"
                  :key="f.field"
                  type="button"
                  class="cd-row"
                  :class="{ 'is-on': fieldOnSide(f.field) }"
                  draggable="true"
                  @click="addDataElement(f.field)"
                  @dragstart="onPaletteDragStart($event, 'data:' + f.field)"
                >
                  <Icon :name="f.icon" class="h-4 w-4 shrink-0" />
                  <span class="flex-1 truncate">{{ f.label }}</span>
                  <Icon v-if="fieldOnSide(f.field)" name="heroicons:check-circle" class="h-4 w-4 shrink-0 text-emerald-600" />
                  <Icon v-else name="heroicons:plus" class="h-4 w-4 shrink-0 opacity-40" />
                </button>
              </div>
            </div>

            <p class="cd-h mt-5">Quick layouts</p>
            <p class="cd-hint -mt-1 mb-2">Sets up the front and back with customer fields. Everything stays editable.</p>
            <div class="grid grid-cols-2 gap-2">
              <button
                v-for="q in QUICK_LAYOUTS"
                :key="q.key"
                type="button"
                class="cd-layout"
                :title="`Apply ${q.label} to both sides`"
                @click="applyQuickLayout(q)"
              >
                <span class="flex w-full flex-col gap-1">
                  <CardLayoutThumb :elements="quickLayoutThumbs[q.key].front" :size="cardSize" />
                  <CardLayoutThumb :elements="quickLayoutThumbs[q.key].back" :size="cardSize" />
                </span>
                <span>{{ q.label }}</span>
              </button>
            </div>
          </template>

          <!-- Layers -->
          <template v-else-if="leftTab === 'layers'">
            <div class="mb-2 flex items-center justify-between">
              <p class="cd-h !mb-0">{{ activeSide === 'front' ? 'Front' : 'Back' }} layers · {{ elements.length }}</p>
              <span class="cd-hint !m-0">Top = front</span>
            </div>
            <p v-if="!elements.length" class="cd-empty">No elements on this side yet.</p>
            <ul class="flex flex-col gap-1">
              <li
                v-for="item in layerList"
                :key="item.el.id"
                class="cd-layer"
                :class="{
                  'is-selected': selectedIds.includes(item.el.id),
                  'is-hidden': item.el.hidden,
                  'is-drop': layerDropIndex === item.index,
                }"
                draggable="true"
                @click="onLayerClick($event, item.el)"
                @dblclick="startRename(item.el)"
                @dragstart="layerDragIndex = item.index"
                @dragover.prevent="layerDropIndex = item.index"
                @dragleave="layerDropIndex = null"
                @drop.prevent="onLayerDrop(item.index)"
                @dragend="layerDragIndex = layerDropIndex = null"
              >
                <Icon name="lucide:grip-vertical" class="h-3.5 w-3.5 shrink-0 cursor-grab opacity-40" />
                <Icon :name="elementIcon(item.el)" class="h-4 w-4 shrink-0 opacity-70" />
                <input
                  v-if="renamingId === item.el.id"
                  :ref="(r) => r && r.focus()"
                  v-model="item.el.name"
                  class="cd-layer-input"
                  @click.stop
                  @keydown.enter.stop="renamingId = null"
                  @keydown.esc.stop="renamingId = null"
                  @blur="renamingId = null"
                />
                <span v-else class="flex-1 truncate">{{ elementName(item.el) }}</span>
                <span v-if="item.el.field" class="cd-chip">data</span>
                <button
                  type="button"
                  class="cd-mini"
                  :title="item.el.locked ? 'Unlock' : 'Lock'"
                  @click.stop="item.el.locked = !item.el.locked"
                >
                  <Icon :name="item.el.locked ? 'lucide:lock' : 'lucide:lock-open'" class="h-3.5 w-3.5" :class="{ 'opacity-30': !item.el.locked }" />
                </button>
                <button
                  type="button"
                  class="cd-mini"
                  :title="item.el.hidden ? 'Show' : 'Hide'"
                  @click.stop="item.el.hidden = !item.el.hidden"
                >
                  <Icon :name="item.el.hidden ? 'lucide:eye-off' : 'lucide:eye'" class="h-3.5 w-3.5" />
                </button>
              </li>
            </ul>
            <p v-if="elements.length" class="cd-hint mt-3">
              Drag to reorder · double-click to rename · hidden layers are left out of exports.
            </p>
          </template>

          <!-- Background -->
          <template v-else>
            <p class="cd-h">{{ activeSide === 'front' ? 'Front' : 'Back' }} background image</p>
            <div v-if="activeBgUrl" class="overflow-hidden rounded-lg border border-[var(--admin-border)]">
              <img :src="activeBgUrl" class="aspect-[5/3] w-full object-cover" alt="" />
              <div class="flex gap-1 p-2">
                <button type="button" class="admin-btn admin-btn--outline admin-btn--sm flex-1" @click="bgInput?.click()">
                  Replace
                </button>
                <button type="button" class="admin-btn admin-btn--outline admin-btn--sm admin-btn--icon !text-error-600" title="Remove background" @click="removeBackground">
                  <Icon name="heroicons:trash" class="h-4 w-4" />
                </button>
              </div>
            </div>
            <button
              v-else
              type="button"
              class="cd-drop"
              @click="bgInput?.click()"
            >
              <Icon :name="uploadingBg ? 'heroicons:arrow-path' : 'heroicons:photo'" class="h-6 w-6" :class="{ 'animate-spin': uploadingBg }" />
              <span>{{ uploadingBg ? 'Uploading…' : 'Upload JPG, PNG or WEBP' }}</span>
              <span class="cd-hint !m-0">Covers the full card{{ design.bleed ? ' including bleed' : '' }}</span>
            </button>
            <input ref="bgInput" type="file" accept="image/*" class="hidden" @change="onBgFile" />

            <p class="cd-h mt-5">Background colour</p>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="c in SWATCHES"
                :key="c"
                type="button"
                class="cd-swatch"
                :style="{ background: c }"
                :title="c"
                @click="setBackgroundColor(c)"
              ></button>
              <label class="cd-swatch cd-swatch--custom" title="Custom colour">
                <Icon name="lucide:palette" class="h-3.5 w-3.5" />
                <input type="color" class="sr-only" @change="setBackgroundColor($event.target.value)" />
              </label>
            </div>
            <p class="cd-hint">Adds a locked colour layer at the very back. Remove it from Layers.</p>

            <p class="cd-h mt-5">Card</p>
            <label class="cd-label">Size</label>
            <select v-model="design.card_size" class="cd-input">
              <option v-for="(s, key) in CARD_SIZES" :key="key" :value="key">{{ s.label }}</option>
            </select>
            <label class="mt-2 flex cursor-pointer items-center gap-2 text-[13px] text-[var(--admin-text)]">
              <input v-model="design.bleed" type="checkbox" class="h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
              Add 3 mm bleed for print
            </label>

            <p class="cd-h mt-5">Internal notes</p>
            <textarea
              v-model="design.notes"
              rows="3"
              class="cd-input !h-auto py-2"
              placeholder="Paper, finish, print vendor…"
            ></textarea>
          </template>
        </div>
      </aside>

      <!-- ── Canvas ─────────────────────────────────────────── -->
      <section class="cd-center">
        <!-- canvas bar -->
        <div class="cd-bar">
          <div class="cd-seg" role="tablist" aria-label="Card side">
            <button
              v-for="s in ['front', 'back']"
              :key="s"
              type="button"
              role="tab"
              :aria-selected="activeSide === s"
              :class="{ 'is-active': activeSide === s }"
              @click="switchSide(s)"
            >
              {{ s === 'front' ? 'Front' : 'Back' }}
              <span class="cd-count">{{ design[`${s}_elements`].length }}</span>
            </button>
          </div>
          <span class="hidden text-[12px] text-[var(--admin-text-3)] xl:inline">
            {{ cardSize.w }} × {{ cardSize.h }} mm<template v-if="design.bleed"> + bleed</template>
          </span>

          <div class="ml-auto flex items-center gap-1">
            <button type="button" class="cd-tool" :class="{ 'is-on': showGrid }" title="Grid (Ctrl+')" @click="showGrid = !showGrid">
              <Icon name="lucide:grid-3x3" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-tool" :class="{ 'is-on': snapOn }" title="Smart guides & snapping — hold Ctrl while dragging to bypass" @click="snapOn = !snapOn">
              <Icon name="lucide:magnet" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-tool" :class="{ 'is-on': showSafe }" title="Safe zone (3 mm inside trim)" @click="showSafe = !showSafe">
              <Icon name="lucide:shield-check" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-tool" :class="{ 'is-on': showTags }" title="Customer-data labels" @click="showTags = !showTags">
              <Icon name="lucide:tag" class="h-4 w-4" />
            </button>
            <span class="cd-sep"></span>
            <button type="button" class="cd-tool" title="Zoom out (Ctrl+-)" @click="zoomBy(-1)">
              <Icon name="lucide:zoom-out" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-zoom" title="Fit to screen (Ctrl+0)" @click="autoFit = true; fitZoom()">
              {{ Math.round((zoom / BASE_ZOOM) * 100) }}%
            </button>
            <button type="button" class="cd-tool" title="Zoom in (Ctrl+=)" @click="zoomBy(1)">
              <Icon name="lucide:zoom-in" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-tool" :class="{ 'is-on': autoFit }" title="Fit to screen" @click="autoFit = true; fitZoom()">
              <Icon name="lucide:maximize" class="h-4 w-4" />
            </button>
          </div>
        </div>

        <!-- context bar -->
        <div class="cd-bar cd-bar--context" @mousedown="onToolbarMouseDown">
          <template v-if="selection.length">
            <!-- text formatting -->
            <template v-if="textSelected">
              <select
                :value="textSelected.fontFamily || 'helvetica'"
                class="cd-input cd-input--sm w-[8rem] shrink-0"
                title="Font"
                @change="setTextProp('fontFamily', $event.target.value)"
              >
                <option v-for="f in CARD_FONTS" :key="f.value" :value="f.value">{{ f.label }}</option>
              </select>
              <div class="cd-stepper" title="Font size (pt)">
                <button type="button" @click="setTextProp('fontSize', Math.max(4, round((textSelected.fontSize || 10) - 0.5)))">−</button>
                <input
                  :value="textSelected.fontSize"
                  type="number"
                  min="4"
                  max="96"
                  step="0.5"
                  @change="setTextProp('fontSize', clamp(+$event.target.value || 10, 4, 96))"
                />
                <button type="button" @click="setTextProp('fontSize', Math.min(96, round((textSelected.fontSize || 10) + 0.5)))">+</button>
              </div>
              <span class="cd-sep"></span>
              <button type="button" class="cd-tool" :class="{ 'is-on': fmtState.bold }" title="Bold (Ctrl+B)" @click="toggleFormat('bold')">
                <Icon name="lucide:bold" class="h-4 w-4" />
              </button>
              <button type="button" class="cd-tool" :class="{ 'is-on': fmtState.italic }" title="Italic (Ctrl+I)" @click="toggleFormat('italic')">
                <Icon name="lucide:italic" class="h-4 w-4" />
              </button>
              <button type="button" class="cd-tool" :class="{ 'is-on': fmtState.underline }" title="Underline (Ctrl+U)" @click="toggleFormat('underline')">
                <Icon name="lucide:underline" class="h-4 w-4" />
              </button>
              <button type="button" class="cd-tool" :class="{ 'is-on': fmtState.strike }" title="Strikethrough" @click="toggleFormat('strike')">
                <Icon name="lucide:strikethrough" class="h-4 w-4" />
              </button>
              <label class="cd-tool cd-color" title="Text colour">
                <Icon name="lucide:baseline" class="h-4 w-4" />
                <span class="cd-color-bar" :style="{ background: fmtState.color || textSelected.color }"></span>
                <input
                  type="color"
                  :value="fmtState.color || textSelected.color || '#1c1a15'"
                  class="sr-only"
                  data-keep-edit
                  @input="applyColor($event.target.value)"
                />
              </label>
              <button type="button" class="cd-tool" :class="{ 'is-on': textSelected.uppercase }" title="UPPERCASE" @click="setTextProp('uppercase', !textSelected.uppercase)">
                <Icon name="lucide:case-upper" class="h-4 w-4" />
              </button>
              <span class="cd-sep"></span>
              <button
                v-for="a in TEXT_ALIGNS"
                :key="a.value"
                type="button"
                class="cd-tool"
                :class="{ 'is-on': (textSelected.align || 'left') === a.value }"
                :title="a.title"
                @click="setTextProp('align', a.value)"
              >
                <Icon :name="a.icon" class="h-4 w-4" />
              </button>
              <span class="cd-sep"></span>
            </template>

            <!-- alignment (text keeps these in the inspector to save room) -->
            <button
              v-for="a in textSelected ? [] : ALIGN_TOOLS"
              :key="a.mode"
              type="button"
              class="cd-tool"
              :title="`${a.title} (${a.key})`"
              @click="alignSelection(a.mode)"
            >
              <Icon :name="a.icon" class="h-4 w-4" />
            </button>
            <template v-if="!textSelected">
              <span class="cd-sep"></span>
              <button type="button" class="cd-tool" title="Bring to front (Ctrl+Shift+])" @click="reorder('front')">
                <Icon name="lucide:bring-to-front" class="h-4 w-4" />
              </button>
              <button type="button" class="cd-tool" title="Send to back (Ctrl+Shift+[)" @click="reorder('back')">
                <Icon name="lucide:send-to-back" class="h-4 w-4" />
              </button>
              <span class="cd-sep"></span>
            </template>
            <button type="button" class="cd-tool" title="Duplicate (Ctrl+D)" @click="duplicateSelection">
              <Icon name="lucide:copy" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-tool" :title="allLocked ? 'Unlock (Ctrl+Shift+L)' : 'Lock (Ctrl+Shift+L)'" @click="toggleLock">
              <Icon :name="allLocked ? 'lucide:lock' : 'lucide:lock-open'" class="h-4 w-4" />
            </button>
            <button type="button" class="cd-tool !text-error-600" title="Delete (Del)" @click="deleteSelection">
              <Icon name="lucide:trash-2" class="h-4 w-4" />
            </button>
          </template>
          <p v-else class="text-[12.5px] text-[var(--admin-text-3)]">
            <Icon name="lucide:mouse-pointer-click" class="mr-1 inline h-3.5 w-3.5 align-[-2px]" />
            Click an element to select · Shift-click or drag on empty space to select several · double-click text to type
          </p>
        </div>

        <!-- stage -->
        <div
          ref="stageEl"
          class="cd-stage"
          :class="{ 'is-dropping': stageDropping, 'is-fit': pageFitsStage }"
          @pointerdown="onStagePointerDown"
          @wheel="onStageWheel"
          @dragover.prevent="stageDropping = true"
          @dragleave.self="stageDropping = false"
          @drop.prevent="onCanvasDrop"
        >
          <div
            ref="pageEl"
            class="cd-page"
            :style="{ width: pageW * zoom + 'px', height: pageH * zoom + 'px' }"
            @pointermove="onPagePointerMove"
            @pointerleave="pointerMm = null"
          >
            <!-- clipped artwork: what prints -->
            <div class="cd-clip">
            <img v-if="activeBgUrl" :src="activeBgUrl" class="cd-bg" alt="" draggable="false" />

            <!-- trim area: elements are positioned relative to it -->
            <div class="cd-trim" :style="trimStyle">
              <div
                v-for="el in elements"
                v-show="!el.hidden"
                :key="el.id"
                class="cd-el"
                :class="{ 'is-locked': el.locked, 'is-editing': editingId === el.id }"
                :style="elementStyle(el)"
                @pointerdown="onElPointerDown($event, el)"
                @dblclick.stop="onElDblClick(el)"
                @contextmenu.prevent.stop="openMenu($event, el)"
              >
                <template v-if="el.type === 'text'">
                  <div
                    v-if="editingId === el.id"
                    :ref="setEditorRef"
                    class="cd-editor"
                    :style="[textBoxCss(el, mmToPx), { overflow: 'visible' }]"
                    contenteditable="true"
                    spellcheck="false"
                    @input="onEditorInput(el)"
                    @keydown="onEditorKeyDown"
                    @blur="onEditorBlur"
                    @paste="onEditorPaste"
                  ></div>
                  <div v-else class="h-full w-full" :style="textBoxCss(el, mmToPx)">
                    <div v-if="el.html && !el.field" v-html="richHtml(el)"></div>
                    <div v-else>{{ el.text }}</div>
                  </div>
                </template>
                <template v-else-if="el.type === 'image'">
                  <img
                    v-if="el.src || el.field === 'logo'"
                    :src="el.src || SAMPLE_LOGO_URL"
                    class="pointer-events-none h-full w-full select-none"
                    draggable="false"
                    :style="{ objectFit: el.fit === 'fill' ? 'fill' : el.fit, opacity: el.opacity ?? 1, borderRadius: (el.radius || 0) * zoom + 'px' }"
                  />
                  <div v-else class="cd-placeholder" :class="{ 'is-logo': el.field === 'logo' }">
                    <Icon :name="el.field === 'logo' ? 'heroicons:building-office' : 'heroicons:photo'" class="h-1/3 max-h-6 w-1/3 max-w-6" />
                    <span v-if="el.w * zoom > 60">{{ el.field === 'logo' ? 'LOGO' : 'IMAGE' }}</span>
                  </div>
                </template>
                <img v-else-if="el.type === 'qr'" :src="qrUrl(el)" class="pointer-events-none h-full w-full select-none" draggable="false" alt="QR" />
                <div v-else-if="el.type === 'rect'" class="h-full w-full" :style="rectStyle(el)"></div>
              </div>
            </div>
            </div>

            <!-- overlays: grid, bleed/trim, safe zone -->
            <div v-if="showGrid" class="cd-grid" :style="gridStyle"></div>
            <div v-if="design.bleed" class="cd-trimline" :style="trimStyle" title="Trim line"></div>
            <div v-if="showSafe" class="cd-safe" :style="safeStyle"></div>

            <!-- editor overlay: not clipped, never printed -->
            <div class="cd-trim cd-overlay" :style="trimStyle">
              <template v-for="el in elements" :key="'t' + el.id">
                <span v-if="el.field && !el.hidden && editingId !== el.id && (showTags || selectedIds.includes(el.id))" class="cd-field-tag" :style="{ left: aabb(el).x * zoom + 'px', top: aabb(el).y * zoom - 15 + 'px' }">{{ fieldLabel(el.field) }}</span>
              </template>

              <!-- smart guides -->
              <div v-for="(g, i) in guides" :key="'g' + i" class="cd-guide" :class="g.axis === 'x' ? 'is-v' : 'is-h'" :style="guideStyle(g)"></div>

              <!-- marquee -->
              <div v-if="marquee" class="cd-marquee" :style="marqueeStyle"></div>

              <!-- selection overlay -->
              <template v-if="!editingId">
                <div
                  v-for="el in selection"
                  :key="'s' + el.id"
                  class="cd-sel"
                  :class="{ 'is-locked': el.locked }"
                  :style="elementStyle(el)"
                >
                  <template v-if="selection.length === 1 && !el.locked">
                    <span
                      v-for="h in visibleHandles(el)"
                      :key="h.key"
                      class="cd-handle"
                      :class="`cd-handle--${h.key}`"
                      :style="{ cursor: handleCursor(h, el) }"
                      @pointerdown.stop="beginResize($event, el, h)"
                    ></span>
                    <span class="cd-rotate" title="Rotate (Shift snaps to 15°)" @pointerdown.stop="beginRotate($event, el)">
                      <Icon name="lucide:rotate-cw" class="h-3 w-3" />
                    </span>
                  </template>
                </div>
                <div v-if="selection.length > 1" class="cd-group" :style="boxPx(selectionBounds)"></div>
                <div v-if="liveLabel" class="cd-live" :style="liveLabelStyle">{{ liveLabel }}</div>
              </template>
            </div>
          </div>
        </div>

        <!-- status bar -->
        <footer class="cd-status">
          <!-- Always rendered (visibility only) so showing the read-out never changes the bar height. -->
          <span class="cd-status-xy" :style="{ visibility: pointerMm ? 'visible' : 'hidden' }">x {{ pointerMm?.x ?? 0 }} · y {{ pointerMm?.y ?? 0 }} mm</span>
          <span v-if="selection.length === 1">
            {{ elementName(selection[0]) }} — {{ round(selection[0].w) }} × {{ round(selection[0].h) }} mm
          </span>
          <span v-else-if="selection.length > 1">{{ selection.length }} elements selected</span>
          <span class="ml-auto hidden md:inline">Arrows nudge 0.5 mm · Shift+arrows 5 mm · Alt+arrows 0.1 mm</span>
        </footer>
      </section>

      <!-- ── Inspector ──────────────────────────────────────── -->
      <aside class="cd-panel">
        <div class="cd-scroll">
          <template v-if="!selection.length">
            <div class="cd-empty-state">
              <Icon name="lucide:mouse-pointer-2" class="h-7 w-7" />
              <p class="font-semibold text-[var(--admin-text)]">Nothing selected</p>
              <p>Pick an element on the card or in Layers to edit it.</p>
            </div>
            <p class="cd-h mt-5">This side</p>
            <div class="grid grid-cols-2 gap-2 text-[12.5px]">
              <div class="cd-stat"><b>{{ elements.length }}</b> elements</div>
              <div class="cd-stat"><b>{{ elements.filter((e) => e.field).length }}</b> data fields</div>
            </div>
            <button
              v-if="otherSideElements.length"
              type="button"
              class="admin-btn admin-btn--outline admin-btn--sm mt-3 w-full"
              @click="copyAllFromOtherSide"
            >
              <Icon name="lucide:arrow-left-right" class="h-4 w-4" />
              Copy {{ otherSideElements.length }} elements from {{ otherSide }}
            </button>
            <button type="button" class="admin-btn admin-btn--outline admin-btn--sm mt-2 w-full" @click="selectAll">
              <Icon name="lucide:scan" class="h-4 w-4" />
              Select all (Ctrl+A)
            </button>
          </template>

          <template v-else>
            <!-- header -->
            <div class="mb-3 flex items-center gap-2">
              <Icon :name="selection.length === 1 ? elementIcon(selection[0]) : 'lucide:layers'" class="h-4 w-4 text-[var(--admin-brass-deep)]" />
              <p class="flex-1 truncate text-[13px] font-semibold text-[var(--admin-text)]">
                {{ selection.length === 1 ? elementName(selection[0]) : `${selection.length} elements` }}
              </p>
              <span v-if="selected?.locked" class="cd-chip">locked</span>
            </div>

            <!-- arrange -->
            <p class="cd-h">Align</p>
            <div class="mb-2 flex items-center gap-1 text-[12px]">
              <span class="text-[var(--admin-text-3)]">to</span>
              <div class="cd-seg cd-seg--xs">
                <button type="button" :class="{ 'is-active': alignTarget === 'card' }" @click="alignTarget = 'card'">Card</button>
                <button type="button" :class="{ 'is-active': alignTarget === 'safe' }" @click="alignTarget = 'safe'">Safe zone</button>
                <button type="button" :class="{ 'is-active': alignTarget === 'selection' }" :disabled="selection.length < 2" @click="alignTarget = 'selection'">Selection</button>
              </div>
            </div>
            <div class="cd-align-grid">
              <button v-for="a in ALIGN_TOOLS" :key="a.mode" type="button" :title="`${a.title} (${a.key})`" @click="alignSelection(a.mode)">
                <Icon :name="a.icon" class="h-4 w-4" />
              </button>
            </div>
            <div class="mt-1.5 grid grid-cols-2 gap-1.5">
              <button type="button" class="cd-btn" :disabled="selection.length < 3" title="Equal horizontal gaps (3+ elements)" @click="distribute('x')">
                <Icon name="lucide:align-horizontal-distribute-center" class="h-4 w-4" /> Distribute H
              </button>
              <button type="button" class="cd-btn" :disabled="selection.length < 3" title="Equal vertical gaps (3+ elements)" @click="distribute('y')">
                <Icon name="lucide:align-vertical-distribute-center" class="h-4 w-4" /> Distribute V
              </button>
            </div>

            <p class="cd-h mt-4">Arrange</p>
            <div class="grid grid-cols-4 gap-1.5">
              <button type="button" class="cd-btn cd-btn--icon" title="Bring to front (Ctrl+Shift+])" @click="reorder('front')"><Icon name="lucide:chevrons-up" class="h-4 w-4" /></button>
              <button type="button" class="cd-btn cd-btn--icon" title="Bring forward (Ctrl+])" @click="reorder('forward')"><Icon name="lucide:chevron-up" class="h-4 w-4" /></button>
              <button type="button" class="cd-btn cd-btn--icon" title="Send backward (Ctrl+[)" @click="reorder('backward')"><Icon name="lucide:chevron-down" class="h-4 w-4" /></button>
              <button type="button" class="cd-btn cd-btn--icon" title="Send to back (Ctrl+Shift+[)" @click="reorder('back')"><Icon name="lucide:chevrons-down" class="h-4 w-4" /></button>
            </div>
            <div class="mt-1.5 grid grid-cols-2 gap-1.5">
              <button type="button" class="cd-btn" @click="copySelectionToOtherSide">
                <Icon name="lucide:arrow-left-right" class="h-4 w-4" /> To {{ otherSide }}
              </button>
              <button type="button" class="cd-btn" @click="duplicateSelection">
                <Icon name="lucide:copy" class="h-4 w-4" /> Duplicate
              </button>
            </div>

            <!-- single element -->
            <template v-if="selected">
              <p class="cd-h mt-4">Position & size <span class="font-normal normal-case tracking-normal">(mm)</span></p>
              <div class="grid grid-cols-2 gap-2">
                <label class="cd-num"><span>X</span><input :value="selected.x" type="number" step="0.5" @change="setGeom('x', $event)" /></label>
                <label class="cd-num"><span>Y</span><input :value="selected.y" type="number" step="0.5" @change="setGeom('y', $event)" /></label>
                <label class="cd-num"><span>W</span><input :value="selected.w" type="number" step="0.5" min="0.2" @change="setGeom('w', $event)" /></label>
                <label class="cd-num"><span>H</span><input :value="selected.h" type="number" step="0.5" min="0.2" @change="setGeom('h', $event)" /></label>
              </div>
              <div class="mt-2 flex items-center gap-2">
                <button
                  type="button"
                  class="cd-btn flex-1"
                  :class="{ 'is-on': selected.lockRatio }"
                  title="Keep proportions when resizing"
                  @click="selected.lockRatio = !selected.lockRatio"
                >
                  <Icon :name="selected.lockRatio ? 'lucide:link' : 'lucide:unlink'" class="h-4 w-4" />
                  {{ selected.lockRatio ? 'Ratio locked' : 'Free ratio' }}
                </button>
                <button v-if="selected.type === 'text'" type="button" class="cd-btn flex-1" title="Shrink or grow the box to fit its text" @click="fitHeightToText(selected)">
                  <Icon name="lucide:fold-vertical" class="h-4 w-4" /> Fit to text
                </button>
              </div>

              <div class="mt-3">
                <div class="flex items-center justify-between">
                  <label class="cd-label !mb-0">Rotation</label>
                  <div class="flex items-center gap-1">
                    <input :value="selected.rotation || 0" type="number" class="cd-input cd-input--sm w-16 text-right" @change="selected.rotation = clamp(+$event.target.value || 0, -180, 180)" />
                    <span class="text-[12px] text-[var(--admin-text-3)]">°</span>
                    <button type="button" class="cd-mini" title="Reset rotation" @click="selected.rotation = 0"><Icon name="lucide:rotate-ccw" class="h-3.5 w-3.5" /></button>
                  </div>
                </div>
                <input v-model.number="selected.rotation" type="range" min="-180" max="180" step="1" class="admin-range mt-1 w-full" />
              </div>
              <div v-if="selected.type !== 'qr'" class="mt-2">
                <div class="flex items-center justify-between">
                  <label class="cd-label !mb-0">Opacity</label>
                  <span class="text-[12px] text-[var(--admin-text-3)]">{{ Math.round((selected.opacity ?? 1) * 100) }}%</span>
                </div>
                <input :value="selected.opacity ?? 1" type="range" min="0.05" max="1" step="0.05" class="admin-range mt-1 w-full" @input="selected.opacity = +$event.target.value" />
              </div>

              <!-- text -->
              <template v-if="selected.type === 'text'">
                <p class="cd-h mt-4">Text</p>
                <label class="cd-label">Data field</label>
                <select :value="selected.field || ''" class="cd-input" @change="setElementField(selected, $event.target.value)">
                  <option v-for="f in TEXT_FIELDS" :key="f.value" :value="f.value">{{ f.label }}</option>
                </select>
                <p class="cd-hint">
                  {{ selected.field
                    ? "Filled with the customer's own details. Styles apply to the whole field."
                    : 'Fixed text, printed the same on every card. Double-click it on the card to style words individually.' }}
                </p>
                <label class="cd-label mt-2">{{ selected.field ? 'Sample text (designer only)' : 'Content' }}</label>
                <textarea
                  :value="selected.text"
                  rows="2"
                  class="cd-input !h-auto py-2"
                  @input="setPlainText(selected, $event.target.value)"
                ></textarea>
                <p v-if="selected.html && !selected.field" class="cd-hint flex items-center gap-1">
                  <Icon name="lucide:sparkles" class="h-3 w-3" /> Has word-level styling.
                  <button type="button" class="underline" @click="clearInlineStyles(selected)">Clear</button>
                </p>

                <div class="mt-2 grid grid-cols-2 gap-2">
                  <div>
                    <label class="cd-label">Vertical</label>
                    <div class="cd-seg cd-seg--xs w-full">
                      <button v-for="v in VALIGNS" :key="v.value" type="button" class="flex-1" :class="{ 'is-active': (selected.valign || 'top') === v.value }" :title="v.title" @click="selected.valign = v.value">
                        <Icon :name="v.icon" class="mx-auto h-3.5 w-3.5" />
                      </button>
                    </div>
                  </div>
                  <div>
                    <label class="cd-label">Line height</label>
                    <input v-model.number="selected.lineHeight" type="number" min="0.6" max="3" step="0.05" class="cd-input cd-input--sm w-full" />
                  </div>
                </div>
                <div class="mt-2">
                  <div class="flex items-center justify-between">
                    <label class="cd-label !mb-0">Letter spacing</label>
                    <span class="text-[12px] text-[var(--admin-text-3)]">{{ Math.round((selected.letterSpacing || 0) * 1000) }}</span>
                  </div>
                  <input v-model.number="selected.letterSpacing" type="range" min="-0.1" max="0.6" step="0.01" class="admin-range mt-1 w-full" />
                </div>
              </template>

              <!-- image -->
              <template v-else-if="selected.type === 'image'">
                <p class="cd-h mt-4">Image</p>
                <label class="cd-label">Data field</label>
                <select :value="selected.field || ''" class="cd-input" @change="setElementField(selected, $event.target.value)">
                  <option v-for="f in IMAGE_FIELDS" :key="f.value" :value="f.value">{{ f.label }}</option>
                </select>
                <button v-if="!selected.field" type="button" class="admin-btn admin-btn--outline admin-btn--sm mt-2 w-full" @click="imgInput?.click()">
                  <Icon :name="uploadingImg ? 'heroicons:arrow-path' : 'heroicons:arrow-up-tray'" class="h-4 w-4" :class="{ 'animate-spin': uploadingImg }" />
                  {{ selected.src ? 'Replace image' : 'Upload image' }}
                </button>
                <label class="cd-label mt-2">Fit</label>
                <div class="cd-seg cd-seg--xs w-full">
                  <button v-for="f in ['contain', 'cover', 'fill']" :key="f" type="button" class="flex-1 capitalize" :class="{ 'is-active': (selected.fit || 'contain') === f }" @click="selected.fit = f">{{ f }}</button>
                </div>
                <label class="cd-label mt-2">Corner radius (mm)</label>
                <input v-model.number="selected.radius" type="number" min="0" step="0.5" class="cd-input cd-input--sm w-full" />
              </template>

              <!-- qr -->
              <template v-else-if="selected.type === 'qr'">
                <p class="cd-h mt-4">QR code</p>
                <label class="cd-label">Opens</label>
                <div class="cd-seg cd-seg--xs w-full">
                  <button type="button" class="flex-1" :class="{ 'is-active': selected.field === PROFILE_QR_FIELD }" @click="setQrDestination(selected, 'profile')">Customer's profile</button>
                  <button type="button" class="flex-1" :class="{ 'is-active': selected.field !== PROFILE_QR_FIELD }" @click="setQrDestination(selected, 'fixed')">Fixed link</button>
                </div>
                <p v-if="selected.field === PROFILE_QR_FIELD" class="cd-hint">
                  Each printed card gets a QR for that customer's own public profile. Shown here with a sample link.
                </p>
                <template v-else>
                  <label class="cd-label mt-2">Link or text</label>
                  <input v-model="selected.value" type="text" class="cd-input" placeholder="https://…" />
                  <p class="cd-hint">The same link is printed on every card that uses this template.</p>
                </template>
                <div class="mt-2 grid grid-cols-2 gap-2">
                  <label class="cd-colorfield"><span>Code</span><input v-model="selected.qrColor" type="color" /></label>
                  <label class="cd-colorfield"><span>Back</span><input v-model="selected.qrBg" type="color" /></label>
                </div>
              </template>

              <!-- shape -->
              <template v-else-if="selected.type === 'rect'">
                <p class="cd-h mt-4">{{ selected.shape === 'line' ? 'Line' : selected.shape === 'circle' ? 'Circle' : 'Shape' }}</p>
                <label class="cd-label">Fill</label>
                <div class="flex flex-wrap items-center gap-1.5">
                  <button v-for="c in SWATCHES" :key="c" type="button" class="cd-swatch" :class="{ 'is-on': selected.fill === c }" :style="{ background: c }" :title="c" @click="selected.fill = c"></button>
                  <label class="cd-swatch cd-swatch--custom" title="Custom colour">
                    <Icon name="lucide:palette" class="h-3.5 w-3.5" />
                    <input v-model="selected.fill" type="color" class="sr-only" />
                  </label>
                </div>
                <div v-if="selected.shape !== 'line'" class="mt-2 grid grid-cols-2 gap-2">
                  <div v-if="selected.shape !== 'circle'">
                    <label class="cd-label">Radius (mm)</label>
                    <input v-model.number="selected.borderRadius" type="number" min="0" step="0.5" class="cd-input cd-input--sm w-full" />
                  </div>
                  <div>
                    <label class="cd-label">Border (mm)</label>
                    <input v-model.number="selected.borderWidth" type="number" min="0" step="0.1" class="cd-input cd-input--sm w-full" />
                  </div>
                  <label class="cd-colorfield col-span-2"><span>Border colour</span><input v-model="selected.borderColor" type="color" /></label>
                </div>
              </template>
            </template>
          </template>
        </div>
      </aside>
    </div>

    <input ref="imgInput" type="file" accept="image/*" class="hidden" @change="onElementImage" />

    <!-- ── Context menu ───────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="menu" class="cd-menu" :style="{ left: menu.x + 'px', top: menu.y + 'px' }" @pointerdown.stop @contextmenu.prevent>
        <button v-for="item in menuItems" :key="item.label" type="button" :class="{ 'is-danger': item.danger }" :disabled="item.disabled" @click="item.run(); menu = null">
          <Icon :name="item.icon" class="h-4 w-4" />
          <span class="flex-1">{{ item.label }}</span>
          <kbd v-if="item.kbd">{{ item.kbd }}</kbd>
        </button>
      </div>
    </Teleport>

    <!-- ── Library drawer ─────────────────────────────────── -->
    <Teleport to="body">
      <Transition name="admin-fade">
        <div v-if="showLibrary" class="admin-dialog-backdrop !items-stretch !justify-end !p-0" @click.self="showLibrary = false">
          <div class="cd-drawer" role="dialog" aria-modal="true" aria-label="Design library">
            <div class="admin-dialog-head">
              <div>
                <p class="admin-panel-title">Design library</p>
                <p class="admin-panel-subtitle">{{ pagination.total }} saved design{{ pagination.total === 1 ? '' : 's' }}</p>
              </div>
              <button type="button" class="admin-icon-btn" aria-label="Close" @click="showLibrary = false">
                <Icon name="heroicons:x-mark" class="h-5 w-5" />
              </button>
            </div>
            <div class="flex flex-wrap items-end gap-2 border-b border-[var(--admin-border)] px-5 py-3">
              <div class="relative min-w-[12rem] flex-1">
                <Icon name="heroicons:magnifying-glass" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-secondary-400" />
                <input v-model="filters.search" type="text" class="cd-input !pl-9" placeholder="Search by name or notes…" maxlength="150" @input="onSearchInput" />
              </div>
              <select v-model="filters.status" class="cd-input w-auto" @change="applyFilters">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
              <select v-model="filters.sort_by" class="cd-input w-auto" @change="applyFilters">
                <option value="updated_at">Last updated</option>
                <option value="created_at">Date created</option>
                <option value="name">Name</option>
              </select>
              <button type="button" class="cd-tool" :title="`Sort ${filters.sort_order === 'asc' ? 'ascending' : 'descending'}`" @click="toggleSortOrder">
                <Icon :name="filters.sort_order === 'asc' ? 'heroicons:arrow-small-up' : 'heroicons:arrow-small-down'" class="h-4 w-4" />
              </button>
              <button v-if="hasActiveFilters" type="button" class="cd-tool" title="Clear filters" @click="clearFilters">
                <Icon name="heroicons:x-mark" class="h-4 w-4" />
              </button>
            </div>
            <div class="flex-1 overflow-y-auto px-5 py-4">
              <AdminLoadingState v-if="loadingDesigns" variant="table" :rows="5" :columns="3" />
              <AdminEmptyState
                v-else-if="!designs.length"
                icon="heroicons:document-duplicate"
                :title="hasActiveFilters ? 'No matching designs' : 'No saved designs yet'"
                :description="hasActiveFilters ? 'Try adjusting the search or filters.' : 'Designs you save will appear here.'"
              />
              <ul v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <li v-for="d in designs" :key="d.id" class="cd-libcard" :class="{ 'is-current': design.id === d.id }">
                  <button type="button" class="cd-libthumb" @click="openDesign(d.id)">
                    <img v-if="d.background_front_url" :src="d.background_front_url" loading="lazy" alt="" />
                    <Icon v-else name="heroicons:photo" class="h-6 w-6 text-secondary-300" />
                    <span v-if="design.id === d.id" class="cd-chip absolute left-2 top-2 !bg-[var(--admin-brass)] !text-white">Editing</span>
                    <span v-if="d.template" class="cd-chip absolute right-2 top-2 inline-flex items-center gap-1 !bg-white/90" :title="`Drives template “${d.template.name}”`">
                      <Icon name="lucide:link" class="h-3 w-3" /> {{ d.template.name }}
                    </span>
                  </button>
                  <div class="flex items-start gap-2 p-3">
                    <div class="min-w-0 flex-1">
                      <p class="truncate text-[13.5px] font-semibold text-[var(--admin-text)]">{{ d.name }}</p>
                      <p class="truncate text-[12px] text-[var(--admin-text-3)]">
                        {{ sizeLabel(d.card_size) }} · {{ d.front_elements?.length || 0 }}F / {{ d.back_elements?.length || 0 }}B · {{ formatDate(d.updated_at) }}
                      </p>
                    </div>
                    <button type="button" class="admin-icon-btn !text-error-500" title="Delete design" @click="deleteDesign(d)">
                      <Icon name="heroicons:trash" class="h-4 w-4" />
                    </button>
                  </div>
                </li>
              </ul>
            </div>
            <div v-if="!loadingDesigns && designs.length" class="border-t border-[var(--admin-border)] px-5 py-2">
              <AdminPagination
                :current-page="pagination.current_page"
                :last-page="pagination.last_page"
                :per-page="pagination.per_page"
                :total="pagination.total"
                item-label="designs"
                @page-change="changePage"
                @per-page-change="changePerPage"
              />
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- ── Shortcuts dialog ───────────────────────────────── -->
    <Teleport to="body">
      <Transition name="admin-fade">
        <div v-if="showShortcuts" class="admin-dialog-backdrop" @click.self="showShortcuts = false">
          <div class="admin-dialog" role="dialog" aria-modal="true" aria-label="Keyboard shortcuts" style="width: min(46rem, 100%); margin-top: 6vh; max-height: 86vh">
            <div class="admin-dialog-head">
              <p class="admin-panel-title">Keyboard shortcuts</p>
              <button type="button" class="admin-icon-btn" aria-label="Close" @click="showShortcuts = false">
                <Icon name="heroicons:x-mark" class="h-5 w-5" />
              </button>
            </div>
            <div class="admin-panel-body grid grid-cols-1 gap-x-8 gap-y-5 overflow-y-auto sm:grid-cols-2">
              <div v-for="group in SHORTCUTS" :key="group.title">
                <p class="cd-h">{{ group.title }}</p>
                <dl class="space-y-1.5">
                  <div v-for="s in group.items" :key="s[1]" class="flex items-center justify-between gap-3 text-[13px]">
                    <dt class="text-[var(--admin-text-2)]">{{ s[1] }}</dt>
                    <dd class="flex shrink-0 gap-1"><kbd v-for="k in s[0].split(' ')" :key="k" class="cd-kbd">{{ k }}</kbd></dd>
                  </div>
                </dl>
              </div>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- ── Save as Template dialog ────────────────────────── -->
    <Teleport to="body">
      <Transition name="admin-fade">
        <div v-if="showTemplateModal" class="admin-dialog-backdrop" @click.self="closeTemplateModal">
          <div class="admin-dialog flex flex-col" role="dialog" aria-modal="true" aria-label="Save as template" style="width: min(38rem, 100%); margin-top: 6vh; max-height: 90vh">
            <div class="admin-dialog-head">
              <div class="flex items-center gap-3">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-accent-100 text-accent-700">
                  <Icon name="heroicons:rectangle-stack" class="h-5 w-5" />
                </span>
                <div>
                  <p class="admin-panel-title">{{ design.template ? 'Linked template' : 'Publish as template' }}</p>
                  <p class="admin-panel-subtitle">
                    {{ design.template ? 'This design drives a card template customers can pick.' : 'Link this design to a card template. Saving the design keeps it up to date.' }}
                  </p>
                </div>
              </div>
              <button type="button" class="admin-icon-btn" aria-label="Close" @click="closeTemplateModal">
                <Icon name="heroicons:x-mark" class="h-5 w-5" />
              </button>
            </div>

            <!-- Already linked -->
            <div v-if="design.template" class="admin-panel-body space-y-4">
              <div class="flex items-center gap-3 rounded-lg border border-[var(--admin-border)] p-3">
                <Icon name="lucide:link" class="h-5 w-5 shrink-0 text-[var(--admin-brass-deep)]" />
                <div class="min-w-0 flex-1">
                  <p class="truncate text-[14px] font-semibold text-[var(--admin-text)]">{{ design.template.name }}</p>
                  <p class="text-[12px] text-[var(--admin-text-3)]">Template #{{ design.template.id }}</p>
                </div>
                <NuxtLink to="/AdminManagement/card-templates" class="admin-btn admin-btn--ghost admin-btn--sm">View templates</NuxtLink>
              </div>
              <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-[var(--admin-border)] p-3">
                <input v-model="autoSync" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" />
                <span>
                  <span class="block text-[13.5px] font-semibold text-[var(--admin-text)]">Update the template every time I save</span>
                  <span class="block text-[12px] text-[var(--admin-text-3)]">
                    New customers see the change straight away. Cards already ordered keep the design captured at purchase.
                  </span>
                </span>
              </label>
              <div class="flex flex-wrap justify-between gap-2 pt-1">
                <button type="button" class="admin-btn admin-btn--ghost !text-error-600" :disabled="syncingTemplate" @click="unlinkTemplate">
                  <Icon name="lucide:unlink" class="h-4 w-4" />
                  Unlink
                </button>
                <button type="button" class="admin-btn admin-btn--primary" :disabled="syncingTemplate || saving" @click="saveAndSyncNow">
                  <Icon :name="syncingTemplate ? 'heroicons:arrow-path' : 'lucide:refresh-cw'" class="h-4 w-4" :class="{ 'animate-spin': syncingTemplate }" />
                  {{ syncingTemplate ? 'Updating…' : 'Update template now' }}
                </button>
              </div>
            </div>

            <form v-else class="flex min-h-0 flex-1 flex-col" @submit.prevent="promoteToTemplate">
              <div class="admin-panel-body flex-1 space-y-6 overflow-y-auto">
                <div class="cd-seg w-full">
                  <button type="button" class="flex-1 justify-center" :class="{ 'is-active': templateForm.mode === 'new' }" @click="templateForm.mode = 'new'">New template</button>
                  <button type="button" class="flex-1 justify-center" :class="{ 'is-active': templateForm.mode === 'existing' }" @click="templateForm.mode = 'existing'">Replace an existing one</button>
                </div>

                <div v-if="templateForm.mode === 'existing'">
                  <label class="admin-label">Template <span class="text-error-600">*</span></label>
                  <select v-model="templateForm.existingId" class="admin-field">
                    <option value="" disabled>Choose a template…</option>
                    <option v-for="t in templateOptions" :key="t.id" :value="t.id">
                      {{ t.name }}{{ t.card_design_id && t.card_design_id !== design.id ? ' (linked to another design)' : '' }}
                    </option>
                  </select>
                  <p class="mt-1 text-helper">Its artwork is replaced with this design. Name, plans and visibility stay as they are.</p>
                </div>

                <div v-else class="admin-form-section">
                  <p class="admin-form-section-title">Template details</p>
                  <div class="mt-4 space-y-4">
                    <div>
                      <label class="admin-label">Template name <span class="text-error-600">*</span></label>
                      <input v-model="templateForm.name" type="text" class="admin-field" maxlength="80" placeholder="e.g. Emerald Executive" />
                    </div>
                    <div>
                      <label class="admin-label">Description</label>
                      <textarea v-model="templateForm.description" rows="2" class="admin-field resize-none" maxlength="200" placeholder="Short description about this template"></textarea>
                    </div>
                    <div>
                      <label class="admin-label">Category</label>
                      <select v-model="templateForm.category" class="admin-field">
                        <option value="business">Business</option>
                        <option value="personal">Personal</option>
                        <option value="creative">Creative</option>
                      </select>
                    </div>
                    <div>
                      <label class="admin-label">Available plans <span class="text-error-600">*</span></label>
                      <div class="flex flex-wrap gap-4 rounded-lg border border-secondary-200 bg-secondary-50 p-3">
                        <label v-for="p in templatePlanOptions" :key="p.value" class="flex cursor-pointer items-center gap-2 text-body text-secondary-600">
                          <input v-model="templateForm.planTypes" type="checkbox" class="h-4 w-4 rounded border-secondary-300 text-accent-600 focus:ring-accent-500" :value="p.value" />
                          {{ p.label }}
                        </label>
                      </div>
                    </div>
                  </div>
                </div>
                <div class="flex items-center gap-2 rounded-lg border border-secondary-200 bg-secondary-50 px-3 py-2">
                  <Icon name="heroicons:information-circle" class="h-4 w-4 shrink-0 text-secondary-400" />
                  <span class="text-helper">
                    The design is saved first, then linked. From now on, saving it re-renders the template. Customer-data fields stay live; hidden layers are left out.
                  </span>
                </div>
              </div>
              <div class="admin-dialog-foot">
                <button type="button" class="admin-btn admin-btn--ghost" :disabled="promoting" @click="closeTemplateModal">Cancel</button>
                <button type="submit" class="admin-btn admin-btn--primary" :disabled="promoting">
                  <Icon :name="promoting ? 'heroicons:arrow-path' : 'heroicons:check'" class="h-4 w-4" :class="{ 'animate-spin': promoting }" />
                  {{ promoting ? 'Publishing…' : templateForm.mode === 'existing' ? 'Replace & link' : 'Create & link' }}
                </button>
              </div>
            </form>
          </div>
        </div>
      </Transition>
    </Teleport>

    <AdminConfirmDialog
      v-model="confirmOpen"
      :title="confirmConfig.title"
      :message="confirmConfig.message"
      :confirm-label="confirmConfig.confirmLabel"
      :tone="confirmConfig.tone"
      :loading="confirmBusy"
      @confirm="runConfirm"
    />
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount, toRaw, nextTick } from 'vue';
import { SAMPLE_CARD_DATA, SAMPLE_LOGO_URL, SAMPLE_PROFILE_URL } from '~/utils/cardSampleData';
import {
  PT_TO_MM,
  CARD_FONTS,
  ensureCardFonts,
  loadFontsFor,
  parseRich,
  serializeRich,
  paragraphsToText,
  hasInlineStyle,
  richHtml,
  textBoxCss,
  drawTextOnCanvas,
  textContentHeightMm,
  qrImageUrl,
  qrValueFor,
  PROFILE_QR_FIELD,
} from '~/utils/cardDesign';

definePageMeta({
  layout: 'admin-management',
  middleware: 'admin',
});

const { $api, $toast } = useNuxtApp();

// ── Constants ───────────────────────────────────────────────
const CARD_SIZES = {
  '90x54': { label: '90 × 54 mm (Standard MY/EU)', w: 90, h: 54 },
  '88.9x50.8': { label: '88.9 × 50.8 mm (US)', w: 88.9, h: 50.8 },
};
const BLEED_MM = 3;
const SAFE_MM = 3;
const GRID_MM = 5;
const BASE_ZOOM = 7; // shown as 100%
const TEMPLATE_PX_PER_MM = 12;
const PDF_PX_PER_MM = 24; // ≈ 600 dpi
const CLIP_MARKER = '[nfcgo-card-elements]';

const LEFT_TABS = [
  { key: 'elements', label: 'Elements', icon: 'lucide:shapes' },
  { key: 'layers', label: 'Layers', icon: 'lucide:layers' },
  { key: 'background', label: 'Card', icon: 'lucide:image' },
];

const PALETTE = [
  { type: 'text', label: 'Text', icon: 'lucide:type' },
  { type: 'image', label: 'Image', icon: 'lucide:image' },
  { type: 'qr', label: 'QR code', icon: 'lucide:qr-code' },
  { type: 'rect', label: 'Rectangle', icon: 'lucide:square' },
  { type: 'circle', label: 'Circle', icon: 'lucide:circle' },
  { type: 'line', label: 'Line', icon: 'lucide:minus' },
];

const SWATCHES = ['#ffffff', '#f5f1e8', '#1c1a15', '#171d2b', '#3d496a', '#c2a068', '#0f766e', '#b91c1c', '#2563eb', '#7c3aed'];

const TEXT_ALIGNS = [
  { value: 'left', icon: 'lucide:align-left', title: 'Align text left' },
  { value: 'center', icon: 'lucide:align-center', title: 'Align text centre' },
  { value: 'right', icon: 'lucide:align-right', title: 'Align text right' },
];
const VALIGNS = [
  { value: 'top', icon: 'lucide:align-vertical-justify-start', title: 'Top' },
  { value: 'middle', icon: 'lucide:align-vertical-justify-center', title: 'Middle' },
  { value: 'bottom', icon: 'lucide:align-vertical-justify-end', title: 'Bottom' },
];
const ALIGN_TOOLS = [
  { mode: 'left', icon: 'lucide:align-start-vertical', title: 'Align left', key: 'Alt+A' },
  { mode: 'hcenter', icon: 'lucide:align-center-vertical', title: 'Align centre', key: 'Alt+H' },
  { mode: 'right', icon: 'lucide:align-end-vertical', title: 'Align right', key: 'Alt+D' },
  { mode: 'top', icon: 'lucide:align-start-horizontal', title: 'Align top', key: 'Alt+W' },
  { mode: 'vmiddle', icon: 'lucide:align-center-horizontal', title: 'Align middle', key: 'Alt+V' },
  { mode: 'bottom', icon: 'lucide:align-end-horizontal', title: 'Align bottom', key: 'Alt+S' },
];

const SHORTCUTS = [
  {
    title: 'Edit',
    items: [
      ['Ctrl Z', 'Undo'],
      ['Ctrl Shift Z', 'Redo (also Ctrl+Y)'],
      ['Ctrl C', 'Copy'],
      ['Ctrl X', 'Cut'],
      ['Ctrl V', 'Paste (elements, images or text)'],
      ['Ctrl D', 'Duplicate'],
      ['Del', 'Delete'],
      ['Ctrl A', 'Select all'],
      ['Esc', 'Deselect / stop editing'],
      ['Ctrl S', 'Save design'],
    ],
  },
  {
    title: 'Move & arrange',
    items: [
      ['← ↑ → ↓', 'Nudge 0.5 mm'],
      ['Shift Arrows', 'Nudge 5 mm'],
      ['Alt Arrows', 'Nudge 0.1 mm'],
      ['Ctrl ]', 'Bring forward'],
      ['Ctrl [', 'Send backward'],
      ['Ctrl Shift ]', 'Bring to front'],
      ['Ctrl Shift [', 'Send to back'],
      ['Ctrl Shift L', 'Lock / unlock'],
      ['Ctrl Shift H', 'Hide / show'],
    ],
  },
  {
    title: 'Align',
    items: [
      ['Alt A', 'Left'],
      ['Alt H', 'Centre'],
      ['Alt D', 'Right'],
      ['Alt W', 'Top'],
      ['Alt V', 'Middle'],
      ['Alt S', 'Bottom'],
    ],
  },
  {
    title: 'Text & view',
    items: [
      ['Enter', 'Edit selected text'],
      ['Ctrl B', 'Bold'],
      ['Ctrl I', 'Italic'],
      ['Ctrl U', 'Underline'],
      ['Ctrl =', 'Zoom in (or Ctrl+scroll)'],
      ['Ctrl -', 'Zoom out'],
      ['Ctrl 0', 'Fit to screen'],
      ["Ctrl '", 'Toggle grid'],
      ['Tab', 'Select next element'],
      ['?', 'This list'],
    ],
  },
];

// Customer data an element can be bound to. Bound elements are left out of the
// template image and drawn live from the customer's details (see CardTemplateFace.vue).
const TEXT_FIELDS = [
  { value: '', label: 'None (fixed text)' },
  { value: 'name', label: 'Full name', sample: SAMPLE_CARD_DATA.name },
  { value: 'position', label: 'Job title', sample: SAMPLE_CARD_DATA.position },
  { value: 'company', label: 'Company name', sample: SAMPLE_CARD_DATA.company },
  { value: 'phone', label: 'Phone number', sample: SAMPLE_CARD_DATA.phone },
  { value: 'email', label: 'Email', sample: SAMPLE_CARD_DATA.email },
  { value: 'website', label: 'Website', sample: SAMPLE_CARD_DATA.website },
  { value: 'address', label: 'Address', sample: SAMPLE_CARD_DATA.address },
  // Premium "Back Side Information" from the order form
  { value: 'about', label: 'Company background (Premium)', sample: SAMPLE_CARD_DATA.about },
  { value: 'services', label: 'Services offered (Premium)', sample: SAMPLE_CARD_DATA.services },
  { value: 'linkedin', label: 'LinkedIn (Premium)', sample: SAMPLE_CARD_DATA.linkedin },
  { value: 'twitter', label: 'Twitter/X (Premium)', sample: SAMPLE_CARD_DATA.twitter },
  { value: 'facebook', label: 'Facebook (Premium)', sample: SAMPLE_CARD_DATA.facebook },
  { value: 'instagram', label: 'Instagram (Premium)', sample: SAMPLE_CARD_DATA.instagram },
];
const IMAGE_FIELDS = [
  { value: '', label: 'None (fixed image)' },
  { value: 'logo', label: 'Company logo' },
];
const QR_FIELDS = [{ value: PROFILE_QR_FIELD, label: 'Profile QR code' }];
const fieldLabel = (value) => [...TEXT_FIELDS, ...IMAGE_FIELDS, ...QR_FIELDS].find((f) => f.value === value)?.label || value;

const DATA_PALETTE = [
  { field: 'name', label: 'Full name', icon: 'heroicons:user', w: 45, h: 7, fontSize: 13, fontWeight: 'bold' },
  { field: 'position', label: 'Job title', icon: 'heroicons:briefcase', w: 45, h: 5, fontSize: 8 },
  { field: 'company', label: 'Company name', icon: 'heroicons:building-office', w: 45, h: 5, fontSize: 9, fontWeight: 'bold' },
  { field: 'phone', label: 'Phone number', icon: 'heroicons:phone', w: 40, h: 4.5, fontSize: 7.5 },
  { field: 'email', label: 'Email', icon: 'heroicons:envelope', w: 45, h: 4.5, fontSize: 7.5 },
  { field: 'website', label: 'Website', icon: 'heroicons:globe-alt', w: 40, h: 4.5, fontSize: 7.5 },
  { field: 'address', label: 'Address', icon: 'heroicons:map-pin', w: 50, h: 8, fontSize: 7 },
  { field: 'logo', label: 'Company logo', icon: 'heroicons:photo', image: true },
  // Each printed card gets a QR for that customer's own profile.
  { field: PROFILE_QR_FIELD, label: 'Profile QR code', icon: 'heroicons:qr-code', qr: true },
  // Premium-only: the "Back Side Information" a Premium customer fills in when
  // ordering. Empty on Basic orders, so use them on Premium templates.
  { field: 'about', label: 'Company background', icon: 'heroicons:document-text', w: 60, h: 14, fontSize: 7, premium: true },
  { field: 'services', label: 'Services offered', icon: 'heroicons:list-bullet', w: 60, h: 12, fontSize: 7, premium: true },
  { field: 'linkedin', label: 'LinkedIn', icon: 'mdi:linkedin', w: 45, h: 4.5, fontSize: 7, premium: true },
  { field: 'twitter', label: 'Twitter/X', icon: 'ri:twitter-x-fill', w: 45, h: 4.5, fontSize: 7, premium: true },
  { field: 'facebook', label: 'Facebook', icon: 'mdi:facebook', w: 45, h: 4.5, fontSize: 7, premium: true },
  { field: 'instagram', label: 'Instagram', icon: 'mdi:instagram', w: 45, h: 4.5, fontSize: 7, premium: true },
];
const BASIC_DATA_PALETTE = DATA_PALETTE.filter((f) => !f.premium);
const PREMIUM_DATA_PALETTE = DATA_PALETTE.filter((f) => f.premium);

// Ready card arrangements (front + back) built only from customer-data
// fields and plain shapes, in mm on a 90×54 card (scaled to the chosen size).
// The palette thumbnails are drawn from buildQuickLayout(), the same function
// that applies them, so a thumbnail always matches the result. Every field
// used here is collected on the order page for Basic and Premium alike.
const INK = '#141a2b';
const BRASS = '#c2a068';
const SOFT = '#e9e4d8';
const MUTED = '#6b6557';
const QUICK_LAYOUTS = [
  {
    key: 'classic',
    label: 'Classic Corporate',
    front: [
      ['logo', { x: 68, y: 6, w: 16, h: 16 }],
      ['name', { x: 6, y: 8, w: 58, h: 7 }],
      ['position', { x: 6, y: 15.5, w: 58, h: 5 }],
      ['line', { x: 6, y: 23, w: 16, h: 0.5 }],
      ['phone', { x: 6, y: 33, w: 55, h: 4.5 }],
      ['email', { x: 6, y: 38.5, w: 55, h: 4.5 }],
      ['website', { x: 6, y: 44, w: 55, h: 4.5 }],
    ],
    back: [
      ['logo', { x: 35, y: 10, w: 20, h: 20 }],
      ['company', { x: 10, y: 33, w: 70, h: 6 }, { align: 'center' }],
      ['website', { x: 10, y: 40, w: 70, h: 4.5 }, { align: 'center', color: MUTED }],
    ],
  },
  {
    key: 'minimal',
    label: 'Modern Minimal',
    front: [
      ['name', { x: 8, y: 17, w: 74, h: 8 }, { fontSize: 15 }],
      ['position', { x: 8, y: 25.5, w: 74, h: 5 }, { color: MUTED }],
      ['line', { x: 8, y: 33, w: 10, h: 0.4 }],
      ['email', { x: 8, y: 40, w: 42, h: 4.5 }],
      ['phone', { x: 50, y: 40, w: 32, h: 4.5 }, { align: 'right' }],
    ],
    back: [
      ['profile_url', { x: 33, y: 9, w: 24, h: 24 }],
      ['website', { x: 10, y: 37, w: 70, h: 4.5 }, { align: 'center' }],
    ],
  },
  {
    key: 'executive',
    label: 'Executive',
    front: [
      ['bg', null, { fill: INK }],
      ['line', { x: 6, y: 6, w: 78, h: 0.4 }],
      ['name', { x: 6, y: 13, w: 60, h: 7 }, { color: '#ffffff' }],
      ['position', { x: 6, y: 20.5, w: 60, h: 5 }, { color: BRASS, uppercase: true, letterSpacing: 0.08 }],
      ['phone', { x: 6, y: 37, w: 52, h: 4.5 }, { color: SOFT }],
      ['email', { x: 6, y: 42.5, w: 52, h: 4.5 }, { color: SOFT }],
      ['logo', { x: 70, y: 33, w: 14, h: 14 }],
    ],
    back: [
      ['bg', null, { fill: INK }],
      ['logo', { x: 36, y: 11, w: 18, h: 18 }],
      ['company', { x: 10, y: 33, w: 70, h: 6 }, { align: 'center', color: BRASS }],
      ['line', { x: 39, y: 41, w: 12, h: 0.4 }],
    ],
  },
  {
    key: 'professional',
    label: 'Professional Business',
    front: [
      ['rect', { x: -3, y: -3, w: 33, h: 60 }, { fill: INK, borderRadius: 0, name: 'Side panel' }],
      ['logo', { x: 7, y: 19, w: 16, h: 16 }],
      ['name', { x: 36, y: 8, w: 48, h: 7 }],
      ['position', { x: 36, y: 15.5, w: 48, h: 5 }],
      ['company', { x: 36, y: 21, w: 48, h: 5 }, { color: '#8a6a33' }],
      ['phone', { x: 36, y: 33, w: 48, h: 4.5 }],
      ['email', { x: 36, y: 38.5, w: 48, h: 4.5 }],
      ['website', { x: 36, y: 44, w: 48, h: 4.5 }],
    ],
    back: [
      ['rect', { x: -3, y: -3, w: 96, h: 14 }, { fill: INK, borderRadius: 0, name: 'Top band' }],
      ['company', { x: 8, y: 19, w: 74, h: 6 }, { align: 'center' }],
      ['address', { x: 12, y: 27, w: 66, h: 8 }, { align: 'center', color: MUTED }],
      ['website', { x: 10, y: 40, w: 70, h: 4.5 }, { align: 'center' }],
    ],
  },
  {
    key: 'qr',
    label: 'QR-Focused',
    front: [
      ['name', { x: 6, y: 9, w: 50, h: 7 }],
      ['position', { x: 6, y: 16.5, w: 50, h: 5 }],
      ['company', { x: 6, y: 22, w: 50, h: 5 }],
      ['line', { x: 6, y: 30, w: 12, h: 0.5 }],
      ['email', { x: 6, y: 37, w: 50, h: 4.5 }],
      ['phone', { x: 6, y: 42.5, w: 50, h: 4.5 }],
      ['profile_url', { x: 60, y: 12, w: 26, h: 26 }],
    ],
    back: [
      ['profile_url', { x: 29, y: 5, w: 32, h: 32 }],
      ['website', { x: 10, y: 41, w: 70, h: 4.5 }, { align: 'center' }],
    ],
  },
  {
    key: 'contact',
    label: 'Contact-Focused',
    front: [
      ['name', { x: 6, y: 6, w: 78, h: 7 }],
      ['position', { x: 6, y: 13.5, w: 78, h: 5 }],
      ['circle', { x: 6, y: 25, w: 2.2, h: 2.2 }],
      ['phone', { x: 10, y: 24, w: 74, h: 4.5 }],
      ['circle', { x: 6, y: 31, w: 2.2, h: 2.2 }],
      ['email', { x: 10, y: 30, w: 74, h: 4.5 }],
      ['circle', { x: 6, y: 37, w: 2.2, h: 2.2 }],
      ['website', { x: 10, y: 36, w: 74, h: 4.5 }],
      ['circle', { x: 6, y: 43, w: 2.2, h: 2.2 }],
      ['address', { x: 10, y: 42, w: 74, h: 8 }],
    ],
    back: [
      ['logo', { x: 14, y: 17, w: 20, h: 20 }],
      ['line', { x: 44.75, y: 14, w: 0.5, h: 26 }],
      ['profile_url', { x: 56, y: 15, w: 24, h: 24 }],
    ],
  },
  {
    key: 'creative',
    label: 'Creative Modern',
    front: [
      ['circle', { x: 56, y: -16, w: 46, h: 46 }],
      ['logo', { x: 70, y: 5, w: 12, h: 12 }],
      ['name', { x: 6, y: 28, w: 62, h: 8 }, { fontSize: 15 }],
      ['position', { x: 6, y: 36.5, w: 62, h: 5 }, { color: '#8a6a33' }],
      ['email', { x: 6, y: 45, w: 50, h: 4.5 }],
    ],
    back: [
      ['bg', null, { fill: INK }],
      ['circle', { x: -12, y: 26, w: 40, h: 40 }],
      ['profile_url', { x: 58, y: 9, w: 24, h: 24 }],
      ['website', { x: 36, y: 40, w: 48, h: 4.5 }, { align: 'right', color: '#ffffff' }],
    ],
  },
  {
    key: 'elegant',
    label: 'Premium Elegant',
    front: [
      ['bg', null, { fill: INK }],
      ['rect', { x: 4, y: 4, w: 82, h: 46 }, { fill: 'rgba(0,0,0,0)', borderWidth: 0.3, borderColor: BRASS, borderRadius: 0, name: 'Frame' }],
      ['name', { x: 10, y: 16, w: 70, h: 8 }, { align: 'center', color: BRASS, fontSize: 15, fontFamily: 'playfair' }],
      ['position', { x: 10, y: 24.5, w: 70, h: 5 }, { align: 'center', color: SOFT }],
      ['line', { x: 39, y: 32, w: 12, h: 0.4 }],
      ['phone', { x: 10, y: 37, w: 70, h: 4.5 }, { align: 'center', color: SOFT }],
      ['email', { x: 10, y: 42, w: 70, h: 4.5 }, { align: 'center', color: SOFT }],
    ],
    back: [
      ['bg', null, { fill: INK }],
      ['rect', { x: 4, y: 4, w: 82, h: 46 }, { fill: 'rgba(0,0,0,0)', borderWidth: 0.3, borderColor: BRASS, borderRadius: 0, name: 'Frame' }],
      ['logo', { x: 37, y: 10, w: 16, h: 16 }],
      ['company', { x: 10, y: 29, w: 70, h: 6 }, { align: 'center', color: BRASS }],
      ['website', { x: 10, y: 37, w: 70, h: 4.5 }, { align: 'center', color: SOFT }],
    ],
  },
];

// ── State ───────────────────────────────────────────────────
const activeSide = ref('front');
const selectedIds = ref([]);
const editingId = ref(null);
const renamingId = ref(null);
const leftTab = ref('elements');
const zoom = ref(BASE_ZOOM);
const autoFit = ref(true);
const showGrid = ref(false);
const snapOn = ref(true);
const showSafe = ref(true);
const showTags = ref(true);
const alignTarget = ref('card');
const guides = ref([]);
const marquee = ref(null);
const pointerMm = ref(null);
// Stage content box (inside its padding), kept by the stage ResizeObserver.
const stageSize = ref({ w: 0, h: 0 });
// The whole page is visible without scrolling. Then the stage must not
// scroll: the selection overlay (handles, rotate button, field tags, the
// live x/y label) sits outside the page while dragging near an edge and used
// to make scrollbars pop up — and shift the page — mid-drag.
const pageFitsStage = computed(
  () => !stageSize.value.w || (pageW.value * zoom.value <= stageSize.value.w + 1 && pageH.value * zoom.value <= stageSize.value.h + 1)
);
const liveLabel = ref('');
const menu = ref(null);
const stageDropping = ref(false);
const showShortcuts = ref(false);
const showLibrary = ref(false);
const layerDragIndex = ref(null);
const layerDropIndex = ref(null);

const saving = ref(false);
const exporting = ref(false);
const uploadingBg = ref(false);
const uploadingImg = ref(false);
const loadingDesigns = ref(false);
const designs = ref([]);
const bgInput = ref(null);
const imgInput = ref(null);
const stageEl = ref(null);
const pageEl = ref(null);

const filters = reactive({ search: '', status: '', sort_by: 'updated_at', sort_order: 'desc' });
const pagination = reactive({ current_page: 1, last_page: 1, per_page: 10, total: 0 });
const hasActiveFilters = computed(() => !!(filters.search || filters.status));
let searchTimer = null;

const confirmOpen = ref(false);
const confirmBusy = ref(false);
const confirmConfig = ref({ title: '', message: '', confirmLabel: 'Delete', tone: 'danger' });
let confirmAction = null;
const askConfirm = (config, action) => {
  confirmConfig.value = { confirmLabel: 'Confirm', tone: 'primary', ...config };
  confirmAction = action;
  confirmOpen.value = true;
};
const runConfirm = async () => {
  if (!confirmAction) return;
  confirmBusy.value = true;
  try {
    await confirmAction();
  } finally {
    confirmBusy.value = false;
    confirmOpen.value = false;
    confirmAction = null;
  }
};

const showTemplateModal = ref(false);
const promoting = ref(false);
const templatePlanOptions = [
  { value: 'basic', label: 'Basic' },
  { value: 'premium', label: 'Premium' },
  { value: 'business', label: 'Business' },
];
const templateForm = reactive({ mode: 'new', existingId: '', name: '', description: '', category: 'business', planTypes: ['business'] });

const design = reactive({
  id: null,
  name: '',
  card_size: '90x54',
  bleed: false,
  background_front_url: null,
  background_back_url: null,
  front_elements: [],
  back_elements: [],
  notes: '',
  is_active: true,
  template: null, // { id, name } of the card template this design drives
});

// ── Computed ────────────────────────────────────────────────
const cardSize = computed(() => CARD_SIZES[design.card_size] || CARD_SIZES['90x54']);
const bleedMm = computed(() => (design.bleed ? BLEED_MM : 0));
const pageW = computed(() => cardSize.value.w + bleedMm.value * 2);
const pageH = computed(() => cardSize.value.h + bleedMm.value * 2);
const elements = computed(() => design[`${activeSide.value}_elements`] || []);
const otherSide = computed(() => (activeSide.value === 'front' ? 'back' : 'front'));
const otherSideElements = computed(() => design[`${otherSide.value}_elements`] || []);
const activeBgUrl = computed(() => design[`background_${activeSide.value}_url`]);
const selection = computed(() => elements.value.filter((e) => selectedIds.value.includes(e.id)));
const selected = computed(() => (selection.value.length === 1 ? selection.value[0] : null));
const textSelected = computed(() => (selected.value?.type === 'text' ? selected.value : null));
const allLocked = computed(() => selection.value.length > 0 && selection.value.every((e) => e.locked));
const layerList = computed(() =>
  elements.value.map((el, index) => ({ el, index })).reverse()
);

const mmToPx = (mm) => mm * zoom.value + 'px';
const trimStyle = computed(() => ({
  left: bleedMm.value * zoom.value + 'px',
  top: bleedMm.value * zoom.value + 'px',
  width: cardSize.value.w * zoom.value + 'px',
  height: cardSize.value.h * zoom.value + 'px',
}));
const safeStyle = computed(() => ({
  left: (bleedMm.value + SAFE_MM) * zoom.value + 'px',
  top: (bleedMm.value + SAFE_MM) * zoom.value + 'px',
  width: (cardSize.value.w - SAFE_MM * 2) * zoom.value + 'px',
  height: (cardSize.value.h - SAFE_MM * 2) * zoom.value + 'px',
}));
const gridStyle = computed(() => {
  const s = GRID_MM * zoom.value;
  const o = bleedMm.value * zoom.value;
  return { backgroundSize: `${s}px ${s}px`, backgroundPosition: `${o}px ${o}px` };
});

// ── Helpers ─────────────────────────────────────────────────
const uid = () => 'el_' + Math.random().toString(36).slice(2, 9);
const round = (v) => Math.round(v * 10) / 10;
const clamp = (v, min, max) => Math.min(Math.max(v, min), max);
const clone = (v) => JSON.parse(JSON.stringify(toRaw(v)));

function sizeLabel(size) {
  const label = CARD_SIZES[size]?.label;
  return label ? label.split(' (')[0] : size || '—';
}
function formatDate(iso) {
  if (!iso) return '—';
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' });
}

const qrUrl = (el) => qrImageUrl(qrValueFor(el, { profile_url: SAMPLE_PROFILE_URL }), { fg: el.qrColor, bg: el.qrBg });

function elementIcon(el) {
  if (el.type === 'text') return 'lucide:type';
  if (el.type === 'image') return el.field === 'logo' ? 'heroicons:building-office' : 'lucide:image';
  if (el.type === 'qr') return 'lucide:qr-code';
  if (el.shape === 'line') return 'lucide:minus';
  if (el.shape === 'circle') return 'lucide:circle';
  return 'lucide:square';
}
function elementName(el) {
  if (el.name) return el.name;
  if (el.field) return fieldLabel(el.field);
  if (el.type === 'text') return (el.text || 'Text').split('\n')[0].slice(0, 32) || 'Text';
  if (el.type === 'image') return 'Image';
  if (el.type === 'qr') return 'QR code';
  return el.shape === 'line' ? 'Line' : el.shape === 'circle' ? 'Circle' : 'Rectangle';
}

function elementStyle(el) {
  return {
    left: el.x * zoom.value + 'px',
    top: el.y * zoom.value + 'px',
    width: Math.max(el.w * zoom.value, 2) + 'px',
    height: Math.max(el.h * zoom.value, 2) + 'px',
    transform: el.rotation ? `rotate(${el.rotation}deg)` : undefined,
  };
}
function rectStyle(el) {
  return {
    background: el.fill,
    borderRadius: el.shape === 'circle' ? '50%' : (el.borderRadius || 0) * zoom.value + 'px',
    border: el.borderWidth ? `${Math.max(el.borderWidth * zoom.value, 1)}px solid ${el.borderColor}` : 'none',
    opacity: el.opacity ?? 1,
  };
}
const boxPx = (b) => ({ left: b.x * zoom.value + 'px', top: b.y * zoom.value + 'px', width: b.w * zoom.value + 'px', height: b.h * zoom.value + 'px' });
function guideStyle(g) {
  const ext = 40; // mm past the card so guides read as lines, not borders
  if (g.axis === 'x') return { left: g.pos * zoom.value + 'px', top: -ext * zoom.value + 'px', height: (cardSize.value.h + ext * 2) * zoom.value + 'px' };
  return { top: g.pos * zoom.value + 'px', left: -ext * zoom.value + 'px', width: (cardSize.value.w + ext * 2) * zoom.value + 'px' };
}
const marqueeStyle = computed(() => {
  if (!marquee.value) return {};
  const { x0, y0, x1, y1 } = marquee.value;
  return boxPx({ x: Math.min(x0, x1), y: Math.min(y0, y1), w: Math.abs(x1 - x0), h: Math.abs(y1 - y0) });
});

// Axis-aligned bounds of an element, accounting for rotation.
function aabb(el) {
  const rad = ((el.rotation || 0) * Math.PI) / 180;
  const c = Math.abs(Math.cos(rad));
  const s = Math.abs(Math.sin(rad));
  const W = el.w * c + el.h * s;
  const H = el.w * s + el.h * c;
  return { x: el.x + el.w / 2 - W / 2, y: el.y + el.h / 2 - H / 2, w: W, h: H };
}
function unionBounds(list) {
  if (!list.length) return { x: 0, y: 0, w: 0, h: 0 };
  const bs = list.map(aabb);
  const x = Math.min(...bs.map((b) => b.x));
  const y = Math.min(...bs.map((b) => b.y));
  return { x, y, w: Math.max(...bs.map((b) => b.x + b.w)) - x, h: Math.max(...bs.map((b) => b.y + b.h)) - y };
}
const selectionBounds = computed(() => unionBounds(selection.value));
const liveLabelStyle = computed(() => {
  const b = selectionBounds.value;
  return { left: (b.x + b.w / 2) * zoom.value + 'px', top: (b.y + b.h) * zoom.value + 14 + 'px' };
});

// ── Element factory ─────────────────────────────────────────
function makeElement(type, x = 8, y = 8) {
  const base = { id: uid(), type, x, y, w: 30, h: 10, rotation: 0 };
  if (type === 'text')
    return { ...base, w: 40, h: 8, text: 'Your text', fontSize: 11, fontFamily: 'helvetica', color: '#1c1a15', fontWeight: 'bold', align: 'left', lineHeight: 1.2, valign: 'top' };
  if (type === 'image') return { ...base, w: 20, h: 20, src: '', fit: 'contain', opacity: 1, lockRatio: true };
  if (type === 'qr') return { ...base, w: 18, h: 18, value: 'https://nfcgo.clbgroups.com', qrColor: '#000000', qrBg: '#ffffff', lockRatio: true };
  if (type === 'rect') return { ...base, w: 30, h: 12, fill: '#3d496a', borderRadius: 1, borderWidth: 0, borderColor: '#000000', opacity: 1 };
  // Line and circle are rect presets, so they render, export and print like shapes.
  if (type === 'line') return { ...base, type: 'rect', shape: 'line', w: 40, h: 0.4, fill: '#c2a068', borderRadius: 0, borderWidth: 0, borderColor: '#000000', opacity: 1 };
  if (type === 'circle') return { ...base, type: 'rect', shape: 'circle', w: 14, h: 14, fill: '#c2a068', borderRadius: 7, borderWidth: 0, borderColor: '#000000', opacity: 1, lockRatio: true };
  return base;
}

function makeDataElement(field, x, y) {
  const spec = DATA_PALETTE.find((f) => f.field === field);
  if (spec?.image) return { ...makeElement('image', x, y), w: 16, h: 16, field, fit: 'contain' };
  if (spec?.qr) return { ...makeElement('qr', x, y), w: 18, h: 18, field, value: '' };
  const el = makeElement('text', x, y);
  return {
    ...el,
    field,
    w: spec?.w ?? el.w,
    h: spec?.h ?? el.h,
    fontSize: spec?.fontSize ?? el.fontSize,
    fontWeight: spec?.fontWeight ?? 'normal',
    text: TEXT_FIELDS.find((f) => f.value === field)?.sample || el.text,
  };
}

const fieldOnSide = (field) => elements.value.some((el) => el.field === field);

function pushElement(el, { select = true } = {}) {
  design[`${activeSide.value}_elements`].push(el);
  if (select) selectedIds.value = [el.id];
  return el;
}

function centred(w, h) {
  return { x: round((cardSize.value.w - w) / 2), y: round((cardSize.value.h - h) / 2) };
}

function addElement(type) {
  const el = makeElement(type);
  Object.assign(el, centred(el.w, el.h));
  pushElement(el);
  if (type === 'image') nextTick(() => imgInput.value?.click());
}

function addDataElement(field) {
  const el = makeDataElement(field, 0, 0);
  Object.assign(el, centred(el.w, el.h));
  pushElement(el);
}

function setElementField(el, value) {
  const prevSample = TEXT_FIELDS.find((f) => f.value === el.field)?.sample;
  el.field = value || undefined;
  if (el.type !== 'text') return;
  if (el.field) el.html = undefined; // customer data has no word-level styling
  const sample = TEXT_FIELDS.find((f) => f.value === value)?.sample;
  if (sample && (!el.text || el.text === 'Your text' || el.text === 'Your Name' || el.text === prevSample)) el.text = sample;
}

function setQrDestination(el, mode) {
  if (mode === 'profile') {
    el.field = PROFILE_QR_FIELD;
  } else {
    el.field = undefined;
    if (!el.value) el.value = 'https://nfcgo.com';
  }
}

// Real designer elements for one side of a Quick Layout. Used both to apply
// the layout and to draw its thumbnail.
function buildQuickLayout(q, side, size = cardSize.value, bleed = bleedMm.value) {
  const sx = size.w / 90;
  const sy = size.h / 54;
  return (q[side] || []).map(([kind, box, extra = {}]) => {
    if (kind === 'bg') {
      return {
        ...makeElement('rect'),
        role: 'background',
        name: 'Background colour',
        locked: true,
        borderRadius: 0,
        x: -bleed,
        y: -bleed,
        w: size.w + bleed * 2,
        h: size.h + bleed * 2,
        ...extra,
      };
    }
    const isData = DATA_PALETTE.some((d) => d.field === kind);
    const el = isData ? makeDataElement(kind, 0, 0) : makeElement(kind);
    Object.assign(el, { x: round(box.x * sx), y: round(box.y * sy), w: round(box.w * sx), h: round(box.h * sy) }, extra);
    if (el.shape === 'circle') el.borderRadius = round(el.w / 2);
    return el;
  });
}

// Thumbnails, rebuilt only when the card size or bleed changes.
const quickLayoutThumbs = computed(() => {
  const size = cardSize.value;
  return Object.fromEntries(
    QUICK_LAYOUTS.map((q) => [q.key, { front: buildQuickLayout(q, 'front', size, 0), back: buildQuickLayout(q, 'back', size, 0) }])
  );
});

// Applies to both sides at once (one undo step restores both).
function applyQuickLayout(q) {
  const run = () => {
    design.front_elements = buildQuickLayout(q, 'front');
    design.back_elements = buildQuickLayout(q, 'back');
    selectedIds.value = [];
    $toast.success(`"${q.label}" applied to the front and back. Everything stays editable.`);
  };
  const front = design.front_elements.length;
  const back = design.back_elements.length;
  if (!front && !back) return run();
  askConfirm(
    {
      title: `Apply "${q.label}"`,
      message: `This replaces the current design on both sides (${front} element${front === 1 ? '' : 's'} on the front, ${back} on the back). You can undo with Ctrl+Z.`,
      confirmLabel: 'Replace design',
    },
    async () => run()
  );
}

function setBackgroundColor(color) {
  const arr = design[`${activeSide.value}_elements`];
  let bg = arr.find((e) => e.role === 'background');
  if (!bg) {
    bg = { ...makeElement('rect'), role: 'background', name: 'Background colour', locked: true, borderRadius: 0 };
    arr.unshift(bg);
  }
  Object.assign(bg, { x: -bleedMm.value, y: -bleedMm.value, w: pageW.value, h: pageH.value, fill: color });
}

// Load the web fonts the current side uses so the canvas shows them.
watch(
  () => elements.value.map((e) => e.fontFamily).filter(Boolean).join(','),
  (list) => list && ensureCardFonts(list.split(',')),
  { immediate: true }
);

// Keep background-colour layers covering the page when size/bleed change.
watch([pageW, pageH], () => {
  for (const side of ['front', 'back'])
    for (const el of design[`${side}_elements`])
      if (el.role === 'background') Object.assign(el, { x: -bleedMm.value, y: -bleedMm.value, w: pageW.value, h: pageH.value });
});

// ── Selection ───────────────────────────────────────────────
function selectOnly(id) {
  selectedIds.value = id ? [id] : [];
}
function toggleInSelection(id) {
  selectedIds.value = selectedIds.value.includes(id) ? selectedIds.value.filter((x) => x !== id) : [...selectedIds.value, id];
}
function selectAll() {
  selectedIds.value = elements.value.filter((e) => !e.hidden && !e.locked).map((e) => e.id);
}
function onLayerClick(e, el) {
  if (e.shiftKey || e.ctrlKey || e.metaKey) toggleInSelection(el.id);
  else selectOnly(el.id);
}
function startRename(el) {
  renamingId.value = el.id;
  if (!el.name) el.name = elementName(el);
}
function onLayerDrop(index) {
  const from = layerDragIndex.value;
  layerDragIndex.value = layerDropIndex.value = null;
  if (from == null || from === index) return;
  const arr = design[`${activeSide.value}_elements`];
  const [item] = arr.splice(from, 1);
  arr.splice(index, 0, item);
}

const editable = () => selection.value.filter((e) => !e.locked);

// ── Arrange ─────────────────────────────────────────────────
function alignReference(list) {
  if (alignTarget.value === 'selection' && list.length > 1) return unionBounds(list);
  if (alignTarget.value === 'safe')
    return { x: SAFE_MM, y: SAFE_MM, w: cardSize.value.w - SAFE_MM * 2, h: cardSize.value.h - SAFE_MM * 2 };
  return { x: 0, y: 0, w: cardSize.value.w, h: cardSize.value.h };
}

function alignSelection(mode) {
  const list = editable();
  if (!list.length) return;
  const box = alignReference(list);
  for (const el of list) {
    const b = aabb(el);
    const ox = el.x - b.x;
    const oy = el.y - b.y;
    if (mode === 'left') el.x = round(box.x + ox);
    if (mode === 'hcenter') el.x = round(box.x + (box.w - b.w) / 2 + ox);
    if (mode === 'right') el.x = round(box.x + box.w - b.w + ox);
    if (mode === 'top') el.y = round(box.y + oy);
    if (mode === 'vmiddle') el.y = round(box.y + (box.h - b.h) / 2 + oy);
    if (mode === 'bottom') el.y = round(box.y + box.h - b.h + oy);
  }
}

function distribute(axis) {
  const list = editable();
  if (list.length < 3) return;
  const pos = axis === 'x' ? 'x' : 'y';
  const size = axis === 'x' ? 'w' : 'h';
  const items = list.map((el) => ({ el, b: aabb(el) })).sort((a, b) => a.b[pos] - b.b[pos]);
  const start = items[0].b[pos];
  const end = Math.max(...items.map((i) => i.b[pos] + i.b[size]));
  const gap = (end - start - items.reduce((s, i) => s + i.b[size], 0)) / (items.length - 1);
  let cur = start;
  for (const { el, b } of items) {
    el[pos] = round(el[pos] + (cur - b[pos]));
    cur += b[size] + gap;
  }
}

function reorder(where) {
  const arr = design[`${activeSide.value}_elements`];
  const ids = new Set(selectedIds.value);
  if (!ids.size) return;
  if (where === 'front' || where === 'back') {
    const picked = arr.filter((e) => ids.has(e.id));
    const rest = arr.filter((e) => !ids.has(e.id));
    design[`${activeSide.value}_elements`] = where === 'front' ? [...rest, ...picked] : [...picked, ...rest];
    return;
  }
  if (where === 'forward') {
    for (let i = arr.length - 2; i >= 0; i--)
      if (ids.has(arr[i].id) && !ids.has(arr[i + 1].id)) [arr[i], arr[i + 1]] = [arr[i + 1], arr[i]];
  } else {
    for (let i = 1; i < arr.length; i++)
      if (ids.has(arr[i].id) && !ids.has(arr[i - 1].id)) [arr[i], arr[i - 1]] = [arr[i - 1], arr[i]];
  }
}

function deleteSelection() {
  const ids = new Set(editable().map((e) => e.id));
  if (!ids.size) return;
  design[`${activeSide.value}_elements`] = elements.value.filter((e) => !ids.has(e.id));
  selectedIds.value = [];
}

function cloneForPaste(el, offset) {
  const c = clone(el);
  c.id = uid();
  c.x = round(c.x + offset);
  c.y = round(c.y + offset);
  delete c.role;
  return c;
}
function duplicateSelection() {
  const copies = selection.value.map((el) => cloneForPaste(el, 2));
  if (!copies.length) return;
  design[`${activeSide.value}_elements`].push(...copies);
  selectedIds.value = copies.map((c) => c.id);
}
function toggleLock() {
  const lock = !allLocked.value;
  selection.value.forEach((e) => (e.locked = lock));
}
function toggleHidden() {
  const hide = !selection.value.every((e) => e.hidden);
  selection.value.forEach((e) => (e.hidden = hide));
}
function copySelectionToOtherSide() {
  const copies = selection.value.map((el) => cloneForPaste(el, 0));
  design[`${otherSide.value}_elements`].push(...copies);
  $toast.success(`${copies.length} element${copies.length === 1 ? '' : 's'} copied to the ${otherSide.value}`);
}
function copyAllFromOtherSide() {
  const copies = otherSideElements.value.map((el) => cloneForPaste(el, 0));
  design[`${activeSide.value}_elements`].push(...copies);
  selectedIds.value = copies.map((c) => c.id);
}

// ── Clipboard ───────────────────────────────────────────────
let clipboard = null;
function copySelection(cut = false) {
  if (!selection.value.length) return false;
  clipboard = selection.value.map(clone);
  try {
    localStorage.setItem('nfcgo-designer-clipboard', JSON.stringify(clipboard));
  } catch {}
  if (cut) deleteSelection();
  return true;
}
function pasteElements() {
  if (!clipboard) {
    try {
      clipboard = JSON.parse(localStorage.getItem('nfcgo-designer-clipboard') || 'null');
    } catch {}
  }
  if (!clipboard?.length) return;
  const copies = clipboard.map((el) => cloneForPaste(el, 2));
  design[`${activeSide.value}_elements`].push(...copies);
  selectedIds.value = copies.map((c) => c.id);
  clipboard = copies.map(clone); // the next paste cascades further
}

function isTypingTarget(t) {
  const tag = t?.tagName;
  return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || t?.isContentEditable;
}
function onCopy(e) {
  if (isTypingTarget(e.target) || !selection.value.length) return;
  e.preventDefault();
  e.clipboardData.setData('text/plain', CLIP_MARKER);
  copySelection(false);
}
function onCut(e) {
  if (isTypingTarget(e.target) || !selection.value.length) return;
  e.preventDefault();
  e.clipboardData.setData('text/plain', CLIP_MARKER);
  copySelection(true);
}
async function onPaste(e) {
  if (isTypingTarget(e.target) || showLibrary.value || showTemplateModal.value) return;
  const files = [...(e.clipboardData?.files || [])].filter((f) => f.type.startsWith('image/'));
  const text = e.clipboardData?.getData('text/plain') || '';
  e.preventDefault();
  if (files.length) {
    for (const f of files) await addImageFromFile(f);
  } else if (text && text !== CLIP_MARKER) {
    const el = makeElement('text');
    el.text = text.slice(0, 500);
    el.fontWeight = 'normal';
    Object.assign(el, centred(el.w, el.h));
    pushElement(el);
    fitHeightToText(el);
  } else pasteElements();
}

// ── Pointer: move, resize, rotate, marquee ──────────────────
let drag = null;

function pagePoint(e) {
  const r = pageEl.value.getBoundingClientRect();
  return { x: (e.clientX - r.left) / zoom.value - bleedMm.value, y: (e.clientY - r.top) / zoom.value - bleedMm.value };
}
function onPagePointerMove(e) {
  const p = pagePoint(e);
  pointerMm.value = { x: round(p.x), y: round(p.y) };
}

function onElPointerDown(e, el) {
  if (e.button !== 0) return;
  if (editingId.value === el.id) return e.stopPropagation();
  e.stopPropagation();
  if (editingId.value) finishEdit();
  menu.value = null;
  if (e.shiftKey || e.ctrlKey || e.metaKey) {
    toggleInSelection(el.id);
    return;
  }
  if (!selectedIds.value.includes(el.id)) selectOnly(el.id);
  beginMove(e);
}

function onElDblClick(el) {
  if (el.type === 'text' && !el.locked) startEdit(el);
  else if (el.type === 'image' && !el.field && !el.locked) imgInput.value?.click();
}

function startPointer(state, e) {
  e.preventDefault();
  if (drag) onPointerUp(); // a previous drag that never got its pointerup
  drag = { ...state, startX: e.clientX, startY: e.clientY, moved: false, pointerId: e.pointerId, zoom: zoom.value };
  // Keep receiving moves even when the pointer leaves the canvas or window.
  try {
    e.currentTarget?.setPointerCapture?.(e.pointerId);
  } catch {}
  window.addEventListener('pointermove', onPointerMove);
  window.addEventListener('pointerup', onPointerUp);
  window.addEventListener('pointercancel', onPointerUp);
  window.addEventListener('blur', onPointerUp);
}

function beginMove(e) {
  const list = editable();
  if (!list.length) return;
  startPointer({ mode: 'move', items: list.map((el) => ({ el, x: el.x, y: el.y })), bounds: unionBounds(list) }, e);
}

const HANDLES = [
  { key: 'nw', hx: -1, hy: -1 },
  { key: 'n', hx: 0, hy: -1 },
  { key: 'ne', hx: 1, hy: -1 },
  { key: 'e', hx: 1, hy: 0 },
  { key: 'se', hx: 1, hy: 1 },
  { key: 's', hx: 0, hy: 1 },
  { key: 'sw', hx: -1, hy: 1 },
  { key: 'w', hx: -1, hy: 0 },
];
function visibleHandles(el) {
  // Tiny boxes keep only corners; a line keeps its ends.
  if (el.shape === 'line') return HANDLES.filter((h) => (el.w >= el.h ? h.hy === 0 && h.hx : h.hx === 0 && h.hy));
  if (el.w * zoom.value < 28 || el.h * zoom.value < 28) return HANDLES.filter((h) => h.hx && h.hy);
  return HANDLES;
}
const CURSORS = ['ns-resize', 'nesw-resize', 'ew-resize', 'nwse-resize'];
function handleCursor(h, el) {
  const angle = (Math.atan2(h.hy, h.hx) * 180) / Math.PI + (el.rotation || 0);
  const idx = Math.round((((angle % 180) + 180) % 180) / 45) % 4;
  return CURSORS[[2, 3, 0, 1][idx]];
}

function beginResize(e, el, h) {
  startPointer({ mode: 'resize', el, h, orig: { x: el.x, y: el.y, w: el.w, h: el.h } }, e);
}
function beginRotate(e, el) {
  const r = pageEl.value.getBoundingClientRect();
  const cx = r.left + (el.x + bleedMm.value + el.w / 2) * zoom.value;
  const cy = r.top + (el.y + bleedMm.value + el.h / 2) * zoom.value;
  startPointer({ mode: 'rotate', el, cx, cy }, e);
}

function onStagePointerDown(e) {
  if (e.button !== 0) return;
  menu.value = null;
  if (editingId.value) finishEdit();
  const p = pagePoint(e);
  startPointer({ mode: 'marquee', additive: e.shiftKey || e.ctrlKey || e.metaKey, base: [...selectedIds.value], x0: p.x, y0: p.y }, e);
}

// Snap candidate lines (mm): card edges/centre, safe zone, other elements.
function snapTargets(excludeIds) {
  const xs = [0, cardSize.value.w / 2, cardSize.value.w];
  const ys = [0, cardSize.value.h / 2, cardSize.value.h];
  if (showSafe.value) {
    xs.push(SAFE_MM, cardSize.value.w - SAFE_MM);
    ys.push(SAFE_MM, cardSize.value.h - SAFE_MM);
  }
  for (const el of elements.value) {
    if (excludeIds.has(el.id) || el.hidden || el.role === 'background') continue;
    const b = aabb(el);
    xs.push(b.x, b.x + b.w / 2, b.x + b.w);
    ys.push(b.y, b.y + b.h / 2, b.y + b.h);
  }
  return { xs, ys };
}
// Best offset to bring any of `edges` onto a target within the threshold.
function bestSnap(edges, targets, threshold) {
  let best = null;
  for (const e of edges)
    for (const t of targets) {
      const d = t - e;
      if (Math.abs(d) <= threshold && (!best || Math.abs(d) < Math.abs(best.d))) best = { d, pos: t };
    }
  return best;
}
const gridSnap = (v) => Math.round(v / GRID_MM) * GRID_MM;

function onPointerMove(e) {
  if (!drag) return;
  if (drag.pointerId !== undefined && e.pointerId !== drag.pointerId) return;
  // Mouse released outside the window: the pointerup never reached us.
  if (e.pointerType === 'mouse' && e.buttons === 0) return onPointerUp();
  const dxPx = e.clientX - drag.startX;
  const dyPx = e.clientY - drag.startY;
  if (!drag.moved && Math.hypot(dxPx, dyPx) < 3) return;
  drag.moved = true;
  // Zoom is frozen for the whole drag (see fitZoom), so pixels map to mm
  // with the same factor from start to end and the element stays under the cursor.
  const dx = dxPx / drag.zoom;
  const dy = dyPx / drag.zoom;
  const snapping = snapOn.value && !(e.ctrlKey || e.metaKey);
  const threshold = 6 / drag.zoom;

  if (drag.mode === 'move') {
    const b = drag.bounds;
    let nx = b.x + dx;
    let ny = b.y + dy;
    const g = [];
    if (snapping) {
      const ids = new Set(drag.items.map((i) => i.el.id));
      const { xs, ys } = snapTargets(ids);
      const sx = bestSnap([nx, nx + b.w / 2, nx + b.w], xs, threshold);
      const sy = bestSnap([ny, ny + b.h / 2, ny + b.h], ys, threshold);
      if (sx) (nx += sx.d), g.push({ axis: 'x', pos: sx.pos });
      else if (showGrid.value) nx = gridSnap(nx);
      if (sy) (ny += sy.d), g.push({ axis: 'y', pos: sy.pos });
      else if (showGrid.value) ny = gridSnap(ny);
    }
    // Keep at least part of the selection on the page.
    const minX = -bleedMm.value - b.w + 2;
    const maxX = cardSize.value.w + bleedMm.value - 2;
    const minY = -bleedMm.value - b.h + 2;
    const maxY = cardSize.value.h + bleedMm.value - 2;
    nx = clamp(nx, minX, maxX);
    ny = clamp(ny, minY, maxY);
    const ox = nx - b.x;
    const oy = ny - b.y;
    for (const it of drag.items) {
      it.el.x = round(it.x + ox);
      it.el.y = round(it.y + oy);
    }
    guides.value = g;
    liveLabel.value = `${round(nx)}, ${round(ny)} mm`;
  } else if (drag.mode === 'resize') {
    resizeTo(drag, dx, dy, e.shiftKey, snapping, threshold);
  } else if (drag.mode === 'rotate') {
    let a = (Math.atan2(e.clientY - drag.cy, e.clientX - drag.cx) * 180) / Math.PI + 90;
    if (a > 180) a -= 360;
    if (e.shiftKey) a = Math.round(a / 15) * 15;
    else for (const s of [-180, -90, 0, 90, 180]) if (Math.abs(a - s) < 3) a = s;
    drag.el.rotation = Math.round(a);
    liveLabel.value = `${drag.el.rotation}°`;
  } else if (drag.mode === 'marquee') {
    const p = pagePoint(e);
    marquee.value = { x0: drag.x0, y0: drag.y0, x1: p.x, y1: p.y };
    const r = { x: Math.min(drag.x0, p.x), y: Math.min(drag.y0, p.y), x2: Math.max(drag.x0, p.x), y2: Math.max(drag.y0, p.y) };
    const hit = elements.value
      .filter((el) => !el.hidden && !el.locked)
      .filter((el) => {
        const b = aabb(el);
        return b.x < r.x2 && b.x + b.w > r.x && b.y < r.y2 && b.y + b.h > r.y;
      })
      .map((el) => el.id);
    selectedIds.value = drag.additive ? [...new Set([...drag.base, ...hit])] : hit;
  }
}

function resizeTo(d, dx, dy, shift, snapping, threshold) {
  const { el, h, orig } = d;
  const rad = ((el.rotation || 0) * Math.PI) / 180;
  const cos = Math.cos(rad);
  const sin = Math.sin(rad);
  // Pointer delta in the element's own (rotated) frame.
  let lx = dx * cos + dy * sin;
  let ly = -dx * sin + dy * cos;

  const isLine = el.shape === 'line';
  const minW = isLine ? 0.5 : 1;
  const minH = isLine ? 0.2 : 1;
  let w = h.hx ? Math.max(minW, orig.w + h.hx * lx) : orig.w;
  let hh = h.hy ? Math.max(minH, orig.h + h.hy * ly) : orig.h;

  // Snap the moving edges of an unrotated element.
  const g = [];
  if (snapping && !el.rotation) {
    const { xs, ys } = snapTargets(new Set([el.id]));
    if (h.hx) {
      const edge = h.hx > 0 ? orig.x + w : orig.x + orig.w - w;
      const s = bestSnap([edge], xs, threshold);
      if (s) (w = Math.max(minW, w + h.hx * s.d)), g.push({ axis: 'x', pos: s.pos });
    }
    if (h.hy) {
      const edge = h.hy > 0 ? orig.y + hh : orig.y + orig.h - hh;
      const s = bestSnap([edge], ys, threshold);
      if (s) (hh = Math.max(minH, hh + h.hy * s.d)), g.push({ axis: 'y', pos: s.pos });
    }
  }

  const keepRatio = el.shape === 'circle' || el.type === 'qr' || ((el.lockRatio || shift) && !(el.lockRatio && shift));
  if (keepRatio && orig.w && orig.h && !isLine) {
    const ratio = orig.w / orig.h;
    if (h.hx && h.hy) {
      if (w / orig.w > hh / orig.h) hh = w / ratio;
      else w = hh * ratio;
    } else if (h.hx) hh = w / ratio;
    else w = hh * ratio;
  }

  // Keep the opposite edge fixed: shift the centre in the local frame.
  const dw = w - orig.w;
  const dh = hh - orig.h;
  const sx = (h.hx || 0) * (dw / 2);
  const sy = (h.hy || 0) * (dh / 2);
  const cx = orig.x + orig.w / 2 + sx * cos - sy * sin;
  const cy = orig.y + orig.h / 2 + sx * sin + sy * cos;
  el.w = round(w);
  el.h = round(hh);
  el.x = round(cx - w / 2);
  el.y = round(cy - hh / 2);
  if (el.shape === 'circle') el.borderRadius = round(el.w / 2);
  guides.value = g;
  liveLabel.value = `${el.w} × ${el.h} mm`;
}

function onPointerUp() {
  if (!drag) return;
  const moved = drag.moved;
  if (drag.mode === 'marquee' && !drag.moved && !drag.additive) selectedIds.value = [];
  drag = null;
  guides.value = [];
  marquee.value = null;
  liveLabel.value = '';
  window.removeEventListener('pointermove', onPointerMove);
  window.removeEventListener('pointerup', onPointerUp);
  window.removeEventListener('pointercancel', onPointerUp);
  window.removeEventListener('blur', onPointerUp);
  if (moved) commitHistory();
  // A stage resize that happened mid-drag is applied now.
  if (pendingFit) {
    pendingFit = false;
    if (autoFit.value) fitZoom();
  }
}

// ── Palette & file drops ────────────────────────────────────
function onPaletteDragStart(e, type) {
  e.dataTransfer.setData('text/nfc-element', type);
  e.dataTransfer.effectAllowed = 'copy';
}

async function onCanvasDrop(e) {
  stageDropping.value = false;
  const p = pagePoint(e);
  const files = [...(e.dataTransfer.files || [])].filter((f) => f.type.startsWith('image/'));
  if (files.length) {
    for (const f of files) await addImageFromFile(f, p);
    return;
  }
  const type = e.dataTransfer.getData('text/nfc-element');
  if (!type) return;
  const el = type.startsWith('data:') ? makeDataElement(type.slice(5), 0, 0) : makeElement(type);
  el.x = round(clamp(p.x - el.w / 2, -bleedMm.value, cardSize.value.w - 2));
  el.y = round(clamp(p.y - el.h / 2, -bleedMm.value, cardSize.value.h - 2));
  pushElement(el);
}

// ── Images ──────────────────────────────────────────────────
function fileToDataURL(file) {
  return new Promise((resolve, reject) => {
    const fr = new FileReader();
    fr.onload = () => resolve(fr.result);
    fr.onerror = reject;
    fr.readAsDataURL(file);
  });
}
function loadImage(src) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error('image load failed'));
    img.src = src;
  });
}

// Store element images on the server (like backgrounds) so designs stay
// small; fall back to an inline data URL if the upload fails.
async function uploadImage(file) {
  try {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('side', activeSide.value);
    const res = await $api.post('/admin/card-designs/upload-background', fd);
    if (res?.success && res.url) return res.url;
  } catch (err) {
    console.warn('Image upload failed, embedding instead', err);
  }
  return fileToDataURL(file);
}

async function imageSize(src) {
  try {
    const img = await loadImage(src);
    return { w: img.naturalWidth, h: img.naturalHeight };
  } catch {
    return null;
  }
}

async function addImageFromFile(file, at) {
  uploadingImg.value = true;
  try {
    const src = await uploadImage(file);
    const dim = await imageSize(src);
    const el = makeElement('image');
    el.src = src;
    const maxW = cardSize.value.w * 0.4;
    const maxH = cardSize.value.h * 0.5;
    if (dim) {
      const s = Math.min(maxW / dim.w, maxH / dim.h);
      el.w = round(dim.w * s);
      el.h = round(dim.h * s);
    }
    const c = at ? { x: round(at.x - el.w / 2), y: round(at.y - el.h / 2) } : centred(el.w, el.h);
    Object.assign(el, c);
    pushElement(el);
  } finally {
    uploadingImg.value = false;
  }
}

async function onElementImage(e) {
  const file = e.target.files?.[0];
  const target = selected.value;
  if (imgInput.value) imgInput.value.value = '';
  if (!file) return;
  if (!target || target.type !== 'image' || target.field) return addImageFromFile(file);
  uploadingImg.value = true;
  try {
    target.src = await uploadImage(file);
    const dim = await imageSize(target.src);
    if (dim && target.lockRatio) target.h = round(target.w * (dim.h / dim.w));
  } catch {
    $toast.error('Failed to read image');
  } finally {
    uploadingImg.value = false;
  }
}

async function onBgFile(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  const fd = new FormData();
  fd.append('file', file);
  fd.append('side', activeSide.value);
  uploadingBg.value = true;
  try {
    const res = await $api.post('/admin/card-designs/upload-background', fd);
    if (res?.success && res.url) {
      design[`background_${activeSide.value}_url`] = res.url;
      $toast.success('Background uploaded');
    }
  } catch (err) {
    console.error(err);
    $toast.error('Failed to upload background');
  } finally {
    uploadingBg.value = false;
    if (bgInput.value) bgInput.value.value = '';
  }
}
function removeBackground() {
  design[`background_${activeSide.value}_url`] = null;
}

// ── Inspector setters ───────────────────────────────────────
function setGeom(key, e) {
  const el = selected.value;
  if (!el) return;
  let v = +e.target.value;
  if (!Number.isFinite(v)) return;
  if (key === 'w' || key === 'h') {
    v = Math.max(key === 'h' && el.shape === 'line' ? 0.2 : 0.5, v);
    if (el.lockRatio || el.shape === 'circle' || el.type === 'qr') {
      const ratio = el.w / el.h || 1;
      if (key === 'w') el.h = round(v / ratio);
      else el.w = round(v * ratio);
    }
  }
  el[key] = round(v);
  if (el.shape === 'circle') el.borderRadius = round(el.w / 2);
}

function fitHeightToText(el) {
  el.h = round(Math.max(textContentHeightMm(el) + 0.4, 2));
}

function setPlainText(el, value) {
  el.text = value;
  el.html = undefined; // the plain editor replaces word-level styling
}
function clearInlineStyles(el) {
  el.html = undefined;
}

// ── Rich text ───────────────────────────────────────────────
let editorEl = null;
let savedRange = null;
const fmtState = reactive({ bold: false, italic: false, underline: false, strike: false, color: '' });

function setEditorRef(r) {
  if (r && r !== editorEl) {
    editorEl = r;
    const el = elements.value.find((x) => x.id === editingId.value);
    r.innerHTML = el?.html && !el.field ? richHtml(el) : serializeRich(parseRich(escapeText(el?.text || ''), el || {}), el || {});
    r.focus();
    const range = document.createRange();
    range.selectNodeContents(r);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  } else if (!r) editorEl = null;
}
const escapeText = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>');

function startEdit(el) {
  if (el.type !== 'text') return;
  ensureCardFonts([el.fontFamily]);
  selectOnly(el.id);
  editingId.value = el.id;
}

function syncFromEditor(el) {
  if (!editorEl || !el) return;
  const paras = parseRich(editorEl.innerHTML, el);
  el.text = paragraphsToText(paras);
  el.html = !el.field && hasInlineStyle(paras, el) ? serializeRich(paras, el) : undefined;
}
function onEditorInput(el) {
  syncFromEditor(el);
  refreshFmtState();
}
function finishEdit() {
  const el = elements.value.find((x) => x.id === editingId.value);
  if (el) {
    syncFromEditor(el);
    // Grow the box if the typed text no longer fits.
    const need = textContentHeightMm(el);
    if (need > el.h + 0.2) el.h = round(need + 0.4);
  }
  editingId.value = null;
  savedRange = null;
  commitHistory();
}
function onEditorKeyDown(e) {
  if (e.key === 'Escape') {
    e.preventDefault();
    finishEdit();
  }
  e.stopPropagation(); // arrows etc. move the caret, not the element
}
function onEditorBlur() {
  // Clicking a toolbar control (e.g. the colour input) must not end editing.
  setTimeout(() => {
    if (!editingId.value) return;
    const a = document.activeElement;
    if (a && (a === editorEl || a.closest?.('[data-keep-edit]') || a.closest?.('.cd-bar--context'))) return;
    finishEdit();
  }, 0);
}
function onEditorPaste(e) {
  // Paste as plain text so foreign styling never reaches the card.
  e.preventDefault();
  const text = e.clipboardData?.getData('text/plain') || '';
  document.execCommand('insertText', false, text);
}
// Keep focus in the inline editor when a toolbar button is pressed.
function onToolbarMouseDown(e) {
  if (!editingId.value) return;
  const t = e.target;
  if (t.closest('button')) e.preventDefault();
}

function onSelectionChange() {
  if (!editorEl) return;
  const sel = window.getSelection();
  if (sel.rangeCount && editorEl.contains(sel.anchorNode)) {
    savedRange = sel.getRangeAt(0).cloneRange();
    refreshFmtState();
  }
}
function refreshFmtState() {
  const el = textSelected.value;
  if (!el) return;
  if (editingId.value === el.id && editorEl) {
    fmtState.bold = document.queryCommandState('bold');
    fmtState.italic = document.queryCommandState('italic');
    fmtState.underline = document.queryCommandState('underline');
    fmtState.strike = document.queryCommandState('strikeThrough');
    const c = document.queryCommandValue('foreColor');
    fmtState.color = rgbToHex(c) || el.color;
  } else {
    fmtState.bold = el.fontWeight === 'bold';
    fmtState.italic = el.fontStyle === 'italic';
    fmtState.underline = !!el.underline;
    fmtState.strike = !!el.strike;
    fmtState.color = el.color;
  }
}
function rgbToHex(c) {
  const m = String(c || '').match(/(\d+),\s*(\d+),\s*(\d+)/);
  return m ? '#' + [m[1], m[2], m[3]].map((n) => (+n).toString(16).padStart(2, '0')).join('') : null;
}
watch(
  () => [selectedIds.value, textSelected.value?.fontWeight, textSelected.value?.fontStyle, textSelected.value?.underline, textSelected.value?.strike, textSelected.value?.color],
  refreshFmtState,
  { deep: true }
);

const FORMAT = {
  bold: { cmd: 'bold', prop: 'fontWeight', on: 'bold', off: 'normal', run: 'bold' },
  italic: { cmd: 'italic', prop: 'fontStyle', on: 'italic', off: 'normal', run: 'italic' },
  underline: { cmd: 'underline', prop: 'underline', on: true, off: false, run: 'underline' },
  strike: { cmd: 'strikeThrough', prop: 'strike', on: true, off: false, run: 'strike' },
};

// Apply a style to the whole element, folding any word-level overrides of
// that style into it.
function applyWhole(el, runKey, prop, value, runValue) {
  if (el.html) {
    const paras = parseRich(el.html, el);
    el[prop] = value;
    paras.forEach((runs) => runs.forEach((r) => (r[runKey] = runValue)));
    el.html = hasInlineStyle(paras, el) ? serializeRich(paras, el) : undefined;
  } else el[prop] = value;
}

function restoreEditorSelection() {
  if (!editorEl) return false;
  editorEl.focus();
  if (savedRange) {
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(savedRange);
  }
  const sel = window.getSelection();
  return sel.rangeCount && !sel.getRangeAt(0).collapsed;
}

function toggleFormat(key) {
  const el = textSelected.value;
  if (!el) return;
  const f = FORMAT[key];
  if (editingId.value === el.id && restoreEditorSelection()) {
    document.execCommand('styleWithCSS', false, true);
    document.execCommand(f.cmd);
    syncFromEditor(el);
    refreshFmtState();
    return;
  }
  const isOn = el[f.prop] === f.on;
  applyWhole(el, f.run, f.prop, isOn ? f.off : f.on, !isOn);
  if (editingId.value === el.id && editorEl) editorEl.innerHTML = el.html ? richHtml(el) : escapeText(el.text);
  refreshFmtState();
}

function applyColor(color) {
  const el = textSelected.value;
  if (!el) return;
  if (editingId.value === el.id && restoreEditorSelection()) {
    document.execCommand('styleWithCSS', false, true);
    document.execCommand('foreColor', false, color);
    syncFromEditor(el);
    fmtState.color = color;
    return;
  }
  applyWhole(el, 'color', 'color', color, color);
  fmtState.color = color;
}

function setTextProp(prop, value) {
  const el = textSelected.value;
  if (!el) return;
  el[prop] = value;
  if (prop === 'fontFamily') ensureCardFonts([value]);
}

// ── Context menu ────────────────────────────────────────────
function openMenu(e, el) {
  if (el && !selectedIds.value.includes(el.id)) selectOnly(el.id);
  const x = Math.min(e.clientX, window.innerWidth - 240);
  const y = Math.min(e.clientY, window.innerHeight - 420);
  menu.value = { x, y };
}
const menuItems = computed(() => {
  const one = selected.value;
  return [
    one?.type === 'text' && { label: 'Edit text', icon: 'lucide:text-cursor-input', kbd: 'Enter', run: () => startEdit(one), disabled: one.locked },
    { label: 'Copy', icon: 'lucide:copy', kbd: 'Ctrl+C', run: () => copySelection(false) },
    { label: 'Cut', icon: 'lucide:scissors', kbd: 'Ctrl+X', run: () => copySelection(true) },
    { label: 'Paste', icon: 'lucide:clipboard-paste', kbd: 'Ctrl+V', run: pasteElements },
    { label: 'Duplicate', icon: 'lucide:copy-plus', kbd: 'Ctrl+D', run: duplicateSelection },
    { label: 'Bring to front', icon: 'lucide:bring-to-front', kbd: 'Ctrl+Shift+]', run: () => reorder('front') },
    { label: 'Send to back', icon: 'lucide:send-to-back', kbd: 'Ctrl+Shift+[', run: () => reorder('back') },
    { label: `Copy to ${otherSide.value}`, icon: 'lucide:arrow-left-right', run: copySelectionToOtherSide },
    { label: allLocked.value ? 'Unlock' : 'Lock', icon: allLocked.value ? 'lucide:lock-open' : 'lucide:lock', kbd: 'Ctrl+Shift+L', run: toggleLock },
    { label: 'Hide', icon: 'lucide:eye-off', kbd: 'Ctrl+Shift+H', run: toggleHidden },
    { label: 'Delete', icon: 'lucide:trash-2', kbd: 'Del', run: deleteSelection, danger: true },
  ].filter(Boolean);
});

// ── Undo / redo ─────────────────────────────────────────────
const history = reactive({ stack: [], index: -1 });
let applyingHistory = false;
let historyTimer = null;
const savedSnapshot = ref('');
const savedMeta = ref('');

const snapshot = () =>
  JSON.stringify({
    f: design.front_elements,
    b: design.back_elements,
    bf: design.background_front_url,
    bb: design.background_back_url,
    s: design.card_size,
    bl: design.bleed,
  });
const metaSnapshot = () => JSON.stringify([design.name, design.notes]);

function commitHistory() {
  if (applyingHistory || drag) return;
  clearTimeout(historyTimer);
  const s = snapshot();
  if (history.stack[history.index] === s) return;
  history.stack.splice(history.index + 1);
  history.stack.push(s);
  if (history.stack.length > 120) history.stack.shift();
  history.index = history.stack.length - 1;
}
function resetHistory() {
  history.stack = [snapshot()];
  history.index = 0;
  savedSnapshot.value = history.stack[0];
  savedMeta.value = metaSnapshot();
}
function applySnapshot(s) {
  applyingHistory = true;
  const d = JSON.parse(s);
  design.front_elements = d.f;
  design.back_elements = d.b;
  design.background_front_url = d.bf;
  design.background_back_url = d.bb;
  design.card_size = d.s;
  design.bleed = d.bl;
  const ids = new Set(elements.value.map((e) => e.id));
  selectedIds.value = selectedIds.value.filter((id) => ids.has(id));
  nextTick(() => (applyingHistory = false));
}
const canUndo = computed(() => history.index > 0);
const canRedo = computed(() => history.index < history.stack.length - 1);
function undo() {
  if (editingId.value) finishEdit();
  commitHistory();
  if (!canUndo.value) return;
  history.index--;
  applySnapshot(history.stack[history.index]);
}
function redo() {
  if (!canRedo.value) return;
  history.index++;
  applySnapshot(history.stack[history.index]);
}
watch(
  () => [design.front_elements, design.back_elements, design.background_front_url, design.background_back_url, design.card_size, design.bleed],
  () => {
    if (applyingHistory || drag) return;
    clearTimeout(historyTimer);
    historyTimer = setTimeout(commitHistory, 350);
  },
  { deep: true }
);
const dirty = computed(() => (history.stack[history.index] ?? '') !== savedSnapshot.value || metaSnapshot() !== savedMeta.value);

// ── Keyboard ────────────────────────────────────────────────
function onKeyDown(e) {
  if (e.defaultPrevented) return;
  const mod = e.ctrlKey || e.metaKey;
  const key = e.key.length === 1 ? e.key.toLowerCase() : e.key;

  if (mod && key === 's') {
    e.preventDefault();
    if (editingId.value) finishEdit();
    saveDesign();
    return;
  }
  if (isTypingTarget(e.target)) return;
  if (showLibrary.value || showTemplateModal.value || confirmOpen.value) return;
  if (showShortcuts.value) {
    if (key === 'Escape' || key === '?') showShortcuts.value = false;
    return;
  }

  const has = selection.value.length > 0;
  const stop = () => e.preventDefault();

  if (mod && key === 'z') return stop(), e.shiftKey ? redo() : undo();
  if (mod && key === 'y') return stop(), redo();
  if (mod && key === 'a') return stop(), selectAll();
  if (mod && key === 'd') return stop(), duplicateSelection();
  if (mod && (key === '=' || key === '+')) return stop(), zoomBy(1);
  if (mod && key === '-') return stop(), zoomBy(-1);
  if (mod && key === '0') return stop(), ((autoFit.value = true), fitZoom());
  if (mod && key === "'") return stop(), (showGrid.value = !showGrid.value);
  if (mod && (key === ']' || key === '}')) return stop(), reorder(e.shiftKey ? 'front' : 'forward');
  if (mod && (key === '[' || key === '{')) return stop(), reorder(e.shiftKey ? 'back' : 'backward');
  if (mod && e.shiftKey && key === 'l') return stop(), toggleLock();
  if (mod && e.shiftKey && key === 'h') return stop(), toggleHidden();
  if (mod && textSelected.value && ['b', 'i', 'u'].includes(key))
    return stop(), toggleFormat({ b: 'bold', i: 'italic', u: 'underline' }[key]);

  if (e.altKey && !mod && has) {
    const map = { KeyA: 'left', KeyH: 'hcenter', KeyD: 'right', KeyW: 'top', KeyV: 'vmiddle', KeyS: 'bottom' };
    if (map[e.code]) return stop(), alignSelection(map[e.code]);
  }

  if (key === '?') return stop(), (showShortcuts.value = true);
  if (key === 'Escape') {
    menu.value = null;
    selectedIds.value = [];
    return;
  }
  if ((key === 'Delete' || key === 'Backspace') && has) return stop(), deleteSelection();
  if (key === 'Enter' && textSelected.value && !textSelected.value.locked) return stop(), startEdit(textSelected.value);
  if (key === 'Tab' && elements.value.length && (has || e.target === document.body)) {
    stop();
    const list = elements.value.filter((el) => !el.hidden);
    const i = list.findIndex((el) => el.id === selectedIds.value[0]);
    const next = list[(i + (e.shiftKey ? -1 : 1) + list.length) % list.length];
    selectOnly(next?.id);
    return;
  }

  const arrows = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
  if (arrows[key] && has) {
    stop();
    const step = e.shiftKey ? 5 : e.altKey ? 0.1 : 0.5;
    const [sx, sy] = arrows[key];
    for (const el of editable()) {
      el.x = round(el.x + sx * step);
      el.y = round(el.y + sy * step);
    }
  }
}

// ── Zoom ────────────────────────────────────────────────────
let stageObserver = null;
let pendingFit = false;
let lastStageSize = { w: 0, h: 0 };
function fitZoom() {
  const el = stageEl.value;
  if (!el) return;
  if (drag) {
    pendingFit = true;
    return;
  }
  const availW = el.clientWidth - 96;
  const availH = el.clientHeight - 96;
  const z = Math.min(availW / pageW.value, availH / pageH.value);
  zoom.value = clamp(Math.floor(z * 4) / 4, 2, 20);
}
function zoomBy(dir) {
  if (drag) return;
  autoFit.value = false;
  const steps = [2, 3, 4, 5, 6, 7, 8.75, 10.5, 12.25, 14, 17.5, 20];
  const cur = zoom.value;
  const next = dir > 0 ? steps.find((s) => s > cur + 0.01) : [...steps].reverse().find((s) => s < cur - 0.01);
  if (next) zoom.value = next;
}
function onStageWheel(e) {
  if (!(e.ctrlKey || e.metaKey)) return;
  e.preventDefault();
  if (drag) return;
  autoFit.value = false;
  zoom.value = clamp(+(zoom.value * (e.deltaY < 0 ? 1.1 : 1 / 1.1)).toFixed(2), 2, 20);
}
watch([pageW, pageH], () => autoFit.value && nextTick(fitZoom));

// ── Side switching ──────────────────────────────────────────
function switchSide(side) {
  if (activeSide.value === side) return;
  if (editingId.value) finishEdit();
  activeSide.value = side;
  selectedIds.value = [];
}

// ── Library ─────────────────────────────────────────────────
function openLibrary() {
  showLibrary.value = true;
  loadDesigns(pagination.current_page);
}

async function loadDesigns(page = 1) {
  loadingDesigns.value = true;
  try {
    const res = await $api.get('/admin/card-designs', {
      params: {
        page,
        per_page: pagination.per_page,
        search: filters.search || undefined,
        status: filters.status || undefined,
        sort_by: filters.sort_by,
        sort_order: filters.sort_order,
      },
    });
    if (res?.success) {
      const payload = res.data || {};
      designs.value = payload.data || [];
      pagination.current_page = payload.current_page ?? 1;
      pagination.last_page = payload.last_page ?? 1;
      pagination.per_page = payload.per_page ?? pagination.per_page;
      pagination.total = payload.total ?? designs.value.length;
    }
  } catch (err) {
    console.error(err);
  } finally {
    loadingDesigns.value = false;
  }
}
function applyFilters() {
  pagination.current_page = 1;
  loadDesigns(1);
}
function onSearchInput() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(applyFilters, 400);
}
function toggleSortOrder() {
  filters.sort_order = filters.sort_order === 'asc' ? 'desc' : 'asc';
  applyFilters();
}
function clearFilters() {
  Object.assign(filters, { search: '', status: '', sort_by: 'updated_at', sort_order: 'desc' });
  applyFilters();
}
function changePage(page) {
  const target = clamp(page, 1, pagination.last_page || 1);
  if (target !== pagination.current_page) loadDesigns(target);
}
function changePerPage(perPage) {
  pagination.per_page = perPage;
  loadDesigns(1);
}

function guardUnsaved(action, verb) {
  if (!dirty.value) return action();
  askConfirm(
    { title: 'Discard unsaved changes?', message: `This design has changes that are not saved. ${verb} anyway?`, confirmLabel: 'Discard changes', tone: 'danger' },
    async () => action()
  );
}

function newDesign() {
  Object.assign(design, {
    id: null,
    name: '',
    card_size: '90x54',
    bleed: false,
    background_front_url: null,
    background_back_url: null,
    front_elements: [],
    back_elements: [],
    notes: '',
    is_active: true,
    template: null,
  });
  activeSide.value = 'front';
  selectedIds.value = [];
  editingId.value = null;
  nextTick(resetHistory);
}
const confirmNewDesign = () => guardUnsaved(newDesign, 'Start a new design');

// Older designs may lack ids or newer properties; fill them in.
function normaliseElements(list) {
  return (Array.isArray(list) ? list : []).map((el) => ({ ...el, id: el.id || uid(), rotation: el.rotation || 0 }));
}

function openDesign(id) {
  guardUnsaved(async () => {
    try {
      const res = await $api.get(`/admin/card-designs/${id}`);
      if (res?.success && res.data) {
        const d = res.data;
        Object.assign(design, {
          id: d.id,
          name: d.name || '',
          card_size: CARD_SIZES[d.card_size] ? d.card_size : '90x54',
          bleed: !!d.bleed,
          background_front_url: d.background_front_url || null,
          background_back_url: d.background_back_url || null,
          front_elements: normaliseElements(d.front_elements),
          back_elements: normaliseElements(d.back_elements),
          notes: d.notes || '',
          is_active: d.is_active !== false,
          template: d.template ? { id: d.template.id, name: d.template.name } : null,
        });
        lastSyncedSnapshot = null; // first save after opening re-renders the template
        ensureCardFonts([...design.front_elements, ...design.back_elements].map((e) => e.fontFamily).filter(Boolean));
        activeSide.value = 'front';
        selectedIds.value = [];
        editingId.value = null;
        showLibrary.value = false;
        nextTick(resetHistory);
      }
    } catch (err) {
      console.error(err);
      $toast.error('Failed to open design');
    }
  }, 'Open another design');
}

// Returns true when saved. `sync: false` skips re-rendering the linked template.
async function saveDesign({ sync = true } = {}) {
  if (saving.value) return false;
  if (!design.name.trim()) {
    $toast.error('Please name the design first');
    document.querySelector('.cd-name')?.focus();
    return false;
  }
  saving.value = true;
  commitHistory();
  const payload = {
    name: design.name.trim(),
    card_size: design.card_size,
    bleed: design.bleed,
    background_front_url: design.background_front_url,
    background_back_url: design.background_back_url,
    front_elements: toRaw(design.front_elements),
    back_elements: toRaw(design.back_elements),
    notes: design.notes,
    is_active: design.is_active,
  };
  try {
    if (design.id) {
      const res = await $api.put(`/admin/card-designs/${design.id}`, payload);
      if (res?.success) $toast.success('Design updated');
    } else {
      const res = await $api.post('/admin/card-designs', payload);
      if (res?.success) {
        design.id = res.data?.id ?? null;
        $toast.success('Design saved');
      }
    }
    savedSnapshot.value = history.stack[history.index];
    savedMeta.value = metaSnapshot();
    if (showLibrary.value) loadDesigns(pagination.current_page);
    saving.value = false;
    if (sync && autoSync.value) await syncLinkedTemplate();
    return true;
  } catch (err) {
    console.error(err);
    $toast.error(err?.data?.message || 'Failed to save design');
    return false;
  } finally {
    saving.value = false;
  }
}

function deleteDesign(d) {
  askConfirm(
    { title: 'Delete design', message: `Delete design "${d.name}"? This action cannot be undone.`, confirmLabel: 'Delete', tone: 'danger' },
    async () => {
      try {
        await $api.delete(`/admin/card-designs/${d.id}`);
        if (design.id === d.id) newDesign();
        const back = pagination.current_page > 1 && designs.value.length === 1;
        await loadDesigns(back ? pagination.current_page - 1 : pagination.current_page);
        $toast.success('Design deleted');
      } catch (err) {
        console.error(err);
        $toast.error('Failed to delete design');
      }
    }
  );
}

// ── Rendering (PDF + template) ──────────────────────────────
async function urlToDataURL(url) {
  if (!url) return null;
  if (url.startsWith('data:')) return url;
  try {
    const img = await loadImage(url);
    const c = document.createElement('canvas');
    c.width = img.naturalWidth || 600;
    c.height = img.naturalHeight || 400;
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    return c.toDataURL('image/png');
  } catch (_) {
    // Storage images carry no CORS headers, so canvas pixel access is blocked
    // cross-origin. Fetch the bytes through the CORS-enabled API instead.
    const blob = await $api.get('/admin/card-designs/background-media', { params: { url }, responseType: 'blob' });
    return fileToDataURL(new File([blob], 'img.png', { type: blob.type || 'image/png' }));
  }
}

function roundRectPath(ctx, x, y, w, h, r) {
  r = Math.max(0, Math.min(r, w / 2, h / 2));
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

function drawFit(ctx, img, dx, dy, dw, dh, fit) {
  if (fit === 'fill') return ctx.drawImage(img, dx, dy, dw, dh);
  const ir = img.width / img.height;
  const r = dw / dh;
  if (fit === 'cover') {
    let sx, sy, sw, sh;
    if (ir > r) (sh = img.height), (sw = sh * r), (sx = (img.width - sw) / 2), (sy = 0);
    else (sw = img.width), (sh = sw / r), (sx = 0), (sy = (img.height - sh) / 2);
    return ctx.drawImage(img, sx, sy, sw, sh, dx, dy, dw, dh);
  }
  // contain, centred — matches CSS object-fit: contain
  let w = dw;
  let h = dw / ir;
  if (h > dh) (h = dh), (w = dh * ir);
  ctx.drawImage(img, dx + (dw - w) / 2, dy + (dh - h) / 2, w, h);
}

// Draw a non-text element, rotated about its centre.
async function drawShape(ctx, el, pxPerMm, offsetMm) {
  const w = el.w * pxPerMm;
  const h = el.h * pxPerMm;
  ctx.save();
  ctx.translate((el.x + offsetMm) * pxPerMm + w / 2, (el.y + offsetMm) * pxPerMm + h / 2);
  if (el.rotation) ctx.rotate((el.rotation * Math.PI) / 180);
  ctx.globalAlpha = el.opacity ?? 1;
  try {
    if (el.type === 'rect') {
      ctx.fillStyle = el.fill || '#000000';
      if (el.shape === 'circle') {
        ctx.beginPath();
        ctx.ellipse(0, 0, w / 2, h / 2, 0, 0, Math.PI * 2);
      } else roundRectPath(ctx, -w / 2, -h / 2, w, h, (el.borderRadius || 0) * pxPerMm);
      ctx.fill();
      if (el.borderWidth) {
        ctx.lineWidth = Math.max(el.borderWidth * pxPerMm, 1);
        ctx.strokeStyle = el.borderColor || '#000000';
        ctx.stroke();
      }
    } else if (el.type === 'image' && (el.src || el.field === 'logo')) {
      // A customer-logo slot prints the system logo in the PDF proof.
      const img = await loadImage(await urlToDataURL(el.src || SAMPLE_LOGO_URL));
      if (el.radius) {
        roundRectPath(ctx, -w / 2, -h / 2, w, h, el.radius * pxPerMm);
        ctx.clip();
      }
      drawFit(ctx, img, -w / 2, -h / 2, w, h, el.fit || 'contain');
    } else if (el.type === 'qr') {
      ctx.globalAlpha = 1;
      const img = await loadImage(await urlToDataURL(qrUrl(el)));
      ctx.drawImage(img, -w / 2, -h / 2, w, h);
    }
  } catch (err) {
    console.warn(`Render skipped ${el.type} element`, err);
  }
  ctx.restore();
}

// Render one side to a canvas. `withBleed` draws the full print page;
// otherwise it is trimmed to the card. `includeBound` draws customer-data
// elements with their sample text (PDF proof) instead of skipping them
// (template artwork, where they are drawn live).
async function renderSide(side, { pxPerMm, withBleed, includeBound }) {
  const b = design.bleed ? BLEED_MM : 0;
  const off = withBleed ? b : 0;
  const wMm = cardSize.value.w + off * 2;
  const hMm = cardSize.value.h + off * 2;
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(wMm * pxPerMm);
  canvas.height = Math.round(hMm * pxPerMm);
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  const bgUrl = design[`background_${side}_url`];
  if (bgUrl) {
    try {
      const bgImg = await loadImage(await urlToDataURL(bgUrl));
      const pw = (cardSize.value.w + b * 2) * pxPerMm;
      const ph = (cardSize.value.h + b * 2) * pxPerMm;
      drawFit(ctx, bgImg, (off - b) * pxPerMm, (off - b) * pxPerMm, pw, ph, 'cover');
    } catch (err) {
      console.warn('Background render skipped', err);
    }
  }

  const els = (design[`${side}_elements`] || []).filter((el) => !el.hidden && (includeBound || !el.field));
  await loadFontsFor(els);
  for (const el of els) {
    if (el.type === 'text') drawTextOnCanvas(ctx, el, { pxPerMm, offsetMm: off });
    else await drawShape(ctx, el, pxPerMm, off);
  }
  return canvas;
}

function sideHasContent(side) {
  return (design[`${side}_elements`] || []).some((e) => !e.hidden) || !!design[`background_${side}_url`];
}

async function exportPdf() {
  if (!design.name.trim()) {
    $toast.error('Please name the design before exporting');
    return;
  }
  exporting.value = true;
  try {
    const { jsPDF } = await import('jspdf');
    const b = design.bleed ? BLEED_MM : 0;
    const pw = cardSize.value.w + b * 2;
    const ph = cardSize.value.h + b * 2;
    const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: [pw, ph] });
    const sides = ['front', 'back'].filter(sideHasContent);
    const used = sides.length ? sides : ['front'];
    for (let i = 0; i < used.length; i++) {
      if (i > 0) doc.addPage([pw, ph], 'landscape');
      const canvas = await renderSide(used[i], { pxPerMm: PDF_PX_PER_MM, withBleed: true, includeBound: true });
      doc.addImage(canvas.toDataURL('image/png'), 'PNG', 0, 0, pw, ph, undefined, 'FAST');
    }
    const safe = design.name.trim().replace(/[^a-z0-9\-_]+/gi, '-').toLowerCase();
    doc.save(`${safe || 'business-card'}.pdf`);
    $toast.success('PDF exported');
  } catch (err) {
    console.error(err);
    $toast.error('Failed to export PDF');
  } finally {
    exporting.value = false;
  }
}

// ── Save as Template ────────────────────────────────────────
function openTemplateModal() {
  if (!design.name.trim()) {
    $toast.error('Please name the design first');
    return;
  }
  Object.assign(templateForm, { mode: 'new', existingId: '', name: design.name.trim(), description: '', category: 'business', planTypes: ['business'] });
  showTemplateModal.value = true;
  loadTemplateOptions();
}

const templateOptions = ref([]);
async function loadTemplateOptions() {
  try {
    const res = await $api.get('/admin/card-templates');
    if (res?.success) templateOptions.value = (res.data || []).map((t) => ({ id: t.id, name: t.name, card_design_id: t.card_design_id }));
  } catch (err) {
    console.error(err);
  }
}
function closeTemplateModal() {
  if (!promoting.value) showTemplateModal.value = false;
}
const canvasToBlob = (canvas) => new Promise((r) => canvas.toBlob(r, 'image/png'));

// Data-bound elements of one side, positioned in mm relative to the trim edge.
function boundLayout(side) {
  return (design[`${side}_elements`] || [])
    .filter((el) => el.field && !el.hidden)
    .map((el) => {
      const base = { field: el.field, type: el.type, x: el.x, y: el.y, w: el.w, h: el.h, rotation: el.rotation || 0 };
      if (el.type === 'text') {
        return {
          ...base,
          fontFamily: el.fontFamily,
          fontSize: el.fontSize,
          fontWeight: el.fontWeight,
          fontStyle: el.fontStyle || 'normal',
          underline: !!el.underline,
          strike: !!el.strike,
          uppercase: !!el.uppercase,
          letterSpacing: el.letterSpacing || 0,
          valign: el.valign || 'top',
          color: el.color,
          align: el.align,
          lineHeight: el.lineHeight || 1.2,
          opacity: el.opacity ?? 1,
        };
      }
      if (el.type === 'qr') return { ...base, qrColor: el.qrColor || '#000000', qrBg: el.qrBg || '#ffffff' };
      return { ...base, fit: el.fit || 'contain', opacity: el.opacity ?? 1 };
    });
}

// Artwork + live-data layout for a template, rendered from the design.
async function templateArtwork() {
  const opts = { pxPerMm: TEMPLATE_PX_PER_MM, withBleed: false, includeBound: false };
  const fd = new FormData();
  fd.append('front_image', await canvasToBlob(await renderSide('front', opts)), 'front.png');
  if (sideHasContent('back')) fd.append('back_image', await canvasToBlob(await renderSide('back', opts)), 'back.png');
  else fd.append('clear_back', '1');
  fd.append('card_size', design.card_size);
  fd.append('front_layout', JSON.stringify(boundLayout('front')));
  fd.append('back_layout', JSON.stringify(boundLayout('back')));
  return fd;
}

// Multipart PUT goes as POST + _method so PHP parses the uploaded files.
async function putTemplate(id, fd) {
  fd.append('_method', 'PUT');
  return $api.post(`/admin/card-templates/${id}`, fd);
}

async function promoteToTemplate() {
  const linkExisting = templateForm.mode === 'existing';
  if (linkExisting && !templateForm.existingId) return $toast.error('Pick the template to replace');
  if (!linkExisting && !templateForm.name.trim()) return $toast.error('Please enter a template name');
  if (!linkExisting && !templateForm.planTypes.length) return $toast.error('Select at least one plan');
  promoting.value = true;
  try {
    // The link needs a saved design, and the template should match what is saved.
    if (!design.id || dirty.value) {
      const ok = await saveDesign({ sync: false });
      if (!ok) return;
    }
    const fd = await templateArtwork();
    fd.append('card_design_id', String(design.id));
    let res;
    if (linkExisting) {
      res = await putTemplate(templateForm.existingId, fd);
    } else {
      fd.append('name', templateForm.name.trim());
      fd.append('description', templateForm.description.trim());
      fd.append('category', templateForm.category);
      templateForm.planTypes.forEach((p) => fd.append('plan_types[]', p));
      res = await $api.post('/admin/card-templates', fd);
    }
    if (res?.success) {
      design.template = { id: res.data?.id, name: res.data?.name };
      lastSyncedSnapshot = history.stack[history.index];
      $toast.success(linkExisting ? `Template "${res.data?.name}" replaced and linked` : 'Template created and linked');
      showTemplateModal.value = false;
    } else $toast.error(res?.message || 'Failed to save template');
  } catch (err) {
    console.error(err);
    $toast.error(err?.data?.message || 'Failed to save template');
  } finally {
    promoting.value = false;
  }
}

// ── Linked template sync ────────────────────────────────────
// A design can drive one card template. Saving the design re-renders that
// template, so admins never have to "Save as template" again. Cards already
// ordered are unaffected: orders keep a snapshot of the template's images.
const autoSync = ref(true);
const syncingTemplate = ref(false);
let lastSyncedSnapshot = null;

async function syncLinkedTemplate({ force = false } = {}) {
  if (!design.template?.id || !design.id) return;
  const snap = history.stack[history.index];
  if (!force && snap === lastSyncedSnapshot) return; // only name/notes changed
  syncingTemplate.value = true;
  try {
    const res = await putTemplate(design.template.id, await templateArtwork());
    if (res?.success) {
      lastSyncedSnapshot = snap;
      design.template.name = res.data?.name || design.template.name;
      $toast.success(`Template "${design.template.name}" updated`);
    } else $toast.error(res?.message || 'Design saved, but the template did not update');
  } catch (err) {
    console.error(err);
    $toast.error('Design saved, but the template did not update');
  } finally {
    syncingTemplate.value = false;
  }
}

async function saveAndSyncNow() {
  if (dirty.value || !design.id) {
    const ok = await saveDesign({ sync: false });
    if (!ok) return;
  }
  await syncLinkedTemplate({ force: true });
}

function unlinkTemplate() {
  const t = design.template;
  if (!t) return;
  askConfirm(
    {
      title: 'Unlink template',
      message: `"${t.name}" stays published as it is now, but will no longer update when you save this design.`,
      confirmLabel: 'Unlink',
    },
    async () => {
      try {
        const fd = new FormData();
        fd.append('card_design_id', '');
        await putTemplate(t.id, fd);
        design.template = null;
        $toast.success('Template unlinked');
      } catch (err) {
        console.error(err);
        $toast.error('Failed to unlink template');
      }
    }
  );
}

watch(autoSync, (v) => {
  try {
    localStorage.setItem('nfcgo-designer-autosync', v ? '1' : '0');
  } catch {}
});

// ── Lifecycle ───────────────────────────────────────────────
function onBeforeUnload(e) {
  if (!dirty.value) return;
  e.preventDefault();
  e.returnValue = '';
}
function onWindowPointerDown(e) {
  if (menu.value && !e.target.closest?.('.cd-menu')) menu.value = null;
}

onBeforeRouteLeave(() => {
  if (dirty.value && !window.confirm('This design has unsaved changes. Leave anyway?')) return false;
});

onMounted(() => {
  window.addEventListener('keydown', onKeyDown);
  window.addEventListener('copy', onCopy);
  window.addEventListener('cut', onCut);
  window.addEventListener('paste', onPaste);
  window.addEventListener('beforeunload', onBeforeUnload);
  window.addEventListener('pointerdown', onWindowPointerDown, true);
  document.addEventListener('selectionchange', onSelectionChange);
  if (typeof ResizeObserver !== 'undefined' && stageEl.value) {
    // Refit only on a real size change; small toolbar/status changes and
    // sub-pixel jitter used to re-zoom the canvas under the pointer.
    stageObserver = new ResizeObserver(([entry]) => {
      const { width, height } = entry.contentRect;
      stageSize.value = { w: width, h: height };
      if (Math.abs(width - lastStageSize.w) < 24 && Math.abs(height - lastStageSize.h) < 24) return;
      lastStageSize = { w: width, h: height };
      if (autoFit.value) fitZoom();
    });
    stageObserver.observe(stageEl.value);
  }
  fitZoom();
  resetHistory();
  try {
    autoSync.value = localStorage.getItem('nfcgo-designer-autosync') !== '0';
  } catch {}
  loadDesigns();
});

onBeforeUnmount(() => {
  stageObserver?.disconnect();
  window.removeEventListener('keydown', onKeyDown);
  window.removeEventListener('copy', onCopy);
  window.removeEventListener('cut', onCut);
  window.removeEventListener('paste', onPaste);
  window.removeEventListener('beforeunload', onBeforeUnload);
  window.removeEventListener('pointerdown', onWindowPointerDown, true);
  document.removeEventListener('selectionchange', onSelectionChange);
  window.removeEventListener('pointermove', onPointerMove);
  window.removeEventListener('pointerup', onPointerUp);
  clearTimeout(searchTimer);
  clearTimeout(historyTimer);
});
</script>

<style scoped>
.cd {
  --cd-sel: #2f6fed;
  --cd-guide: #e0457b;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

/* top bar */
.cd-top {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 1rem;
  padding: 0.6rem 0.9rem;
  border: 1px solid var(--admin-border);
  border-radius: var(--admin-radius);
  background: var(--admin-surface);
  box-shadow: var(--admin-shadow-sm);
}
.cd-badge {
  display: inline-flex;
  height: 2.4rem;
  width: 2.4rem;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 0.7rem;
  background: var(--admin-ink);
  color: var(--admin-brass-soft);
}
.cd-eyebrow {
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--admin-brass-deep);
}
.cd-name {
  width: min(26rem, 100%);
  border: 1px solid transparent;
  border-radius: 0.45rem;
  background: transparent;
  padding: 0.05rem 0.35rem;
  margin-left: -0.35rem;
  font-size: 1.05rem;
  font-weight: 650;
  color: var(--admin-text);
}
.cd-name:hover { border-color: var(--admin-border); }
.cd-name:focus { outline: none; border-color: var(--admin-brass); background: #fff; box-shadow: 0 0 0 3px rgba(194, 160, 104, 0.18); }
.cd-state {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  white-space: nowrap;
  font-size: 12px;
  color: var(--admin-text-3);
}
.cd-state-dot { height: 0.45rem; width: 0.45rem; border-radius: 9999px; background: #34a36b; }
.cd-state.is-dirty { color: #a8650f; }
.cd-state.is-dirty .cd-state-dot { background: #e39a2c; }

/* shell */
.cd-shell {
  display: grid;
  grid-template-columns: 15.5rem minmax(0, 1fr) 17.5rem;
  gap: 0.75rem;
  height: max(640px, calc(100vh - 12.5rem));
}
@media (max-width: 1279px) {
  .cd-shell { grid-template-columns: 14rem minmax(0, 1fr) 16rem; }
}
@media (max-width: 1023px) {
  .cd-shell { grid-template-columns: 1fr; height: auto; }
  .cd-center { min-height: 560px; }
}
.cd-panel {
  display: flex;
  min-height: 0;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--admin-border);
  border-radius: var(--admin-radius);
  background: var(--admin-surface);
}
.cd-scroll { flex: 1; min-height: 0; overflow-y: auto; padding: 0.9rem; }
.cd-tabs { display: flex; gap: 0.15rem; padding: 0.35rem; border-bottom: 1px solid var(--admin-border); background: var(--admin-paper); }
.cd-tab {
  display: inline-flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
  border-radius: 0.55rem;
  padding: 0.45rem 0.25rem;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--admin-text-2);
}
.cd-tab:hover { color: var(--admin-text); }
.cd-tab.is-active { background: #fff; color: var(--admin-text); box-shadow: var(--admin-shadow-sm); }

.cd-h {
  margin-bottom: 0.5rem;
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--admin-text-3);
}
.cd-hint { margin-top: 0.4rem; font-size: 11.5px; line-height: 1.45; color: var(--admin-text-3); }
.cd-label { display: block; margin-bottom: 0.25rem; font-size: 11.5px; font-weight: 600; color: var(--admin-text-2); }
.cd-empty { padding: 1rem 0; text-align: center; font-size: 12.5px; color: var(--admin-text-3); }

.cd-tile {
  display: flex;
  cursor: grab;
  flex-direction: column;
  align-items: center;
  gap: 0.3rem;
  border: 1px solid var(--admin-border);
  border-radius: 0.65rem;
  padding: 0.65rem 0.2rem;
  font-size: 11px;
  color: var(--admin-text-2);
  transition: all 0.12s;
}
.cd-tile :deep(svg) { color: var(--admin-brass-deep); }
.cd-tile:hover { border-color: var(--admin-brass); background: #fbf8f1; color: var(--admin-text); transform: translateY(-1px); }

.cd-row {
  display: flex;
  cursor: grab;
  align-items: center;
  gap: 0.5rem;
  border: 1px solid var(--admin-border);
  border-radius: 0.55rem;
  padding: 0.45rem 0.6rem;
  text-align: left;
  font-size: 12.5px;
  color: var(--admin-text);
  transition: all 0.12s;
}
.cd-row > :deep(svg:first-child) { color: var(--admin-brass-deep); }
.cd-row:hover { border-color: var(--admin-brass); background: #fbf8f1; }
.cd-row.is-on { border-color: #bfe3cf; background: #f1faf5; }

.cd-layout {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  border: 1px solid var(--admin-border);
  border-radius: 0.6rem;
  padding: 0.4rem;
  font-size: 11.5px;
  font-weight: 600;
  color: var(--admin-text-2);
}
.cd-layout:hover { border-color: var(--admin-brass); color: var(--admin-text); }

.cd-layer {
  display: flex;
  cursor: pointer;
  align-items: center;
  gap: 0.4rem;
  border: 1px solid transparent;
  border-radius: 0.5rem;
  padding: 0.35rem 0.4rem;
  font-size: 12.5px;
  color: var(--admin-text);
}
.cd-layer:hover { background: var(--admin-paper); }
.cd-layer.is-selected { border-color: color-mix(in srgb, var(--cd-sel) 40%, transparent); background: color-mix(in srgb, var(--cd-sel) 8%, #fff); }
.cd-layer.is-hidden { opacity: 0.5; }
.cd-layer.is-drop { box-shadow: inset 0 2px 0 var(--cd-sel); }
.cd-layer-input { flex: 1; min-width: 0; border: 1px solid var(--cd-sel); border-radius: 0.3rem; padding: 0 0.3rem; font-size: 12.5px; }
.cd-mini { display: inline-flex; height: 1.5rem; width: 1.5rem; align-items: center; justify-content: center; border-radius: 0.35rem; color: var(--admin-text-2); }
.cd-mini:hover { background: #fff; color: var(--admin-text); }
.cd-chip { border-radius: 9999px; background: var(--admin-paper); padding: 0.05rem 0.4rem; font-size: 10px; font-weight: 600; color: var(--admin-text-2); }

.cd-drop {
  display: flex;
  width: 100%;
  flex-direction: column;
  align-items: center;
  gap: 0.3rem;
  border: 2px dashed var(--admin-border-strong);
  border-radius: 0.7rem;
  padding: 1.1rem 0.5rem;
  font-size: 12.5px;
  color: var(--admin-text-2);
}
.cd-drop:hover { border-color: var(--admin-brass); }
.cd-swatch { position: relative; display: inline-flex; height: 1.5rem; width: 1.5rem; cursor: pointer; align-items: center; justify-content: center; border-radius: 9999px; box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.12); }
.cd-swatch:hover { transform: scale(1.1); }
.cd-swatch.is-on { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--cd-sel); }
.cd-swatch--custom { background: conic-gradient(#f43f5e, #f59e0b, #22c55e, #3b82f6, #a855f7, #f43f5e); color: #fff; }

.cd-input {
  display: block;
  height: 2.1rem;
  border: 1px solid var(--admin-border);
  border-radius: 0.55rem;
  background: #fff;
  padding: 0 0.6rem;
  font-size: 13px;
  color: var(--admin-text);
}
.cd-input:focus { outline: none; border-color: var(--admin-brass); box-shadow: 0 0 0 3px rgba(194, 160, 104, 0.18); }
.cd-input:not(.cd-input--sm):not(.w-auto) { width: 100%; }
.cd-input--sm { height: 1.85rem; padding: 0 0.45rem; font-size: 12.5px; }

/* centre */
.cd-center {
  display: flex;
  min-width: 0;
  min-height: 0;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--admin-border);
  border-radius: var(--admin-radius);
  background: var(--admin-surface);
}
.cd-bar {
  display: flex;
  min-height: 2.9rem;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
  border-bottom: 1px solid var(--admin-border);
  padding: 0.4rem 0.6rem;
}
.cd-bar--context { flex-wrap: nowrap; gap: 0.15rem; overflow-x: auto; background: #fcfbf8; scrollbar-width: thin; }
.cd-bar--context > * { flex-shrink: 0; }
.cd-seg { display: inline-flex; gap: 0.1rem; border-radius: 0.6rem; background: var(--admin-paper); padding: 0.2rem; }
.cd-seg button { display: inline-flex; align-items: center; gap: 0.35rem; border-radius: 0.45rem; padding: 0.3rem 0.75rem; font-size: 12.5px; font-weight: 600; color: var(--admin-text-2); }
.cd-seg button.is-active { background: var(--admin-ink); color: #fff; }
.cd-seg button:disabled { opacity: 0.4; cursor: not-allowed; }
.cd-seg--xs button { padding: 0.2rem 0.5rem; font-size: 11.5px; }
.cd-seg--xs button.is-active { background: #fff; color: var(--admin-text); box-shadow: var(--admin-shadow-sm); }
.cd-count { border-radius: 9999px; background: rgba(0, 0, 0, 0.08); padding: 0 0.35rem; font-size: 10.5px; }
.is-active .cd-count { background: rgba(255, 255, 255, 0.18); }
.cd-tool {
  position: relative;
  display: inline-flex;
  height: 2rem;
  min-width: 2rem;
  align-items: center;
  justify-content: center;
  border-radius: 0.5rem;
  color: var(--admin-text-2);
  cursor: pointer;
}
.cd-tool:hover:not(:disabled) { background: var(--admin-paper); color: var(--admin-text); }
.cd-tool:disabled { opacity: 0.35; cursor: not-allowed; }
.cd-tool.is-on { background: color-mix(in srgb, var(--admin-brass) 22%, #fff); color: var(--admin-brass-ink); }
.cd-sep { margin: 0 0.2rem; height: 1.25rem; width: 1px; background: var(--admin-border); }
.cd-zoom { min-width: 3.4rem; border-radius: 0.45rem; padding: 0.25rem 0.3rem; font-size: 12px; font-weight: 600; color: var(--admin-text); }
.cd-zoom:hover { background: var(--admin-paper); }
.cd-color { flex-direction: column; gap: 0; }
.cd-color-bar { position: absolute; bottom: 0.3rem; left: 0.5rem; right: 0.5rem; height: 3px; border-radius: 2px; box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.15); }
.cd-stepper { display: inline-flex; height: 1.85rem; align-items: stretch; overflow: hidden; border: 1px solid var(--admin-border); border-radius: 0.5rem; background: #fff; }
.cd-stepper button { width: 1.5rem; color: var(--admin-text-2); }
.cd-stepper button:hover { background: var(--admin-paper); }
.cd-stepper input { width: 2.6rem; border: 0; border-inline: 1px solid var(--admin-border); padding: 0; text-align: center; font-size: 12.5px; -moz-appearance: textfield; }
.cd-stepper input::-webkit-inner-spin-button { display: none; }
.cd-stepper input:focus { outline: none; box-shadow: none; }

.cd-stage {
  position: relative;
  display: flex;
  flex: 1;
  min-height: 0;
  overflow: auto;
  padding: 48px;
  background-color: #eceae4;
  background-image: radial-gradient(rgba(23, 29, 43, 0.12) 1px, transparent 1px);
  background-size: 16px 16px;
  touch-action: none;
  /* Reserve the scrollbar space when zoomed in, so a scrollbar appearing never
     re-centres (moves) the page. */
  scrollbar-gutter: stable both-edges;
}
/* Whole page visible: no scrolling at all; overlays may overflow the padding. */
.cd-stage.is-fit { overflow: hidden; scrollbar-gutter: auto; }
.cd-stage.is-dropping { box-shadow: inset 0 0 0 3px color-mix(in srgb, var(--cd-sel) 45%, transparent); }
.cd-page {
  position: relative;
  margin: auto;
  flex-shrink: 0;
  background: #fff;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08), 0 18px 40px -18px rgba(23, 29, 43, 0.45);
}
.cd-bg { pointer-events: none; position: absolute; inset: 0; height: 100%; width: 100%; object-fit: cover; user-select: none; }
.cd-clip { position: absolute; inset: 0; overflow: hidden; }
.cd-trim { position: absolute; }
.cd-overlay { pointer-events: none; z-index: 10; }
.cd-el { position: absolute; cursor: move; user-select: none; }
.cd-el:hover:not(.is-editing):not(.is-locked) { outline: 1px solid color-mix(in srgb, var(--cd-sel) 55%, transparent); }
.cd-el.is-locked { pointer-events: none; }
.cd-el.is-editing { cursor: text; user-select: text; z-index: 5; outline: 1.5px solid var(--cd-sel); }
.cd-editor { height: 100%; width: 100%; outline: none; cursor: text; }
.cd-editor:deep(*) { cursor: text; }
.cd-placeholder {
  display: flex;
  height: 100%;
  width: 100%;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.15rem;
  border: 1px dashed #b9b2a3;
  background: repeating-linear-gradient(45deg, #f3f0ea, #f3f0ea 6px, #ebe7de 6px, #ebe7de 12px);
  font-size: 9px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: #8f887a;
}
.cd-placeholder.is-logo { border-color: var(--admin-brass); background: #fbf6ea; color: var(--admin-brass-deep); }
.cd-field-tag {
  pointer-events: none;
  position: absolute;
  white-space: nowrap;
  border-radius: 3px;
  background: var(--admin-brass);
  padding: 0 4px;
  font-size: 9px;
  font-weight: 700;
  line-height: 13px;
  color: #fff;
  opacity: 0.9;
}

.cd-sel { pointer-events: none; position: absolute; z-index: 10; outline: 1.5px solid var(--cd-sel); }
.cd-sel.is-locked { outline-style: dashed; outline-color: #9c988f; }
.cd-group { pointer-events: none; position: absolute; z-index: 9; outline: 1px dashed var(--cd-sel); }
.cd-handle {
  pointer-events: auto;
  position: absolute;
  height: 9px;
  width: 9px;
  border: 1.5px solid var(--cd-sel);
  border-radius: 2px;
  background: #fff;
  transform: translate(-50%, -50%);
}
.cd-handle--nw { left: 0; top: 0; }
.cd-handle--n { left: 50%; top: 0; }
.cd-handle--ne { left: 100%; top: 0; }
.cd-handle--e { left: 100%; top: 50%; }
.cd-handle--se { left: 100%; top: 100%; }
.cd-handle--s { left: 50%; top: 100%; }
.cd-handle--sw { left: 0; top: 100%; }
.cd-handle--w { left: 0; top: 50%; }
.cd-handle--n, .cd-handle--s { width: 14px; height: 6px; border-radius: 3px; }
.cd-handle--e, .cd-handle--w { width: 6px; height: 14px; border-radius: 3px; }
.cd-rotate {
  pointer-events: auto;
  position: absolute;
  left: 50%;
  top: -26px;
  display: inline-flex;
  height: 18px;
  width: 18px;
  cursor: grab;
  align-items: center;
  justify-content: center;
  border: 1.5px solid var(--cd-sel);
  border-radius: 9999px;
  background: #fff;
  color: var(--cd-sel);
  transform: translateX(-50%);
}
.cd-live {
  pointer-events: none;
  position: absolute;
  z-index: 12;
  transform: translateX(-50%);
  white-space: nowrap;
  border-radius: 0.35rem;
  background: var(--cd-sel);
  padding: 0.1rem 0.4rem;
  font-size: 11px;
  font-weight: 600;
  color: #fff;
}
.cd-guide { pointer-events: none; position: absolute; z-index: 11; background: var(--cd-guide); }
.cd-guide.is-v { width: 1px; transform: translateX(-0.5px); }
.cd-guide.is-h { height: 1px; transform: translateY(-0.5px); }
.cd-marquee { pointer-events: none; position: absolute; z-index: 12; border: 1px solid var(--cd-sel); background: color-mix(in srgb, var(--cd-sel) 10%, transparent); }
.cd-grid {
  pointer-events: none;
  position: absolute;
  inset: 0;
  background-image: linear-gradient(to right, rgba(47, 111, 237, 0.13) 1px, transparent 1px), linear-gradient(to bottom, rgba(47, 111, 237, 0.13) 1px, transparent 1px);
}
.cd-trimline { pointer-events: none; position: absolute; border: 1px dashed rgba(224, 69, 123, 0.7); }
.cd-safe { pointer-events: none; position: absolute; border: 1px dashed rgba(47, 111, 237, 0.35); }

.cd-status {
  display: flex;
  height: 2rem;
  flex-shrink: 0;
  overflow: hidden;
  white-space: nowrap;
  align-items: center;
  gap: 1rem;
  border-top: 1px solid var(--admin-border);
  padding: 0 0.8rem;
  font-size: 11.5px;
  color: var(--admin-text-3);
  font-variant-numeric: tabular-nums;
}

.cd-status > span { overflow: hidden; text-overflow: ellipsis; }
.cd-status-xy { min-width: 8.5rem; }

/* inspector */
.cd-empty-state { display: flex; flex-direction: column; align-items: center; gap: 0.35rem; padding: 1.5rem 0.5rem 0.5rem; text-align: center; font-size: 12.5px; color: var(--admin-text-3); }
.cd-stat { border: 1px solid var(--admin-border); border-radius: 0.55rem; padding: 0.5rem 0.6rem; color: var(--admin-text-2); }
.cd-stat b { display: block; font-size: 1.1rem; color: var(--admin-text); }
.cd-align-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0.25rem; }
.cd-align-grid button { display: inline-flex; height: 2rem; align-items: center; justify-content: center; border: 1px solid var(--admin-border); border-radius: 0.45rem; color: var(--admin-text-2); }
.cd-align-grid button:hover { border-color: var(--admin-brass); background: #fbf8f1; color: var(--admin-text); }
.cd-btn {
  display: inline-flex;
  height: 2rem;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
  border: 1px solid var(--admin-border);
  border-radius: 0.5rem;
  padding: 0 0.5rem;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  color: var(--admin-text-2);
}
.cd-btn:hover:not(:disabled) { border-color: var(--admin-brass); background: #fbf8f1; color: var(--admin-text); }
.cd-btn:disabled { opacity: 0.4; cursor: not-allowed; }
.cd-btn.is-on { border-color: var(--admin-brass); background: color-mix(in srgb, var(--admin-brass) 14%, #fff); color: var(--admin-brass-ink); }
.cd-btn--icon { padding: 0; }
.cd-num { display: flex; align-items: center; overflow: hidden; border: 1px solid var(--admin-border); border-radius: 0.5rem; background: #fff; }
.cd-num:focus-within { border-color: var(--admin-brass); box-shadow: 0 0 0 3px rgba(194, 160, 104, 0.18); }
.cd-num span { width: 1.6rem; flex-shrink: 0; text-align: center; font-size: 11px; font-weight: 700; color: var(--admin-text-3); }
.cd-num input { height: 1.9rem; min-width: 0; flex: 1; border: 0; padding: 0 0.4rem 0 0; font-size: 12.5px; font-variant-numeric: tabular-nums; }
.cd-num input:focus { outline: none; box-shadow: none; }
.cd-colorfield { display: flex; height: 2rem; align-items: center; justify-content: space-between; gap: 0.4rem; border: 1px solid var(--admin-border); border-radius: 0.5rem; padding: 0 0.25rem 0 0.6rem; font-size: 12px; color: var(--admin-text-2); }
.cd-colorfield input { height: 1.5rem; width: 2rem; cursor: pointer; border: 0; background: none; padding: 0; }

/* context menu */
.cd-menu {
  position: fixed;
  z-index: 80;
  width: 14rem;
  overflow: hidden;
  border: 1px solid var(--admin-border);
  border-radius: 0.7rem;
  background: #fff;
  padding: 0.3rem;
  box-shadow: var(--admin-shadow-lg);
}
.cd-menu button { display: flex; width: 100%; align-items: center; gap: 0.55rem; border-radius: 0.45rem; padding: 0.38rem 0.55rem; text-align: left; font-size: 12.5px; color: var(--admin-text); }
.cd-menu button:hover:not(:disabled) { background: var(--admin-paper); }
.cd-menu button:disabled { opacity: 0.4; }
.cd-menu button.is-danger { color: #b42318; }
.cd-menu kbd { font-family: inherit; font-size: 10.5px; color: var(--admin-text-3); }
.cd-kbd { min-width: 1.5rem; border: 1px solid var(--admin-border); border-bottom-width: 2px; border-radius: 0.35rem; background: var(--admin-paper); padding: 0.05rem 0.4rem; text-align: center; font-family: inherit; font-size: 11px; font-weight: 600; color: var(--admin-text); }

/* library drawer */
.cd-drawer { display: flex; height: 100vh; width: min(44rem, 100vw); flex-direction: column; background: #fff; box-shadow: var(--admin-shadow-lg); }
.cd-libcard { overflow: hidden; border: 1px solid var(--admin-border); border-radius: 0.8rem; transition: all 0.12s; }
.cd-libcard:hover { border-color: var(--admin-brass); box-shadow: var(--admin-shadow-md); }
.cd-libcard.is-current { border-color: var(--admin-brass); }
.cd-libthumb { position: relative; display: flex; aspect-ratio: 5 / 3; width: 100%; align-items: center; justify-content: center; overflow: hidden; background: var(--admin-paper); }
.cd-libthumb img { height: 100%; width: 100%; object-fit: cover; }
</style>
