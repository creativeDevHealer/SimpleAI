import assert from "node:assert/strict";
import test from "node:test";
import {
  hasErrors,
  line,
  measure,
  normalizeRules,
  priceSource,
  quantity,
  round,
  salePrice,
  totals,
  validate,
} from "../src/utils/quoteCalc.js";
import { formatArea, formatLength, parseLength } from "../src/utils/quoteUnits.js";

// Same cases as tests/unit/QuoteCalculatorTest.php — the two calculators must agree.

const near = (actual, expected, delta = 1e-6) =>
  assert.ok(Math.abs(actual - expected) <= delta, `expected ${expected} ± ${delta}, got ${actual}`);

const rules = (overrides = {}) => normalizeRules(overrides);

/** 5.00 m × 2.80 m wall with a 1.5 m² door — the worked example in simpleai.pdf. */
const wallWithDoor = () => [
  { id: "w1", type: "wall", points: [[0, 0], [5, 0]], height: 2.8, thickness: 0.1, materialId: 1 },
  { id: "d1", type: "door", wallId: "w1", offset: 1, width: 1.0, height: 1.5, materialId: 2 },
];

test("wall measurement matches the spec example", () => {
  const els = wallWithDoor();
  const m = measure(els[0], els);
  near(m.length, 5);
  near(m.gross_area, 14);
  near(m.openings_area, 1.5);
  near(m.net_area, 12.5);
});

test("area units deduct openings unless the rule is off", () => {
  const els = wallWithDoor();
  const m = measure(els[0], els);
  const net = quantity(m, "M2", "auto", rules());
  assert.equal(net.basis, "net_area");
  near(net.qty, 12.5, 1e-4);

  const gross = quantity(m, "M2", "auto", rules({ deduct_openings: false }));
  assert.equal(gross.basis, "gross_area");
  near(gross.qty, 14, 1e-4);

  near(quantity(m, "M2", "gross_area", rules()).qty, 14, 1e-4);
});

test("converts to imperial units", () => {
  const els = wallWithDoor();
  const m = measure(els[0], els);
  near(quantity(m, "SF", "auto", rules()).qty, 134.5489, 1e-3);
  const lf = quantity(m, "LF", "auto", rules());
  assert.equal(lf.basis, "length");
  near(lf.qty, 16.4042, 1e-3);
});

test("volume uses thickness", () => {
  const els = wallWithDoor();
  near(quantity(measure(els[0], els), "M3", "auto", rules()).qty, 1.25, 1e-4);
});

test("polygon area and perimeter", () => {
  const floor = { id: "f", type: "floor", points: [[0, 0], [4, 0], [4, 3], [0, 3]] };
  const m = measure(floor, [floor]);
  near(m.gross_area, 12);
  near(m.perimeter, 14);
  const lf = quantity(m, "M", "auto", rules());
  assert.equal(lf.basis, "perimeter");
  near(lf.qty, 14, 1e-4);
});

test("an area unit on a point is incompatible", () => {
  const point = { id: "e", type: "electrical", points: [[1, 1]], count: 3 };
  const m = measure(point, [point]);
  assert.equal(quantity(m, "SF", "auto", rules()).ok, false);
  const each = quantity(m, "EA", "auto", rules());
  assert.equal(each.ok, true);
  near(each.qty, 3);
});

test("sale price applies the margin", () => {
  near(salePrice({ material_price: 100, labor_price: 20, equipment_price: 0, margin_pct: 25 }), 150);
});

test("a line applies waste, discount and the minimum price", () => {
  const r = rules();
  const l = line({ geo_qty: 12.5, waste_pct: 10, unit_price: 2 }, r);
  near(l.qty_final, 13.75);
  near(l.line_total, 27.5);

  near(line({ geo_qty: 10, unit_price: 10, discount_pct: 20 }, r).line_total, 80);

  const minimum = line({ geo_qty: 1, unit_price: 10, min_price: 150 }, r);
  assert.equal(minimum.min_applied, true);
  near(minimum.line_total, 150);

  near(line({ geo_qty: 12.5, qty_override: 20, unit_price: 1 }, r).qty_final, 20);
  near(line({ geo_qty: 10.001, unit_price: 1 }, rules({ round_qty_up: true, qty_decimals: 0 })).qty_final, 11);
});

