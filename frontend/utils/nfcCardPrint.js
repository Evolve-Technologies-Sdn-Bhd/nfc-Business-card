// utils/nfcCardPrint.js
// Card facts for the admin NFC card View dialog and a printable A4 record
// sheet (one card per block, several per page, never split across pages).
// Printing happens in a hidden iframe so the admin layout, navigation and
// buttons never reach the printer.

import { qrImageUrl } from "~/utils/cardDesign";

const esc = (v) =>
  String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

const fmtDate = (v) => {
  if (!v) return "";
  const d = new Date(v);
  return Number.isNaN(d.getTime()) ? "" : d.toLocaleDateString("en-MY", { day: "2-digit", month: "short", year: "numeric" });
};

const money = (v) => (v === null || v === undefined || v === "" ? "" : `RM ${Number(v).toFixed(2)}`);

/** Card type from the paid order line ("Basic NFC Card"), else physical/digital. */
export const cardTypeOf = (card) => {
  const items = card?.transaction?.order?.items || [];
  const typed = items.find((i) => i?.metadata?.card_type);
  const kind = card?.is_digital ? "Digital card" : "Physical card";
  return typed ? `${typed.metadata.card_type} (${kind.toLowerCase()})` : kind;
};

/**
 * Label/value rows for one card. Only fields that exist are returned, so the
 * sheet never shows placeholder text.
 */
export function cardFacts(card, { statusLabel = (s) => s, profileUrl = "" } = {}) {
  if (!card) return [];
  const owner = card.user;
  const ownerName = owner?.full_name || [owner?.first_name, owner?.last_name].filter(Boolean).join(" ");
  const rows = [
    ["Card ID", card.nfc_card_id],
    ["Card UID (chip)", card.nfc_tag?.nfc_id || card.nfcTag?.nfc_id || "Not encoded yet"],
    ["Card owner (printed name)", card.card_owner],
    ["Account", [ownerName, owner?.email].filter(Boolean).join(" · ")],
    ["Card type", cardTypeOf(card)],
    ["Plan", card.subscription_plan ? card.subscription_plan.charAt(0).toUpperCase() + card.subscription_plan.slice(1) : ""],
    ["Status", statusLabel(card.status)],
    ["Design", card.is_custom_design ? "Customer's own artwork" : card.card_template?.name || ""],
    ["Linked order", card.transaction?.order?.order_number || ""],
    ["Amount", money(card.purchase_amount)],
    ["Ordered", fmtDate(card.purchase_date || card.created_at)],
    ["Payment confirmed", fmtDate(card.order_confirmed_at)],
    ["Chip assigned", fmtDate(card.nfc_tag?.created_at)],
    ["Shipped", fmtDate(card.shipped_date)],
    ["Activated", fmtDate(card.user_received_confirmed_at)],
    ["Tracking", [card.courier, card.tracking_number].filter(Boolean).join(" · ")],
    ["Profile URL", profileUrl],
    ["NFC chip link", card.tap_url && typeof window !== "undefined" ? `${window.location.origin}${card.tap_url}` : ""],
  ];
  return rows.filter(([, v]) => v !== null && v !== undefined && String(v).trim() !== "").map(([label, value]) => ({ label, value: String(value) }));
}

function sheetHtml(cards, opts) {
  const printed = new Date().toLocaleString("en-MY", { day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
  const blocks = cards
    .map((card) => {
      const profileUrl = opts.profileUrl(card);
      const facts = cardFacts(card, { statusLabel: opts.statusLabel, profileUrl });
      const qr = profileUrl ? `<img class="qr" src="${esc(qrImageUrl(profileUrl, { size: 300 }))}" alt="QR code for ${esc(profileUrl)}">` : "";
      return `
        <section class="card">
          <header>
            <div>
              <p class="eyebrow">NFC card record</p>
              <h2>${esc(card.card_owner || card.nfc_card_id)}</h2>
              <p class="ref">${esc(card.nfc_card_id)}</p>
            </div>
            ${qr ? `<figure>${qr}<figcaption>Scan to open the profile</figcaption></figure>` : ""}
          </header>
          <table>${facts.map((f) => `<tr><th>${esc(f.label)}</th><td>${esc(f.value)}</td></tr>`).join("")}</table>
        </section>`;
    })
    .join("");

  return `<!doctype html><html><head><meta charset="utf-8"><title>NFC card record${cards.length > 1 ? "s" : ""}</title>
<style>
  @page { size: A4; margin: 14mm; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 10pt/1.45 "Helvetica Neue", Arial, sans-serif; color: #1c2030; }
  .brand { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #c2a068; padding-bottom: 6px; margin-bottom: 10mm; }
  .brand b { font-size: 15pt; color: #12162a; letter-spacing: .3px; }
  .brand b span { color: #c2a068; }
  .brand small { color: #5b6072; }
  .card { border: 1px solid #e4dfd3; border-radius: 6px; padding: 7mm; margin-bottom: 8mm; break-inside: avoid; page-break-inside: avoid; }
  header { display: flex; justify-content: space-between; gap: 8mm; margin-bottom: 4mm; }
  .eyebrow { margin: 0; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; color: #a08550; font-weight: 700; }
  h2 { margin: 1mm 0 0; font-size: 14pt; color: #12162a; }
  .ref { margin: 1mm 0 0; font-family: "SFMono-Regular", Consolas, monospace; color: #5b6072; }
  figure { margin: 0; text-align: center; }
  .qr { width: 28mm; height: 28mm; display: block; }
  figcaption { font-size: 7pt; color: #5b6072; margin-top: 1mm; }
  table { width: 100%; border-collapse: collapse; }
  th, td { text-align: left; padding: 1.6mm 0; border-top: 1px solid #f0ece2; vertical-align: top; }
  th { width: 40%; font-weight: 500; color: #5b6072; }
  td { color: #1c2030; word-break: break-word; }
  footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 7.5pt; color: #5b6072; display: flex; justify-content: space-between; }
</style></head><body>
  <div class="brand"><b>NFC<span>Go</span></b><small>${cards.length} card record${cards.length > 1 ? "s" : ""} · Printed ${esc(printed)}</small></div>
  ${blocks}
  <footer><span>NFCGo — internal card record</span><span>Printed ${esc(printed)}</span></footer>
</body></html>`;
}

/**
 * Print one or more cards on A4 through a hidden iframe. Resolves once the
 * print dialog has been opened.
 */
export function printCardRecords(cards, { profileUrl = () => "", statusLabel = (s) => s } = {}) {
  const list = (cards || []).filter(Boolean);
  if (!list.length || typeof document === "undefined") return Promise.resolve(false);

  return new Promise((resolve) => {
    const frame = document.createElement("iframe");
    frame.setAttribute("aria-hidden", "true");
    Object.assign(frame.style, { position: "fixed", right: "0", bottom: "0", width: "0", height: "0", border: "0" });
    document.body.appendChild(frame);
    const doc = frame.contentDocument;
    doc.open();
    doc.write(sheetHtml(list, { profileUrl, statusLabel }));
    doc.close();

    const images = [...doc.images];
    const ready = Promise.all(
      images.map((img) => (img.complete ? Promise.resolve() : new Promise((r) => { img.onload = r; img.onerror = r; })))
    );
    // Do not wait forever for QR images if the network is slow.
    Promise.race([ready, new Promise((r) => setTimeout(r, 4000))]).then(() => {
      frame.contentWindow.focus();
      frame.contentWindow.print();
      setTimeout(() => frame.remove(), 1000);
      resolve(true);
    });
  });
}
