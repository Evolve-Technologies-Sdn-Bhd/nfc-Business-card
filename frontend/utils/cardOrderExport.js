// utils/cardOrderExport.js
// Bulk export of NFC card orders for production:
//  - Excel: one row per card with the profile URL to encode and every print
//    detail, plus a slim "NFC encoding" sheet for encoder batch import.
//  - PDF: a job sheet followed by print-ready card-size pages (front/back),
//    or an A4 proof sheet with both faces and the details side by side.
// Designs come from each card's purchase-time snapshot (nfc_cards.card_design).

import { renderCardFace } from '~/utils/cardDesign';

const STATUS_LABELS = {
  pending_payment: 'Pending payment',
  awaiting_payment_verification: 'Awaiting verification',
  payment_verified: 'Payment verified',
  processing: 'Processing',
  shipped: 'Shipped',
  delivered: 'Delivered',
  active: 'Active',
  inactive: 'Inactive',
  expired: 'Expired',
  cancelled: 'Cancelled',
  rejected: 'Rejected',
  replacement: 'Replacement',
};

const parse = (v) => {
  if (typeof v !== 'string') return v || null;
  try {
    return JSON.parse(v);
  } catch {
    return null;
  }
};

const cardSizeOf = (design) => {
  const [w, h] = String(design?.card_size || '90x54').split('x').map(Number);
  return { w: w || 90, h: h || 54 };
};

const fmtDate = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : d.toISOString().slice(0, 10);
};

const designType = (d) => (!d ? 'Not recorded' : d.method === 'custom' ? 'Custom upload' : 'Template');

// Everything production needs about one card, flattened.
export function cardRow(card, profileUrl) {
  const d = parse(card.card_design);
  const v = d?.data || {};
  return {
    card,
    design: d,
    url: profileUrl(card),
    cols: {
      'NFC card ID': card.nfc_card_id || '',
      'Card number': card.card_number || '',
      // Written to the chip: the permanent /t/{code} link (counted as a tap).
      'NFC URL (encode)': chipUrl(card, profileUrl),
      // Printed QR / flyers: same permanent link, counted as a QR scan.
      'QR URL': cardQrUrl(card, profileUrl(card)),
      Status: STATUS_LABELS[card.status] || card.status || '',
      'Card owner': card.card_owner || '',
      'Account email': card.user?.email || '',
      Plan: card.subscription_plan || '',
      'Design type': designType(d),
      Template: d?.template_name || '',
      'Card size (mm)': d?.card_size || '',
      'Name on card': v.name || '',
      'Job title': v.position || '',
      Company: v.company || '',
      Phone: v.phone || '',
      Email: v.email || '',
      Website: v.website || '',
      Address: v.address || '',
      'Logo URL': v.logo || '',
      'Front artwork URL': d?.front_image_url || '',
      'Back artwork URL': d?.back_image_url || '',
      'Shipping address': card.shipping_address || '',
      'Contact number': card.contact_number || '',
      'Purchase date': fmtDate(card.purchase_date),
      'Design notes': card.design_notes || '',
      'Order notes': card.notes || '',
    },
  };
}

const stamp = () => new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-');

export async function exportExcel(rows) {
  const XLSX = await import('xlsx');
  const wb = XLSX.utils.book_new();

  const main = rows.map((r, i) => ({ No: i + 1, ...r.cols }));
  const ws = XLSX.utils.json_to_sheet(main);
  ws['!cols'] = Object.keys(main[0] || { No: 1 }).map((k) => ({
    wch: k.includes('URL') ? 48 : k.includes('address') || k === 'Address' ? 36 : Math.max(10, k.length + 2),
  }));
  ws['!autofilter'] = { ref: ws['!ref'] };
  // Make URLs clickable.
  rows.forEach((r, i) => {
    Object.keys(main[0]).forEach((key, c) => {
      const val = main[i][key];
      if (key.includes('URL') && /^https?:\/\//.test(val)) {
        const ref = XLSX.utils.encode_cell({ r: i + 1, c });
        if (ws[ref]) ws[ref].l = { Target: val };
      }
    });
  });
  XLSX.utils.book_append_sheet(wb, ws, 'Cards');

  const enc = rows.map((r, i) => ({
    No: i + 1,
    'NFC card ID': r.cols['NFC card ID'],
    'URL to write': chipUrl(r.card, () => r.url),
    'Name on card': r.cols['Name on card'] || r.cols['Card owner'],
    Done: '',
  }));
  const ws2 = XLSX.utils.json_to_sheet(enc);
  ws2['!cols'] = [{ wch: 5 }, { wch: 20 }, { wch: 52 }, { wch: 28 }, { wch: 8 }];
  XLSX.utils.book_append_sheet(wb, ws2, 'NFC encoding');

  XLSX.writeFile(wb, `nfc-card-orders-${stamp()}.xlsx`);
}

