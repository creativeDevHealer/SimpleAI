/**
 * Quantity take-off and pricing rules for price quotes (simpleai.pdf 3.1 → 3.2).
 *
 * Mirrors app/Libraries/QuoteCalculator.php so the quantities screen can update
 * totals instantly; the server stays the source of truth whenever something is
 * saved. Keep both files in step — vue/tests/quoteCalc.test.js checks the same
 * cases as tests/unit/QuoteCalculatorTest.php.
 *
 * Drawing geometry is in metres; quantities are converted to the price item's
 * unit (SF, LF, EA…) only at the end.
 */

export const UNITS = {
  SF: { dim: "area", factor: 10.7639104 },
  SY: { dim: "area", factor: 1.19599005 },
  M2: { dim: "area", factor: 1.0 },
  LF: { dim: "length", factor: 3.2808399 },
  M: { dim: "length", factor: 1.0 },
  CF: { dim: "volume", factor: 35.3146667 },
  CY: { dim: "volume", factor: 1.30795062 },
  M3: { dim: "volume", factor: 1.0 },
  EA: { dim: "count", factor: 1.0 },
  HR: { dim: "time", factor: 1.0 },
  DAY: { dim: "time", factor: 1.0 },
};

/**
 * Which measurement system a price unit belongs to (null = neutral: a count or
 * a duration means the same thing in both), and the unit that measures the same
 * dimension in the other system. Mirrors QuoteCalculator::UNIT_SYSTEM_OF.
 */
export const UNIT_SYSTEM_OF = {
  SF: "imperial",
  SY: "imperial",
  LF: "imperial",
  CF: "imperial",
  CY: "imperial",
  M2: "metric",
  M: "metric",
  M3: "metric",
  EA: null,
  HR: null,
  DAY: null,
};

export const UNIT_COUNTERPART = {
  SF: "M2",
  SY: "M2",
  LF: "M",
  CF: "M3",
  CY: "M3",
  M2: "SF",
  M: "LF",
  M3: "CF",
};

/** Errors no manual approval can clear: there would be nothing to price. */
export const HARD_ERRORS = ["empty_drawing"];

export const DEFAULT_RULES = {
  deduct_openings: true,
  apply_waste: true,
  qty_decimals: 2,
  round_qty_up: false,
  money_decimals: 2,
  stale_after_days: 180,
};

export const DEFAULT_GEOMETRY = {
  wall: "line",
  window: "opening",
  door: "opening",
  opening: "opening",
  floor: "polygon",
  ceiling: "polygon",
  roof: "polygon",
  drying: "polygon",
  room: "polygon",
  electrical: "point",
};

export const BASES = ["auto", "gross_area", "net_area", "length", "perimeter", "volume", "count"];

const BASIS_DIMENSION = {
  gross_area: "area",
  net_area: "area",
  length: "length",
  perimeter: "length",
  volume: "volume",
  count: "count",
};

export const CONNECT_TOLERANCE = 0.05;

// ─── Numbers ────────────────────────────────────────────────────────────────

/** Round like PHP's round(): half away from zero, without 1.005 → 1.00 surprises. */
export function round(value, decimals = 0) {
  const v = Number(value) || 0;
  const sign = v < 0 ? -1 : 1;
  const shifted = Number(Math.round(Number(`${Math.abs(v)}e${decimals}`)) + `e-${decimals}`);
  if (Number.isFinite(shifted)) return sign * shifted;
  const f = 10 ** decimals;
  return Math.round(v * f) / f;
}

export function roundTo(value, decimals, up = false) {
  const f = 10 ** decimals;
  if (up) return Math.ceil(round(value * f, 6)) / f;
  return round(value, decimals);
}

export function truthy(value) {
  if (typeof value === "boolean") return value;
  if (typeof value === "string") return !["", "0", "false", "no", "off"].includes(value.trim().toLowerCase());
  return Boolean(value);
}

// ─── Rules and units ────────────────────────────────────────────────────────

