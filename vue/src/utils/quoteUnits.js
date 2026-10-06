/**
 * Display and input of measurements for price quotes.
 *
 * Drawings are stored in metres. Imperial quotes show lengths as feet-inches
 * (12' 6") and areas in square feet; metric quotes use m / m².
 */

export const M_PER_FT = 0.3048;
export const SQFT_PER_M2 = 10.7639104;
export const CUFT_PER_M3 = 35.3146667;

/**
 * The quote's unit system is a single project-wide setting (quotes.unit_system).
 * Everything that shows or reads a measurement normalises through here, so an
 * unknown value can never mean "imperial" on one screen and "metric" on another.
 */
export const UNIT_SYSTEMS = ["imperial", "metric"];
export const DEFAULT_UNIT_SYSTEM = "imperial";

export function normalizeUnitSystem(value, fallback = DEFAULT_UNIT_SYSTEM) {
  const v = typeof value === "string" ? value.trim().toLowerCase() : "";
  if (UNIT_SYSTEMS.includes(v)) return v;
  return UNIT_SYSTEMS.includes(fallback) ? fallback : DEFAULT_UNIT_SYSTEM;
}

/** Length in the unit system's main unit: feet (imperial) or metres. */
export function toDisplayLength(metres, system) {
  return system === "metric" ? Number(metres) || 0 : (Number(metres) || 0) / M_PER_FT;
}

export function fromDisplayLength(value, system) {
  return system === "metric" ? Number(value) || 0 : (Number(value) || 0) * M_PER_FT;
}

/** 5.00 m · 16' 4" */
export function formatLength(metres, system, { precision = 2 } = {}) {
  const m = Number(metres) || 0;
  if (system === "metric") return `${m.toFixed(precision)} m`;
  let totalInches = Math.round((m / M_PER_FT) * 12);
  const negative = totalInches < 0;
  totalInches = Math.abs(totalInches);
  const feet = Math.floor(totalInches / 12);
  const inches = totalInches % 12;
  return `${negative ? "-" : ""}${feet}' ${inches}"`;
}

/** 12.50 m² · 134.5 SF */
export function formatArea(m2, system) {
  const v = Number(m2) || 0;
  if (system === "metric") return `${v.toFixed(2)} m²`;
  return `${(v * SQFT_PER_M2).toFixed(1)} SF`;
}

export function formatVolume(m3, system) {
  const v = Number(m3) || 0;
  if (system === "metric") return `${v.toFixed(3)} m³`;
  return `${(v * CUFT_PER_M3).toFixed(1)} CF`;
}

/**
 * Parse a typed length into metres.
 *  imperial: 12' 6"  ·  12'6  ·  12.5 (feet)  ·  6" (inches)  ·  150cm  ·  1.5m
 *  metric:   2.5 (metres)  ·  250cm  ·  2500mm  ·  8'
 * Returns null when the text is not a length.
 */
export function parseLength(input, system) {
  const text = String(input ?? "").trim().toLowerCase().replace(",", ".").replace(/[’′]/g, "'").replace(/[”″]/g, '"');
  if (!text) return null;

  let m;
  if ((m = text.match(/^(-?\d+(?:\.\d+)?)\s*mm$/))) return Number(m[1]) / 1000;
  if ((m = text.match(/^(-?\d+(?:\.\d+)?)\s*cm$/))) return Number(m[1]) / 100;
  if ((m = text.match(/^(-?\d+(?:\.\d+)?)\s*m$/))) return Number(m[1]);

  // feet and/or inches: 12' 6", 12'6, 12 ft 6 in, 6"
  m = text.match(/^(?:(-?\d+(?:\.\d+)?)\s*(?:'|ft|feet|foot))?\s*(?:(\d+(?:\.\d+)?)\s*(?:"|in|inch|inches)?)?$/);
  if (m && (m[1] !== undefined || /("|in)/.test(text))) {
    const feet = m[1] !== undefined ? Number(m[1]) : 0;
    const inches = m[2] !== undefined ? Number(m[2]) : 0;
    if (m[1] === undefined && m[2] === undefined) return null;
    return (feet + inches / 12) * M_PER_FT;
  }

  if ((m = text.match(/^-?\d+(?:\.\d+)?$/))) {
    return fromDisplayLength(Number(m[0]), system);
  }
  return null;
}

/** Unit codes as shown to people. */
const UNIT_LABELS = {
  en: { SF: "SF", SY: "SY", M2: "m²", LF: "LF", M: "m", CF: "CF", CY: "CY", M3: "m³", EA: "ea", HR: "hr", DAY: "day" },
  he: { SF: "רגל²", SY: "יארד²", M2: "מ״ר", LF: "רגל", M: "מ׳", CF: "רגל³", CY: "יארד³", M3: "מ״ק", EA: "יח׳", HR: "שעה", DAY: "יום" },
};

export function unitLabel(unit, locale = "en") {
  const code = String(unit || "").toUpperCase();
  return (UNIT_LABELS[locale] || UNIT_LABELS.en)[code] ?? code;
}

export function formatQty(value) {
  const v = Number(value) || 0;
  return Number.isInteger(v) ? v.toLocaleString("en-US") : v.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function formatMoney(value, currency = "USD", locale = "en") {
  const v = Number(value) || 0;
  try {
    return new Intl.NumberFormat(locale === "he" ? "he-IL" : "en-US", {
      style: "currency",
      currency: currency || "USD",
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(v);
  } catch {
    return `${currency || ""} ${v.toFixed(2)}`.trim();
  }
}

export function formatPercent(value) {
  const v = Number(value) || 0;
  return `${Number.isInteger(v) ? v : v.toFixed(2).replace(/\.?0+$/, "")}%`;
}