// ── PDF ─────────────────────────────────────────────────────
const PRINT_PX_PER_MM = 24; // ≈ 600 dpi
const PROOF_PX_PER_MM = 10;

async function faceCanvas(design, side, pxPerMm, loadImg, qrUrl = "") {
  if (!design) return null;
  const size = cardSizeOf(design);
  const url = side === 'back' ? design.back_image_url : design.front_image_url;
  if (design.method === 'custom') {
    if (!url) return null;
    return renderCardFace({ background: url, layout: [], size, pxPerMm, loadImg });
  }
  const layout = side === 'back' ? design.back_layout : design.front_layout;
  const hasLayout = Array.isArray(parse(layout)) && parse(layout).length;
  if (!url && !hasLayout) return null;
  // A profile QR on the card encodes this card's own permanent link (counted as a QR scan).
  const data = { ...(design.data || {}), profile_url: qrUrl };
  return renderCardFace({ background: url, layout: parse(layout), data, size, pxPerMm, loadImg });
}

// URL to write on the NFC chip: permanent tap link, else profile URL + ?src=nfc.
function chipUrl(card, profileUrl) {
  if (card?.tap_url && typeof window !== "undefined") return `${window.location.origin}${card.tap_url}`;
  return withSource(profileUrl(card), "nfc");
}

function withSource(url, src) {
  if (!url) return url;
  return `${url}${url.includes("?") ? "&" : "?"}src=${src}`;
}
// URL a printed QR opens: permanent /t/{code}?via=qr (survives profile
// renames, counted as a QR scan), else profile URL + ?src=qr.
export function cardQrUrl(card, profileUrl = "") {
  if (card?.tap_url && typeof window !== "undefined") return `${window.location.origin}${card.tap_url}?via=qr`;
  return profileUrl ? withSource(profileUrl, "qr") : "";
}

function truncate(doc, text, maxW) {
  let t = String(text ?? '');
  if (doc.getTextWidth(t) <= maxW) return t;
  while (t.length && doc.getTextWidth(t + '…') > maxW) t = t.slice(0, -1);
  return t + '…';
}

// A4 landscape table: what to print, encode and pack.
function jobSheet(doc, rows, title) {
  const W = 297;
  const cols = [
    ['#', 8],
    ['NFC card ID', 30],
    ['Card owner', 38],
    ['Name on card', 38],
    ['Design', 40],
    ['Status', 28],
    ['NFC URL (encode)', 91],
  ];
  const left = 12;
  let y = 0;
  const header = () => {
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(14);
    doc.text(title, left, 16);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    doc.setTextColor(110);
    doc.text(`${rows.length} card${rows.length === 1 ? '' : 's'} · generated ${new Date().toLocaleString()}`, left, 22);
    doc.setTextColor(0);
    y = 30;
    doc.setFillColor(23, 29, 43);
    doc.rect(left, y - 5, W - left * 2, 7, 'F');
    doc.setTextColor(255);
    doc.setFont('helvetica', 'bold');
    let x = left + 2;
    for (const [label, w] of cols) {
      doc.text(label, x, y);
      x += w;
    }
    doc.setTextColor(0);
    doc.setFont('helvetica', 'normal');
    y += 7;
  };
  header();
  rows.forEach((r, i) => {
    if (y > 196) {
      doc.addPage('a4', 'landscape');
      header();
    }
    if (i % 2) {
      doc.setFillColor(245, 241, 232);
      doc.rect(left, y - 4.5, W - left * 2, 6.5, 'F');
    }
    const vals = [
      i + 1,
      r.cols['NFC card ID'],
      r.cols['Card owner'],
      r.cols['Name on card'],
      r.design ? r.cols.Template || r.cols['Design type'] : 'NO DESIGN RECORDED',
      r.cols.Status,
      r.cols['NFC URL (encode)'],
    ];
    let x = left + 2;
    cols.forEach(([, w], c) => {
      if (c === 4 && !r.design) doc.setTextColor(185, 28, 28);
      doc.text(truncate(doc, vals[c], w - 3), x, y);
      doc.setTextColor(0);
      x += w;
    });
    y += 6.5;
  });
}