export function normalizeRules(rules) {
  let r = rules;
  if (typeof r === "string") {
    try {
      r = JSON.parse(r);
    } catch {
      r = {};
    }
  }
  r = r && typeof r === "object" ? r : {};
  const merged = { ...DEFAULT_RULES };
  for (const key of Object.keys(DEFAULT_RULES)) {
    if (r[key] !== undefined && r[key] !== null) merged[key] = r[key];
  }
  return {
    deduct_openings: truthy(merged.deduct_openings),
    apply_waste: truthy(merged.apply_waste),
    qty_decimals: Math.max(0, Math.min(4, parseInt(merged.qty_decimals, 10) || 0)),
    round_qty_up: truthy(merged.round_qty_up),
    money_decimals: Math.max(0, Math.min(4, parseInt(merged.money_decimals, 10) || 0)),
    stale_after_days: Math.max(0, parseInt(merged.stale_after_days, 10) || 0),
  };
}

export function unitDimension(unit) {
  return UNITS[String(unit || "").toUpperCase()]?.dim ?? null;
}

export function unitFactor(unit) {
  return UNITS[String(unit || "").toUpperCase()]?.factor ?? 1;
}

/**
 * The unit a quote in `system` is priced in: an item sold per SF is quoted per
 * m² in a metric quote, per LF becomes per m. Neutral units (EA, HR, DAY) and
 * unknown codes are left alone, and so is a unit already in the right system.
 * The quantity and the unit price move with unitRatio(), so the line total is
 * unchanged — only the unit the client reads differs.
 */
export function unitForSystem(unit, system) {
  const u = String(unit || "").trim().toUpperCase();
  const belongs = UNIT_SYSTEM_OF[u] ?? null;
  const target = String(system || "").trim().toLowerCase();
  if (belongs === null || (target !== "imperial" && target !== "metric") || belongs === target) return u;
  return UNIT_COUNTERPART[u] ?? u;
}

/** Quantity factor from one unit to another of the same dimension (price ÷ it). */
export function unitRatio(from, to) {
  const f = String(from || "").trim().toUpperCase();
  const t = String(to || "").trim().toUpperCase();
  if (f === t || !UNITS[f] || !UNITS[t] || UNITS[f].dim !== UNITS[t].dim) return 1;
  const factor = unitFactor(f);
  return factor > 0 ? unitFactor(t) / factor : 1;
}

export function geometryOf(element, typeGeometry = {}) {
  const type = String(element?.type || "");
  return typeGeometry[type] ?? DEFAULT_GEOMETRY[type] ?? null;
}

// ─── Geometry ───────────────────────────────────────────────────────────────

export function points(element) {
  const out = [];
  for (const p of element?.points || []) {
    if (Array.isArray(p) && p.length >= 2 && Number.isFinite(Number(p[0])) && Number.isFinite(Number(p[1])) && p[0] !== "" && p[1] !== "") {
      out.push([Number(p[0]), Number(p[1])]);
    }
  }
  return out;
}

export function distance(a, b) {
  return Math.hypot(Number(b[0]) - Number(a[0]), Number(b[1]) - Number(a[1]));
}

export function polylineLength(pts) {
  let sum = 0;
  for (let i = 1; i < pts.length; i++) sum += distance(pts[i - 1], pts[i]);
  return sum;
}

export function polygonArea(pts) {
  const n = pts.length;
  if (n < 3) return 0;
  let sum = 0;
  for (let i = 0; i < n; i++) {
    const p = pts[i];
    const q = pts[(i + 1) % n];
    sum += p[0] * q[1] - q[0] * p[1];
  }
  return Math.abs(sum) / 2;
}

export function polygonPerimeter(pts) {
  const n = pts.length;
  if (n < 3) return 0;
  let sum = 0;
  for (let i = 0; i < n; i++) sum += distance(pts[i], pts[(i + 1) % n]);
  return sum;
}

export function pointSegmentDistance(p, a, b) {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const len = dx * dx + dy * dy;
  if (len <= 0) return distance(p, a);
  const t = Math.max(0, Math.min(1, ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / len));
  return distance(p, [a[0] + t * dx, a[1] + t * dy]);
}

