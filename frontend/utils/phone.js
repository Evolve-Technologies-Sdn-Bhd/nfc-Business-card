// utils/phone.js
// Phone / WhatsApp helpers. Mirrors backend App\Support\PhoneNumber so the
// editor rejects the same values the API rejects, and the public profile
// builds working wa.me / tel: links.

export const DEFAULT_COUNTRY_CODE = "60"; // Malaysia, the platform's home market

/** Digits, spaces, dashes, brackets, dots and a leading +, with 7–15 digits. */
export const isPlausiblePhone = (value) => {
  const v = String(value ?? "").trim();
  if (!v) return true;
  if (!/^\+?[0-9\s\-().]+$/.test(v)) return false;
  const digits = v.replace(/\D/g, "");
  return digits.length >= 7 && digits.length <= 15;
};

/**
 * Digits for https://wa.me/{digits}, or "" when the number cannot be a valid
 * international WhatsApp number. A local number with a leading 0 gets the
 * default country code (012-345 6789 → 60123456789).
 */
export const toWhatsAppDigits = (value, defaultCountry = DEFAULT_COUNTRY_CODE) => {
  const v = String(value ?? "").trim();
  if (!v || !isPlausiblePhone(v)) return "";
  let digits = v.replace(/\D/g, "");
  if (v.startsWith("+")) {
    // already international
  } else if (digits.startsWith("00")) {
    digits = digits.slice(2);
  } else if (digits.startsWith("0")) {
    digits = defaultCountry + digits.slice(1);
  }
  return digits.length >= 8 && digits.length <= 15 && digits[0] !== "0" ? digits : "";
};

export const whatsAppUrl = (value) => {
  const digits = toWhatsAppDigits(value);
  return digits ? `https://wa.me/${digits}` : "";
};

/** tel: link keeping only a leading + and digits. */
export const telUrl = (value) => {
  const v = String(value ?? "").trim();
  if (!v || !isPlausiblePhone(v)) return "";
  const cleaned = (v.startsWith("+") ? "+" : "") + v.replace(/\D/g, "");
  return `tel:${cleaned}`;
};

/** Message for an invalid value, or "" when it is fine (empty is fine). */
export const phoneError = (value, { whatsapp = false } = {}) => {
  const v = String(value ?? "").trim();
  if (!v) return "";
  if (!isPlausiblePhone(v)) {
    return "Use digits, spaces or dashes only (7–15 digits), e.g. +60 12-345 6789.";
  }
  if (whatsapp && !toWhatsAppDigits(v)) {
    return "Enter the WhatsApp number with its country code, e.g. +60 12-345 6789.";
  }
  return "";
};
