/**
 * useProfileAnalytics — visitor analytics for the public profile page.
 *
 * - recordView(cardId): one profile_view per page load, tagged with how the
 *   visitor arrived. NFC chips and QR codes open the profile with ?src=nfc /
 *   ?src=qr; the server turns those into an nfc_tap / qr_scan alongside the
 *   view. The marker is then removed from the address bar so a copied or
 *   shared URL does not count as another tap.
 * - A single delegated click listener classifies links on the page
 *   (tel:, WhatsApp, mailto:, maps, social links, website) so every contact
 *   button is counted without wiring each one.
 * - track(event, extra) for actions that are not links (vCard, Share).
 *
 * All calls are fire-and-forget (fetch keepalive) and never block
 * navigation. Nothing is sent in preview mode.
 */
export const useProfileAnalytics = () => {
  const config = useRuntimeConfig();
  const route = useRoute();
  let cardId = null;
  let disabled = false;
  let listener = null;
  let websiteKey = null;

  // Compare URLs without scheme, "www." and trailing slashes.
  const urlKey = (value) =>
    String(value || '')
      .trim()
      .toLowerCase()
      .replace(/^https?:\/\//, '')
      .replace(/^www\./, '')
      .replace(/\/+$/, '');

  const endpoint = () => `${config.public.apiBaseUrl}/profile-events`;

  const send = (payload) => {
    if (disabled || !cardId || typeof window === 'undefined') return;
    const body = JSON.stringify({ card_id: cardId, ...payload });
    // keepalive lets the request finish even when the click navigates away.
    // (sendBeacon cannot send JSON to the API's separate origin.)
    fetch(endpoint(), {
      method: 'POST',
      headers: authHeaders(),
      body,
      keepalive: true,
    }).catch(() => {});
  };

  // The signed-in owner's own visits are not counted, so send their token
  // when there is one (the server ignores it for everyone else).
  const authHeaders = () => {
    const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
    try {
      const token = useCookie('auth-token').value;
      if (token) headers.Authorization = `Bearer ${token}`;
    } catch (_) {
      /* no cookie access */
    }
    return headers;
  };

  const rawSource = () => String(route.query.src || route.query.via || '').toLowerCase();
  // /t/{code} already counted the tap (src=tapped) or QR scan (src=scanned)
  // on the server before handing over.
  const arrivalAlreadyRecorded = () => ['tapped', 'scanned'].includes(rawSource());

  const arrivalSource = () => {
    const src = rawSource();
    if (src === 'nfc' || src === 'tap' || src === 'tapped') return 'nfc';
    if (src === 'qr' || src === 'scanned') return 'qr';
    try {
      const ref = document.referrer ? new URL(document.referrer) : null;
      if (ref && ref.host && ref.host !== window.location.host) return 'link';
    } catch (_) {
      /* ignore malformed referrer */
    }
    return 'direct';
  };

  /** Remove ?src / ?via from the address bar without reloading. */
  const stripArrivalMarker = () => {
    try {
      const url = new URL(window.location.href);
      if (!url.searchParams.has('src') && !url.searchParams.has('via')) return;
      url.searchParams.delete('src');
      url.searchParams.delete('via');
      window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
    } catch (_) {
      /* ignore */
    }
  };

  const track = (event, extra = {}) => send({ event, ...extra });

  const classify = (anchor) => {
    const href = (anchor.getAttribute('href') || '').trim();
    if (!href || href === '#' || href.startsWith('javascript:')) return null;
    const explicit = anchor.dataset.analyticsEvent;
    if (explicit === 'none') return null;
    const label = (anchor.dataset.analyticsLabel || anchor.getAttribute('aria-label') || anchor.textContent || '')
      .replace(/\s+/g, ' ')
      .trim()
      .slice(0, 80);

    if (explicit) {
      return { event: explicit, target: label || undefined, link_id: anchor.dataset.linkId ? Number(anchor.dataset.linkId) : undefined };
    }

    const lower = href.toLowerCase();
    // "Share via WhatsApp / Email" buttons carry the profile URL in the text.
    if ((lower.includes('wa.me/?text=') || lower.startsWith('mailto:?')) && lower.includes(encodeURIComponent(window.location.host).toLowerCase())) {
      return { event: 'profile_share', target: lower.startsWith('mailto') ? 'Email' : 'WhatsApp' };
    }
    if (lower.startsWith('tel:')) return { event: 'phone_click', target: anchor.dataset.analyticsLabel || 'Phone' };
    if (lower.startsWith('sms:')) return { event: 'phone_click', target: 'SMS' };
    if (lower.startsWith('mailto:')) return { event: 'email_click', target: anchor.dataset.analyticsLabel || 'Email' };
    if (/^https?:\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|chat\.whatsapp\.com)/.test(lower)) {
      return { event: 'whatsapp_click', target: anchor.dataset.analyticsLabel || 'WhatsApp' };
    }
    if (/^https?:\/\/(maps\.google\.|www\.google\.[^/]+\/maps|google\.[^/]+\/maps|goo\.gl\/maps|maps\.app\.goo\.gl|waze\.com|maps\.apple\.com)/.test(lower)) {
      return { event: 'map_click', target: 'Map' };
    }
    if (websiteKey && urlKey(href) === websiteKey) return { event: 'website_click', target: 'Website' };
    if (/^https?:\/\//.test(lower)) {
      try {
        const url = new URL(href);
        if (url.host === window.location.host) return null; // internal navigation
        return { event: 'link_click', target: label || url.host.replace(/^www\./, '') };
      } catch (_) {
        return null;
      }
    }
    return null;
  };

  const onDocumentClick = (e) => {
    const anchor = e.target?.closest?.('a[href]');
    if (!anchor) return;
    const result = classify(anchor);
    if (result) track(result.event, { target: result.target, link_id: result.link_id });
  };

  /**
   * Start tracking for a loaded profile. Call once per page load.
   */
  const recordView = (id, { preview = false, website = '' } = {}) => {
    if (typeof window === 'undefined' || !id) return;
    cardId = Number(id);
    websiteKey = website ? urlKey(website) : null;
    disabled = Boolean(preview);
    const source = arrivalSource();
    const arrivalRecorded = arrivalAlreadyRecorded();
    stripArrivalMarker();
    if (!disabled) {
      send({ event: 'profile_view', source, arrival_recorded: arrivalRecorded || undefined, referrer: document.referrer || undefined });
    }
    if (!listener) {
      listener = onDocumentClick;
      // Capture phase: runs before handlers that might stop propagation.
      document.addEventListener('click', listener, true);
    }
  };

  onBeforeUnmount(() => {
    if (listener) document.removeEventListener('click', listener, true);
    listener = null;
  });

  return { recordView, track };
};