export function polygonCentroid(pts) {
  if (!pts.length) return [0, 0];
  let x = 0;
  let y = 0;
  for (const p of pts) {
    x += p[0];
    y += p[1];
  }
  return [x / pts.length, y / pts.length];
}

/** Raw measurements of one element, in metres. */
export function measure(element, elements = [], typeGeometry = {}) {
  const geometry = geometryOf(element, typeGeometry);
  const pts = points(element);
  const thickness = Math.max(0, Number(element?.thickness) || 0);
  const m = {
    geometry,
    length: 0,
    height: 0,
    width: 0,
    gross_area: 0,
    openings_area: 0,
    net_area: 0,
    perimeter: 0,
    thickness,
    count: 1,
  };

  switch (geometry) {
    case "line": {
      const length = polylineLength(pts);
      const height = Math.max(0, Number(element.height) || 0);
      const gross = length * height;
      let openings = 0;
      const id = String(element.id || "");
      for (const other of elements) {
        if (other && id !== "" && String(other.wallId || "") === id && geometryOf(other, typeGeometry) === "opening") {
          openings += Math.max(0, Number(other.width) || 0) * Math.max(0, Number(other.height) || 0);
        }
      }
      m.length = length;
      m.height = height;
      m.perimeter = length;
      m.gross_area = gross;
      m.openings_area = Math.min(openings, gross);
      m.net_area = Math.max(0, gross - openings);
      break;
    }
    case "polygon": {
      const area = polygonArea(pts);
      m.gross_area = area;
      m.net_area = area;
      m.perimeter = polygonPerimeter(pts);
      m.length = m.perimeter;
      break;
    }
    case "opening": {
      const w = Math.max(0, Number(element.width) || 0);
      const h = Math.max(0, Number(element.height) || 0);
      m.width = w;
      m.height = h;
      m.length = w;
      m.gross_area = w * h;
      m.net_area = w * h;
      m.perimeter = 2 * (w + h);
      break;
    }
    case "point":
      m.count = Math.max(0, Number(element.count ?? 1) || 0);
      break;
  }
  return m;
}

// ─── Quantities ─────────────────────────────────────────────────────────────

export function resolveBasis(geometry, unitDim, calcBasis, rules) {
  if (geometry === null || geometry === undefined) return null;
  if (unitDim === "count" || unitDim === "time") return "count";
  if (geometry === "point") return null;

  const basis = BASES.includes(calcBasis) ? calcBasis : "auto";
  if (basis !== "auto" && BASIS_DIMENSION[basis] === unitDim) return basis;

  switch (unitDim) {
    case "area":
      return geometry === "line" && rules.deduct_openings ? "net_area" : "gross_area";
    case "length":
      return geometry === "polygon" ? "perimeter" : "length";
    case "volume":
      return "volume";
  }
  return null;
}

export function quantity(m, unit, calcBasis, rules) {
  const u = String(unit || "").toUpperCase();
  const dim = unitDimension(u);
  const fail = (reason) => ({ ok: false, reason, basis: null, si_qty: 0, qty: 0 });
  if (dim === null) return fail("unknown_unit");

  const basis = resolveBasis(m.geometry, dim, calcBasis, rules);
  if (basis === null) return fail("unit_incompatible");

  let si;
  switch (basis) {
    case "gross_area":
      si = m.gross_area;
      break;
    case "net_area":
      si = m.net_area;
      break;
    case "length":
      si = m.length;
      break;
    case "perimeter":
      si = m.perimeter;
      break;
    case "volume": {
      const area = m.geometry === "line" && !rules.deduct_openings ? m.gross_area : m.net_area;
      si = area * m.thickness;
      break;
    }
    default:
      si = m.count;
  }
  const qty = dim === "count" || dim === "time" ? si : si * unitFactor(u);
  return { ok: true, reason: null, basis, si_qty: si, qty: round(qty, 4) };
}