test("totals skip excluded rows and count missing prices", () => {
  const t = totals(
    [
      { line_total: 100, include_in_quote: 1, price_source: "price_list" },
      { line_total: 50, include_in_quote: 0, price_source: "price_list" },
      { line_total: 0, include_in_quote: 1, price_source: "missing" },
    ],
    17,
    rules(),
  );
  near(t.subtotal, 100);
  near(t.tax_amount, 17);
  near(t.total, 117);
  assert.equal(t.missing_count, 1);
  assert.equal(t.included_count, 2);
});

test("price source", () => {
  const r = rules({ stale_after_days: 30 });
  const now = Date.parse("2026-09-10T12:00:00");
  assert.equal(priceSource(null, r, "standard", now), "missing");
  assert.equal(priceSource({ material_price: 0 }, r, "standard", now), "missing");
  assert.equal(priceSource({ material_price: 5, price_updated_at: "2026-01-01 00:00:00" }, r, "standard", now), "stale");
  assert.equal(priceSource({ material_price: 5, price_updated_at: "2026-09-01 00:00:00" }, r, "standard", now), "price_list");
  assert.equal(priceSource({ material_price: 5, price_updated_at: "2026-09-01 00:00:00" }, r, "client", now), "client");
});

test("validation blocks a missing material and warns on a missing price", () => {
  const items = {
    1: { id: 1, unit: "SF", material_price: 1, name_en: "Drywall" },
    2: { id: 2, unit: "EA", material_price: 0, name_en: "Door" },
  };
  const drawing = {
    elements: [...wallWithDoor(), { id: "f1", type: "floor", points: [[0, 0], [5, 0], [5, 4], [0, 4]] }],
  };
  const issues = validate(drawing, items, {}, ["room"], rules());
  const codes = issues.map((i) => i.code);
  assert.ok(codes.includes("no_material"));
  assert.ok(codes.includes("missing_price"));
  assert.equal(hasErrors(issues), true);
});

test("validation rejects openings outside their wall", () => {
  const items = { 1: { id: 1, unit: "SF", material_price: 1 }, 2: { id: 2, unit: "EA", material_price: 1 } };
  const drawing = {
    elements: [
      { id: "w1", type: "wall", points: [[0, 0], [2, 0]], height: 2.5, materialId: 1 },
      { id: "d1", type: "door", wallId: "w1", offset: 1.5, width: 0.9, height: 2.0, materialId: 2 },
    ],
  };
  assert.equal(validate(drawing, items, {}, ["room"], rules())[0].params.reason, "opening_outside_wall");
});

test("validation warns about unconnected walls", () => {
  const items = { 1: { id: 1, unit: "SF", material_price: 1 } };
  const drawing = {
    elements: [
      { id: "a", type: "wall", points: [[0, 0], [4, 0]], height: 2.5, materialId: 1 },
      { id: "b", type: "wall", points: [[4, 0], [4, 3]], height: 2.5, materialId: 1 },
      { id: "c", type: "wall", points: [[10, 10], [12, 10]], height: 2.5, materialId: 1 },
    ],
  };
  const issues = validate(drawing, items, {}, ["room"], rules());
  assert.equal(hasErrors(issues), false);
  assert.deepEqual(
    issues.filter((i) => i.code === "unconnected_wall").map((i) => i.element_id),
    ["a", "b", "c"],
  );
});

// ─── Rounding parity and unit formatting ────────────────────────────────────

test("round() matches PHP half-away-from-zero", () => {
  assert.equal(round(1.005, 2), 1.01);
  assert.equal(round(2.675, 2), 2.68);
  assert.equal(round(-1.5, 0), -2);
  assert.equal(round(12.3456, 4), 12.3456);
});

test("formats and parses lengths", () => {
  assert.equal(formatLength(5, "imperial"), `16' 5"`);
  assert.equal(formatLength(5, "metric"), "5.00 m");
  assert.equal(formatArea(12.5, "imperial"), "134.5 SF");
  near(parseLength(`12' 6"`, "imperial"), 12.5 * 0.3048);
  near(parseLength("12'6", "imperial"), 12.5 * 0.3048);
  near(parseLength('6"', "imperial"), 0.5 * 0.3048);
  near(parseLength("10", "imperial"), 3.048);
  near(parseLength("2.5", "metric"), 2.5);
  near(parseLength("250cm", "imperial"), 2.5);
  assert.equal(parseLength("abc", "imperial"), null);
});
