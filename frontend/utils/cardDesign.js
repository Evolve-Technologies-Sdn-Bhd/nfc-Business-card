import { SAMPLE_LOGO_URL, SAMPLE_PROFILE_URL } from './cardSampleData';

// ── QR codes ────────────────────────────────────────────────
// A QR element is either fixed (its own `value`, baked into the template
// artwork) or bound to PROFILE_QR_FIELD, in which case every printed card
// gets a QR for that customer's own public profile.
export const QR_ENDPOINT = 'https://api.qrserver.com/v1/create-qr-code/';
export const PROFILE_QR_FIELD = 'profile_url';

export function qrImageUrl(value, { fg = '#000000', bg = '#ffffff', size = 400 } = {}) {
  const color = String(fg || '#000000').replace('#', '');
  const bgcolor = String(bg || '#ffffff').replace('#', '');
  return `${QR_ENDPOINT}?size=${size}x${size}&margin=0&color=${color}&bgcolor=${bgcolor}&data=${encodeURIComponent(value || '')}`;
}

// ── Customer text fields ────────────────────────────────────
// Link fields print without "https://" and "www." so they fit the card; every
// renderer (designer previews, customer preview, print export) goes through
// this so they all show the same text.
const LINK_FIELDS = new Set(['website', 'linkedin', 'twitter', 'facebook', 'instagram']);