export function breakdown(m, q, unit) {
  return {
    geometry: m.geometry,
    basis: q.basis,
    unit: String(unit || "").toUpperCase(),
    length: round(m.length, 4),
    height: round(m.height, 4),
    width: round(m.width, 4),
    thickness: round(m.thickness, 4),
    gross_area: round(m.gross_area, 4),
    openings_area: round(m.openings_area, 4),
    net_area: round(m.net_area, 4),
    perimeter: round(m.perimeter, 4),
    count: round(m.count, 4),
    si_qty: round(q.si_qty, 4),
    qty: q.qty,
  };
}

// ─── Pricing ────────────────────────────────────────────────────────────────

export function salePrice(p) {
  const base = (Number(p?.material_price) || 0) + (Number(p?.labor_price) || 0) + (Number(p?.equipment_price) || 0);
  return base * (1 + (Number(p?.margin_pct) || 0) / 100);
}

export function priceSource(item, rules, listType = "standard", now = Date.now()) {
  if (!item || salePrice(item) <= 0) return "missing";
  const days = Number(rules.stale_after_days) || 0;
  const updated = item.price_updated_at || item.updated_at;
  if (days > 0 && updated) {
    const ts = Date.parse(String(updated).replace(" ", "T"));
    if (!Number.isNaN(ts) && now - ts > days * 86400000) return "stale";
  }
  return listType === "client" ? "client" : "price_list";
}

/** One bill-of-quantities line: waste, rounding, discount and minimum price. */
export function line(row, rules) {
  const override = row.qty_override;
  const base = override !== null && override !== undefined && override !== "" ? Number(override) : Number(row.geo_qty) || 0;
  const waste = rules.apply_waste ? Number(row.waste_pct) || 0 : 0;
  const qty = roundTo(Math.max(0, base) * (1 + waste / 100), rules.qty_decimals, rules.round_qty_up);

  const unitPrice = round(Number(row.unit_price) || 0, rules.money_decimals);
  const discount = Math.max(0, Math.min(100, Number(row.discount_pct) || 0));
  const net = qty * unitPrice * (1 - discount / 100);

  const min = Number(row.min_price) || 0;
  const minApplied = min > 0 && qty > 0 && net < min;
  return {
    qty_final: qty,
    line_total: round(minApplied ? min : net, rules.money_decimals),
    min_applied: minApplied,
  };
}

export function totals(rows, taxRate, rules) {
  let subtotal = 0;
  let missing = 0;
  let included = 0;
  for (const row of rows) {
    if (!truthy(row.include_in_quote ?? 1)) continue;
    included++;
    if (row.price_source === "missing") missing++;
    subtotal += Number(row.line_total) || 0;
  }
  const d = rules.money_decimals;
  subtotal = round(subtotal, d);
  const tax = round((subtotal * (Number(taxRate) || 0)) / 100, d);
  return {
    subtotal,
    tax_amount: tax,
    total: round(subtotal + tax, d),
    missing_count: missing,
    included_count: included,
  };
}

// ─── Validation (rules for leaving the drawing screen) ──────────────────────

const issue = (level, code, elementId, params = {}) => ({ level, code, element_id: elementId, params });

