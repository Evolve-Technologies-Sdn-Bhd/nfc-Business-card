// utils/userText.js
//
// Display helpers for long text that profile owners type in the builder
// (bio, company / service / project descriptions, blog posts).
//
// The builder's "rich text" fields are plain textareas, so the text is
// normally plain with line breaks. Older content may contain HTML. These
// helpers render both safely on the public profile:
//   - plain text → escaped, blank lines become paragraphs, single line
//     breaks become <br>;
//   - HTML → filtered to a small allowlist (no scripts, handlers, styles,
//     images or unsafe links), because this is shown to every visitor.

const ALLOWED_TAGS = new Set([
  "P", "BR", "STRONG", "B", "EM", "I", "U", "UL", "OL", "LI", "A",
  "H2", "H3", "H4", "BLOCKQUOTE", "SPAN", "DIV",
]);
const DROP_WITH_CONTENT = new Set([
  "SCRIPT", "STYLE", "IFRAME", "OBJECT", "EMBED", "FORM", "INPUT", "BUTTON",
  "TEXTAREA", "SELECT", "SVG", "MATH", "HEAD", "TITLE", "META", "LINK", "TEMPLATE", "NOSCRIPT",
]);

const looksLikeHtml = (s) => /<\/?(p|br|div|span|strong|b|em|i|u|ul|ol|li|a|h[1-6]|blockquote)\b[^>]*>/i.test(s);

const escapeHtml = (s) =>
  s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#39;");

/** Plain text → <p> per blank-line block, <br> for single line breaks. */
const plainToHtml = (text) =>
  text
    .replace(/\r\n?/g, "\n")
    .trim()
    .split(/\n[ \t]*\n+/)
    .map((block) => block.trim())
    .filter(Boolean)
    .map((block) => `<p>${escapeHtml(block).replace(/\n/g, "<br>")}</p>`)
    .join("");

const cleanNode = (node) => {
  [...node.childNodes].forEach((child) => {
    if (child.nodeType === 8) { child.remove(); return; } // comment
    if (child.nodeType !== 1) return;

    const tag = child.tagName;
    if (DROP_WITH_CONTENT.has(tag)) { child.remove(); return; }

    cleanNode(child);

    if (!ALLOWED_TAGS.has(tag)) {
      // Unknown tag (img, h1, table…): keep its text, drop the tag.
      child.replaceWith(...child.childNodes);
      return;
    }

    const href = tag === "A" ? (child.getAttribute("href") || "").trim() : "";
    [...child.attributes].forEach((a) => child.removeAttribute(a.name));
    if (tag === "A") {
      if (/^(https?:\/\/|mailto:|tel:)/i.test(href)) {
        child.setAttribute("href", href);
        child.setAttribute("target", "_blank");
        child.setAttribute("rel", "noopener noreferrer nofollow");
      }
    }
  });
};

const sanitizeHtml = (html) => {
  if (typeof DOMParser === "undefined") return escapeHtml(html.replace(/<[^>]*>/g, " "));
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, "text/html");
  const root = doc.body.firstElementChild || doc.body;
  cleanNode(root);
  return root.innerHTML;
};

/**
 * Owner-written text → safe HTML with paragraphs. Use with v-html inside a
 * block element (div, not p).
 */
export function formatUserText(value) {
  const text = String(value ?? "");
  if (!text.trim()) return "";
  if (!looksLikeHtml(text)) return plainToHtml(text);

  // HTML that still uses raw line breaks between blocks: honour them too.
  const withBreaks = /<(p|br|div|li)\b/i.test(text) ? text : text.replace(/\r?\n/g, "<br>");
  return sanitizeHtml(withBreaks);
}

/** Owner-written text as one plain line, for short clamped previews. */
export function userTextPlain(value) {
  const text = String(value ?? "");
  if (!text.trim()) return "";
  let plain = text;
  if (looksLikeHtml(text) && typeof DOMParser !== "undefined") {
    const doc = new DOMParser().parseFromString(text.replace(/<br\s*\/?>/gi, " "), "text/html");
    plain = doc.body.textContent || "";
  }
  return plain.replace(/\s+/g, " ").trim();
}