// One card-size page per face, in job-sheet order.
async function printPages(doc, rows, loadImg, onProgress) {
  let done = 0;
  for (const r of rows) {
    onProgress?.(++done, rows.length);
    if (!r.design) continue;
    const size = cardSizeOf(r.design);
    for (const side of ['front', 'back']) {
      const canvas = await faceCanvas(r.design, side, PRINT_PX_PER_MM, loadImg, cardQrUrl(r.card, r.url));
      if (!canvas) continue;
      doc.addPage([size.w, size.h], 'landscape');
      doc.addImage(canvas.toDataURL('image/jpeg', 0.95), 'JPEG', 0, 0, size.w, size.h, undefined, 'FAST');
      doc.outline?.add(null, `${r.cols['NFC card ID'] || r.cols['Card owner']} — ${side}`, { pageNumber: doc.getNumberOfPages() });
    }
  }
}

// A4 portrait, a few cards per page: both faces plus the details to check.
async function proofPages(doc, rows, loadImg, onProgress) {
  const left = 12;
  const faceW = 62;
  let y = 14;
  let first = true;
  let done = 0;
  for (const r of rows) {
    onProgress?.(++done, rows.length);
    const size = cardSizeOf(r.design);
    const faceH = (faceW * size.h) / size.w;
    const blockH = faceH + 16;
    if (first || y + blockH > 285) {
      if (!first) doc.addPage('a4', 'portrait');
      first = false;
      y = 14;
    }
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(10);
    doc.text(truncate(doc, `${r.cols['NFC card ID'] || '—'}  ·  ${r.cols['Card owner']}`, 186), left, y);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);
    doc.setTextColor(90);
    doc.text(truncate(doc, `${r.cols.Template || r.cols['Design type']}  ·  ${r.cols.Status}  ·  ${r.url}`, 186), left, y + 4.5);
    doc.setTextColor(0);
    const top = y + 7;
    let x = left;
    for (const side of ['front', 'back']) {
      const canvas = await faceCanvas(r.design, side, PROOF_PX_PER_MM, loadImg, cardQrUrl(r.card, r.url));
      doc.setDrawColor(215, 207, 191);
      if (canvas) doc.addImage(canvas.toDataURL('image/jpeg', 0.9), 'JPEG', x, top, faceW, faceH, undefined, 'FAST');
      else {
        doc.setFontSize(8);
        doc.setTextColor(150);
        doc.text(r.design ? `No ${side}` : 'No design recorded', x + faceW / 2, top + faceH / 2, { align: 'center' });
        doc.setTextColor(0);
      }
      doc.rect(x, top, faceW, faceH);
      x += faceW + 4;
    }
    // Details column
    const v = r.design?.data || {};
    const lines = [v.name, v.position, v.company, v.phone, v.email, v.website, v.address].filter(Boolean);
    doc.setFontSize(7.5);
    let ly = top + 3;
    for (const line of lines.slice(0, 8)) {
      doc.text(truncate(doc, line, 186 - (faceW + 4) * 2), x, ly);
      ly += 4;
    }
    y += blockH;
    doc.setDrawColor(230);
    doc.line(left, y - 4, 198, y - 4);
  }
}

export async function exportPdf(rows, { mode = 'print', loadImg, onProgress } = {}) {
  const { jsPDF } = await import('jspdf');
  if (mode === 'proof') {
    const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
    await proofPages(doc, rows, loadImg, onProgress);
    doc.save(`nfc-card-proofs-${stamp()}.pdf`);
    return;
  }
  const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
  jobSheet(doc, rows, 'NFC card print job');
  await printPages(doc, rows, loadImg, onProgress);
  doc.save(`nfc-card-print-${stamp()}.pdf`);
}