export function validate(drawing, itemsById, typeGeometry, unpricedTypes, rules) {
  const elements = (drawing?.elements || []).filter((e) => e && typeof e === "object");
  const byId = {};
  for (const el of elements) byId[String(el.id || "")] = el;

  const issues = [];
  const missingPrices = {};
  let pricedCount = 0;

  for (const el of elements) {
    const id = String(el.id || "");
    const type = String(el.type || "");
    if (unpricedTypes.includes(type)) continue;

    const geometry = geometryOf(el, typeGeometry);
    if (geometry === null) {
      issues.push(issue("error", "unknown_type", id, { type }));
      continue;
    }
    pricedCount++;
    const m = measure(el, elements, typeGeometry);

    let geometryOk = true;
    const pts = points(el);
    if (geometry === "polygon" && pts.length < 3) {
      issues.push(issue("error", "invalid_geometry", id, { reason: "polygon_points" }));
      geometryOk = false;
    } else if (geometry === "line" && pts.length < 2) {
      issues.push(issue("error", "invalid_geometry", id, { reason: "line_points" }));
      geometryOk = false;
    } else if (geometry === "point" && pts.length < 1) {
      issues.push(issue("error", "invalid_geometry", id, { reason: "point_position" }));
      geometryOk = false;
    } else if (geometry === "opening") {
      const wall = byId[String(el.wallId || "")];
      if (!wall || geometryOf(wall, typeGeometry) !== "line") {
        issues.push(issue("error", "invalid_geometry", id, { reason: "opening_without_wall" }));
        geometryOk = false;
      } else {
        const wallLength = polylineLength(points(wall));
        const end = Math.max(0, Number(el.offset) || 0) + (Number(el.width) || 0);
        if (end > wallLength + CONNECT_TOLERANCE) {
          issues.push(issue("error", "invalid_geometry", id, { reason: "opening_outside_wall" }));
          geometryOk = false;
        }
        const wallHeight = Number(wall.height) || 0;
        if (wallHeight > 0 && (Number(el.height) || 0) > wallHeight + CONNECT_TOLERANCE) {
          issues.push(issue("error", "invalid_geometry", id, { reason: "opening_taller_than_wall" }));
          geometryOk = false;
        }
      }
    }

    let hasDims = false;
    switch (geometry) {
      case "line":
        hasDims = m.length > 0 && m.height > 0;
        break;
      case "polygon":
        hasDims = m.gross_area > 0;
        break;
      case "opening":
        hasDims = m.width > 0 && m.height > 0;
        break;
      case "point":
        hasDims = m.count > 0;
        break;
    }
    if (geometryOk && !hasDims) issues.push(issue("error", "no_dimensions", id));

    const materialId = el.materialId;
    if (materialId === null || materialId === undefined || materialId === "") {
      issues.push(issue("error", "no_material", id));
      continue;
    }
    const item = itemsById[String(materialId)];
    if (!item) {
      issues.push(issue("error", "material_not_found", id));
      continue;
    }

    const q = quantity(m, String(item.unit || ""), String(item.calc_basis || "auto"), rules);
    if (!q.ok) {
      issues.push(issue("error", "unit_incompatible", id, { unit: String(item.unit || "").toUpperCase() }));
      continue;
    }
    if (q.basis === "volume" && m.thickness <= 0) issues.push(issue("error", "no_thickness", id));
    if (salePrice(item) <= 0) missingPrices[String(materialId)] = String(item.name_en || "");
  }

  const walls = elements.filter((e) => geometryOf(e, typeGeometry) === "line" && !unpricedTypes.includes(String(e.type || "")));
  if (walls.length > 1) {
    walls.forEach((wall, i) => {
      const pts = points(wall);
      if (pts.length < 2) return;
      for (const end of [pts[0], pts[pts.length - 1]]) {
        if (!isConnected(end, walls, i)) {
          issues.push(issue("warning", "unconnected_wall", String(wall.id || "")));
          break;
        }
      }
    });
  }

  if (pricedCount === 0) issues.push(issue("error", "empty_drawing", null));
  for (const [materialId, name] of Object.entries(missingPrices)) {
    issues.push(issue("warning", "missing_price", null, { material_id: materialId, name }));
  }
  return issues;
}

function isConnected(end, walls, selfIndex) {
  for (let j = 0; j < walls.length; j++) {
    if (j === selfIndex) continue;
    const pts = points(walls[j]);
    for (let k = 1; k < pts.length; k++) {
      if (pointSegmentDistance(end, pts[k - 1], pts[k]) <= CONNECT_TOLERANCE) return true;
    }
  }
  return false;
}

export function hasErrors(issues) {
  return issues.some((i) => i.level === "error");
}

/** True when not even a manual approval can produce a quote from this drawing. */
export function hasHardErrors(issues) {
  return issues.some((i) => i.level === "error" && HARD_ERRORS.includes(i.code));
}

/** Whether the user may approve these errors and continue anyway. */
export function canOverrideIssues(issues) {
  return hasErrors(issues) && !hasHardErrors(issues);
}