export function cardFieldText(field, value) {
  if (value == null || value === '') return '';
  const text = String(value).trim();
  if (!LINK_FIELDS.has(field)) return text;
  return text.replace(/^https?:\/\//i, '').replace(/^www\./i, '').replace(/\/$/, '');
}

/** What a QR element encodes for a given card's data. */
export function qrValueFor(el, data = {}) {
  if (el?.field === PROFILE_QR_FIELD) return data?.profile_url || SAMPLE_PROFILE_URL;
  return el?.value || '';
}
// utils/cardDesign.js
// Shared maths for card text: fonts, rich text, and drawing a text element the
// same way in the DOM (designer, template previews) and on a canvas (template
// artwork, PDF export). Keeping both paths here is what makes the designer
// WYSIWYG: what the admin sees is what gets rendered.

export const PT_TO_MM = 0.352778;

// `google` is the Google Fonts css2 family spec; system fonts have none.
export const CARD_FONTS = [
  { value: 'helvetica', label: 'Helvetica', stack: 'Helvetica, Arial, sans-serif' },
  { value: 'times', label: 'Times', stack: "'Times New Roman', Times, serif" },
  { value: 'courier', label: 'Courier', stack: "'Courier New', Courier, monospace" },
  { value: 'inter', label: 'Inter', stack: "'Inter', sans-serif", google: 'Inter:wght@400;700' },
  { value: 'poppins', label: 'Poppins', stack: "'Poppins', sans-serif", google: 'Poppins:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'montserrat', label: 'Montserrat', stack: "'Montserrat', sans-serif", google: 'Montserrat:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'roboto', label: 'Roboto', stack: "'Roboto', sans-serif", google: 'Roboto:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'open-sans', label: 'Open Sans', stack: "'Open Sans', sans-serif", google: 'Open+Sans:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'raleway', label: 'Raleway', stack: "'Raleway', sans-serif", google: 'Raleway:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'outfit', label: 'Outfit', stack: "'Outfit', sans-serif", google: 'Outfit:wght@400;700' },
  { value: 'space-grotesk', label: 'Space Grotesk', stack: "'Space Grotesk', sans-serif", google: 'Space+Grotesk:wght@400;700' },
  { value: 'oswald', label: 'Oswald', stack: "'Oswald', sans-serif", google: 'Oswald:wght@400;700' },
  { value: 'playfair', label: 'Playfair Display', stack: "'Playfair Display', serif", google: 'Playfair+Display:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'lora', label: 'Lora', stack: "'Lora', serif", google: 'Lora:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'fraunces', label: 'Fraunces', stack: "'Fraunces', serif", google: 'Fraunces:ital,wght@0,400;0,700;1,400;1,700' },
  { value: 'great-vibes', label: 'Great Vibes (script)', stack: "'Great Vibes', cursive", google: 'Great+Vibes' },
];

const FONT_BY_VALUE = Object.fromEntries(CARD_FONTS.map((f) => [f.value, f]));
export const fontStack = (value) => (FONT_BY_VALUE[value] || FONT_BY_VALUE.helvetica).stack;

// Add the Google Fonts stylesheet for each web font used (once per family).
// Resolves when the stylesheets have loaded (or failed).
const fontSheets = {};
export function ensureCardFonts(values) {
  if (typeof document === 'undefined') return Promise.resolve();
  const waits = [];
  for (const v of new Set(values)) {
    const f = FONT_BY_VALUE[v];
    if (!f?.google) continue;
    if (!fontSheets[f.value]) {
      const link = document.createElement('link');
      link.id = `card-font-${f.value}`;
      link.rel = 'stylesheet';
      link.href = `https://fonts.googleapis.com/css2?family=${f.google}&display=swap`;
      fontSheets[f.value] = new Promise((resolve) => {
        link.onload = link.onerror = resolve;
      });
      document.head.appendChild(link);
    }
    waits.push(fontSheets[f.value]);
  }
  return Promise.all(waits);
}

// Wait (bounded) until the fonts the elements use can be drawn on a canvas.
export async function loadFontsFor(elements) {
  if (typeof document === 'undefined' || !document.fonts) return;
  const used = [...new Set(elements.filter((e) => e.type === 'text').map((e) => e.fontFamily || 'helvetica'))];
  const timeout = new Promise((r) => setTimeout(r, 4000));
  await Promise.race([ensureCardFonts(used), timeout]);
  const jobs = [];
  for (const v of used) {
    const f = FONT_BY_VALUE[v];
    if (!f?.google) continue;
    const family = f.stack.split(',')[0];
    for (const style of ['normal', 'italic'])
      for (const weight of [400, 700]) jobs.push(document.fonts.load(`${style} ${weight} 20px ${family}`).catch(() => {}));
  }
  await Promise.race([Promise.all(jobs), timeout]);
}

// ── Rich text ───────────────────────────────────────────────
// A text element may carry `html`: a small rich-text subset (bold, italic,
// underline, strike-through, colour) written by the inline editor. It is
// always re-serialised by `serializeRich`, so what is stored and rendered via
// v-html is our own markup, never raw editor/pasted HTML.

const baseRunStyle = (el) => ({
  bold: el.fontWeight === 'bold',
  italic: el.fontStyle === 'italic',
  underline: !!el.underline,
  strike: !!el.strike,
  color: normColor(el.color || '#1c1a15'),
});

function normColor(c) {
  if (!c) return null;
  c = String(c).trim().toLowerCase();
  const m = c.match(/^rgba?\((\d+),\s*(\d+),\s*(\d+)/);
  if (m) return '#' + [m[1], m[2], m[3]].map((n) => (+n).toString(16).padStart(2, '0')).join('');
  if (/^#[0-9a-f]{3}$/.test(c)) return '#' + c.slice(1).split('').map((x) => x + x).join('');
  if (/^#[0-9a-f]{6}$/.test(c)) return c;
  return null;
}

const BLOCK_TAGS = new Set(['DIV', 'P', 'LI', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6']);

// html → paragraphs of runs: [[{ text, bold, italic, underline, strike, color }]]
export function parseRich(html, el) {
  const base = baseRunStyle(el);
  if (typeof DOMParser === 'undefined') return plainParagraphs(stripTags(html), base);
  const doc = new DOMParser().parseFromString(`<body>${html || ''}</body>`, 'text/html');
  const paras = [[]];
  const cur = () => paras[paras.length - 1];
  const breakLine = () => paras.push([]);

  const walk = (node, style) => {
    if (node.nodeType === 3) {
      const parts = node.nodeValue.replace(/\r/g, '').split('\n');
      parts.forEach((t, i) => {
        if (i > 0) breakLine();
        if (t) cur().push({ ...style, text: t.replace(/ /g, ' ') });
      });
      return;
    }
    if (node.nodeType !== 1) return;
    const tag = node.tagName;
    if (tag === 'BR') return breakLine();
    if (tag === 'SCRIPT' || tag === 'STYLE') return;
    const s = { ...style };
    if (tag === 'B' || tag === 'STRONG') s.bold = true;
    if (tag === 'I' || tag === 'EM') s.italic = true;
    if (tag === 'U') s.underline = true;
    if (tag === 'S' || tag === 'STRIKE' || tag === 'DEL') s.strike = true;
    if (tag === 'FONT' && node.getAttribute('color')) s.color = normColor(node.getAttribute('color')) || s.color;
    const st = node.style;
    if (st) {
      const fw = st.fontWeight;
      if (fw) s.bold = fw === 'bold' || fw === 'bolder' || +fw >= 600;
      if (st.fontStyle) s.italic = st.fontStyle === 'italic' || st.fontStyle === 'oblique';
      const td = `${st.textDecorationLine || ''} ${st.textDecoration || ''}`;
      if (td.trim()) {
        if (td.includes('none')) { s.underline = false; s.strike = false; }
        if (td.includes('underline')) s.underline = true;
        if (td.includes('line-through')) s.strike = true;
      }
      if (st.color) s.color = normColor(st.color) || s.color;
    }
    const block = BLOCK_TAGS.has(tag);
    // A block starts a new line unless it is the very first content.
    if (block && (cur().length || paras.length > 1)) breakLine();
    node.childNodes.forEach((c) => walk(c, s));
    // Chrome wraps an empty line as <div><br></div>; the <br> already broke it.
    if (block && node.lastChild?.tagName === 'BR' && paras.length > 1) paras.pop();
  };
  doc.body.childNodes.forEach((n) => walk(n, base));
  return mergeRuns(paras);
}

function plainParagraphs(text, base) {
  return String(text ?? '').split('\n').map((t) => (t ? [{ ...base, text: t }] : []));
}

const stripTags = (h) => String(h || '').replace(/<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, '');

const sameStyle = (a, b) =>
  a.bold === b.bold && a.italic === b.italic && a.underline === b.underline && a.strike === b.strike && a.color === b.color;

function mergeRuns(paras) {
  return paras.map((runs) =>
    runs.reduce((out, r) => {
      const last = out[out.length - 1];
      if (last && sameStyle(last, r)) last.text += r.text;
      else out.push({ ...r });
      return out;
    }, [])
  );
}

const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

// Paragraphs → clean html. Styles are written only where a run differs from
// the element's own style, so element-level controls keep working.
export function serializeRich(paras, el) {
  const base = baseRunStyle(el);
  return paras
    .map((runs) => {
      if (!runs.length) return '<div><br></div>';
      const inner = runs
        .map((r) => {
          const css = [];
          if (r.bold !== base.bold) css.push(`font-weight:${r.bold ? 700 : 400}`);
          if (r.italic !== base.italic) css.push(`font-style:${r.italic ? 'italic' : 'normal'}`);
          if (r.underline !== base.underline || r.strike !== base.strike) {
            const d = [r.underline && 'underline', r.strike && 'line-through'].filter(Boolean).join(' ') || 'none';
            css.push(`text-decoration:${d}`);
          }
          if (r.color && r.color !== base.color) css.push(`color:${r.color}`);
          return css.length ? `<span style="${css.join(';')}">${esc(r.text)}</span>` : esc(r.text);
        })
        .join('');
      return `<div>${inner}</div>`;
    })
    .join('');
}

export const paragraphsToText = (paras) => paras.map((runs) => runs.map((r) => r.text).join('')).join('\n');

// True when the html carries any inline styling worth keeping.
export const hasInlineStyle = (paras, el) => {
  const base = baseRunStyle(el);
  return paras.some((runs) => runs.some((r) => !sameStyle(r, base)));
};

// Paragraphs for any text element: rich html when present, else plain text.
export function textParagraphs(el, textOverride) {
  if (textOverride == null && el.html) return parseRich(el.html, el);
  return plainParagraphs(textOverride ?? el.text, baseRunStyle(el));
}

// Clean, re-serialised html for v-html.
export const richHtml = (el) => serializeRich(parseRich(el.html, el), el);

// ── DOM styles ──────────────────────────────────────────────
// `unit(mm)` turns millimetres into a CSS length (px in the designer, cqw in
// the template previews), so every surface lays text out the same way.
export function textBoxCss(el, unit) {
  const fontMm = (el.fontSize || 10) * PT_TO_MM;
  const valign = el.valign || 'top';
  const deco = [el.underline && 'underline', el.strike && 'line-through'].filter(Boolean).join(' ');
  return {
    display: 'flex',
    flexDirection: 'column',
    justifyContent: valign === 'middle' ? 'center' : valign === 'bottom' ? 'flex-end' : 'flex-start',
    fontFamily: fontStack(el.fontFamily),
    fontSize: unit(fontMm),
    fontWeight: el.fontWeight === 'bold' ? 700 : 400,
    fontStyle: el.fontStyle === 'italic' ? 'italic' : 'normal',
    textDecoration: deco || 'none',
    textTransform: el.uppercase ? 'uppercase' : 'none',
    letterSpacing: el.letterSpacing ? `${el.letterSpacing}em` : 'normal',
    color: el.color || '#1c1a15',
    textAlign: el.align || 'left',
    lineHeight: el.lineHeight || 1.2,
    opacity: el.opacity != null && el.opacity !== 1 ? el.opacity : undefined,
    whiteSpace: 'pre-wrap',
    wordBreak: 'break-word',
    overflow: 'hidden',
  };
}

// ── Canvas drawing ──────────────────────────────────────────
const runFont = (r, px, el) => `${r.italic ? 'italic ' : ''}${r.bold ? 700 : 400} ${px}px ${fontStack(el.fontFamily)}`;

function measure(ctx, text, r, px, ls, el) {
  ctx.font = runFont(r, px, el);
  return ctx.measureText(text).width + ls * [...text].length;
}

// Greedy word wrap across styled runs → lines of { text, style, width }.
function layoutLines(ctx, paras, el, px, ls, maxW) {
  const lines = [];
  for (const runs of paras) {
    let line = [];
    let lineW = 0;
    const push = () => {
      // Trailing spaces don't count towards alignment, as in CSS.
      while (line.length && /^\s+$/.test(line[line.length - 1].text)) lineW -= line.pop().width;
      lines.push({ pieces: line, width: Math.max(lineW, 0) });
      line = [];
      lineW = 0;
    };
    const tokens = [];
    for (const r of runs) {
      const t = el.uppercase ? r.text.toUpperCase() : r.text;
      for (const tok of t.split(/(\s+)/)) if (tok) tokens.push({ text: tok, style: r });
    }
    for (const tok of tokens) {
      const space = /^\s+$/.test(tok.text);
      let w = measure(ctx, tok.text, tok.style, px, ls, el);
      if (space && !line.length && lines.length && runs.length) continue; // no leading space after a wrap
      if (!space && lineW + w > maxW + 0.5 && line.length) push();
      if (!space && w > maxW + 0.5) {
        // A word longer than the box breaks by character, like word-break.
        let chunk = '';
        for (const ch of [...tok.text]) {
          const cw = measure(ctx, chunk + ch, tok.style, px, ls, el);
          if (cw > maxW && chunk) {
            line.push({ text: chunk, style: tok.style, width: measure(ctx, chunk, tok.style, px, ls, el) });
            lineW += line[line.length - 1].width;
            push();
            chunk = ch;
          } else chunk += ch;
        }
        tok.text = chunk;
        w = measure(ctx, chunk, tok.style, px, ls, el);
      }
      line.push({ text: tok.text, style: tok.style, width: w });
      lineW += w;
    }
    push();
  }
  return lines;
}

// Draw an image into a box the way CSS object-fit does (contain/cover/fill).
export function drawImageFit(ctx, img, dx, dy, dw, dh, fit = 'contain') {
  if (fit === 'fill') return ctx.drawImage(img, dx, dy, dw, dh);
  const ir = img.width / img.height;
  const r = dw / dh;
  if (fit === 'cover') {
    let sx = 0, sy = 0, sw = img.width, sh = img.height;
    if (ir > r) (sw = sh * r), (sx = (img.width - sw) / 2);
    else (sh = sw / r), (sy = (img.height - sh) / 2);
    return ctx.drawImage(img, sx, sy, sw, sh, dx, dy, dw, dh);
  }
  let w = dw;
  let h = dw / ir;
  if (h > dh) (h = dh), (w = dh * ir);
  ctx.drawImage(img, dx + (dw - w) / 2, dy + (dh - h) / 2, w, h);
}

// Render one printed card face: template artwork plus its live-data layout
// filled with the customer's details — the same result CardTemplateFace.vue
// shows on screen. `loadImg(url)` must resolve a canvas-safe image (or reject).
export async function renderCardFace({ background, layout, data = {}, size, pxPerMm, loadImg }) {
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(size.w * pxPerMm);
  canvas.height = Math.round(size.h * pxPerMm);
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, canvas.width, canvas.height);
  if (background) {
    try {
      drawImageFit(ctx, await loadImg(background), 0, 0, canvas.width, canvas.height, 'cover');
    } catch (err) {
      console.warn('Card artwork could not be drawn', err);
    }
  }
  const list = Array.isArray(layout) ? layout : [];
  await loadFontsFor(list);
  for (const el of list) {
    if (el.type === 'qr') {
      // Only profile-bound QR codes live in the layout; fixed ones are artwork.
      if (el.field !== PROFILE_QR_FIELD) continue;
      try {
        const img = await loadImg(qrImageUrl(qrValueFor(el, data), { fg: el.qrColor, bg: el.qrBg, size: 600 }));
        const w = el.w * pxPerMm;
        const h = el.h * pxPerMm;
        ctx.save();
        ctx.translate(el.x * pxPerMm + w / 2, el.y * pxPerMm + h / 2);
        if (el.rotation) ctx.rotate((el.rotation * Math.PI) / 180);
        ctx.imageSmoothingEnabled = false; // keep QR modules crisp
        ctx.drawImage(img, -w / 2, -h / 2, w, h);
        ctx.restore();
      } catch (err) {
        console.warn('Profile QR could not be drawn', err);
      }
      continue;
    }
    if (el.type === 'image') {
      if (el.field !== 'logo') continue;
      try {
        // No logo of their own: print the system (NFCGo) logo, never a gap.
        const img = await loadImg(data.logo || SAMPLE_LOGO_URL);
        const w = el.w * pxPerMm;
        const h = el.h * pxPerMm;
        ctx.save();
        ctx.translate(el.x * pxPerMm + w / 2, el.y * pxPerMm + h / 2);
        if (el.rotation) ctx.rotate((el.rotation * Math.PI) / 180);
        ctx.globalAlpha = el.opacity ?? 1;
        drawImageFit(ctx, img, -w / 2, -h / 2, w, h, el.fit || 'contain');
        ctx.restore();
      } catch (err) {
        console.warn('Logo could not be drawn', err);
      }
      continue;
    }
    const value = el.field ? cardFieldText(el.field, data[el.field]) : '';
    if (value) drawTextOnCanvas(ctx, el, { pxPerMm, textOverride: String(value) });
  }
  return canvas;
}

// Height in mm the element's text needs at its current width and size.
export function textContentHeightMm(el) {
  if (typeof document === 'undefined') return el.h;
  const pxPerMm = 10;
  const ctx = document.createElement('canvas').getContext('2d');
  const px = (el.fontSize || 10) * PT_TO_MM * pxPerMm;
  const lines = layoutLines(ctx, textParagraphs(el), el, px, (el.letterSpacing || 0) * px, el.w * pxPerMm);
  return (lines.length * px * (el.lineHeight || 1.2)) / pxPerMm;
}

// Draw a text element. `offsetMm` shifts it (e.g. by the bleed); `textOverride`
// replaces its content (customer data). Rotation is about the box centre, as
// CSS `transform: rotate()` does.
export function drawTextOnCanvas(ctx, el, { pxPerMm, offsetMm = 0, textOverride } = {}) {
  const px = (el.fontSize || 10) * PT_TO_MM * pxPerMm;
  const ls = (el.letterSpacing || 0) * px;
  const boxW = el.w * pxPerMm;
  const boxH = el.h * pxPerMm;
  const lineH = px * (el.lineHeight || 1.2);
  const paras = textParagraphs(el, textOverride);

  ctx.save();
  ctx.translate((el.x + offsetMm) * pxPerMm + boxW / 2, (el.y + offsetMm) * pxPerMm + boxH / 2);
  if (el.rotation) ctx.rotate((el.rotation * Math.PI) / 180);
  ctx.translate(-boxW / 2, -boxH / 2);
  ctx.beginPath();
  ctx.rect(0, 0, boxW, boxH);
  ctx.clip();
  ctx.globalAlpha = el.opacity ?? 1;
  ctx.textBaseline = 'alphabetic';
  ctx.textAlign = 'left';

  const lines = layoutLines(ctx, paras, el, px, ls, boxW);
  const total = lines.length * lineH;
  const valign = el.valign || 'top';
  let top = valign === 'middle' ? (boxH - total) / 2 : valign === 'bottom' ? boxH - total : 0;

  ctx.font = runFont({ bold: el.fontWeight === 'bold' }, px, el);
  const m = ctx.measureText('Hg');
  const asc = m.fontBoundingBoxAscent ?? px * 0.8;
  const desc = m.fontBoundingBoxDescent ?? px * 0.2;

  for (const line of lines) {
    const baseline = top + (lineH - (asc + desc)) / 2 + asc;
    let x = el.align === 'center' ? (boxW - line.width) / 2 : el.align === 'right' ? boxW - line.width : 0;
    for (const p of line.pieces) {
      ctx.font = runFont(p.style, px, el);
      ctx.fillStyle = p.style.color || el.color || '#000';
      if (ls) {
        let cx = x;
        for (const ch of [...p.text]) {
          ctx.fillText(ch, cx, baseline);
          cx += ctx.measureText(ch).width + ls;
        }
      } else ctx.fillText(p.text, x, baseline);
      const thick = Math.max(px * 0.06, 1);
      if (p.style.underline) ctx.fillRect(x, baseline + px * 0.1, p.width, thick);
      if (p.style.strike) ctx.fillRect(x, baseline - px * 0.28, p.width, thick);
      x += p.width;
    }
    top += lineH;
  }
  ctx.restore();
}
