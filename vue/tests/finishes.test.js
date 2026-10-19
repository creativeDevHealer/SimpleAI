import assert from "node:assert/strict";
import test from "node:test";
import { applyFinish, estimateTotal, finishOf, roomOf, targetsFor } from "../src/utils/finishes.js";
import { roomScanToElements } from "../src/utils/arScanner.js";
import { normalizeRules } from "../src/utils/quoteCalc.js";

// The seeded system catalogue (SeedQuotePricingCatalog), as the quote API presents it.
const item = (id, element_type, name_en, unit, material_price, labor_price, waste_pct) => ({
  id, element_type, name_en, unit, material_price, labor_price, equipment_price: 0, waste_pct, margin_pct: 20, min_price: 0, calc_basis: "auto",
});
const CATALOG = [
  item(1, "wall", 'Drywall 1/2" regular', "SF", 0.65, 1.1, 10),
  item(7, "floor", "Luxury vinyl plank (LVP)", "SF", 2.5, 2.0, 10),
  item(8, "floor", "Ceramic tile 12x12", "SF", 3.0, 5.0, 12),
  item(11, "ceiling", 'Drywall ceiling 1/2"', "SF", 0.7, 1.4, 10),
  item(14, "door", "Interior door, prehung", "EA", 180, 150, 0),
  item(16, "window", "Vinyl window, standard", "EA", 350, 200, 0),
];
const itemsById = Object.fromEntries(CATALOG.map((i) => [String(i.id), i]));
const typeGeometry = { wall: "line", floor: "polygon", ceiling: "polygon", room: "polygon", door: "opening", window: "opening" };
const types = Object.keys(typeGeometry).map((code) => ({ code, is_active: true }));
const defaults = { wall: 1, floor: 7, ceiling: 11, door: 14, window: 16 };

// The L-shaped room that was scanned, saved and priced on dev on 2026-10-19.
const L_ROOM = {
  corners: [{ x: 0, z: 0 }, { x: 4.2, z: 0 }, { x: 4.2, z: 2.5 }, { x: 2.5, z: 2.5 }, { x: 2.5, z: 3.8 }, { x: 0, z: 3.8 }],
  wallHeightM: 2.6,
  openings: [
    { wallIndex: 0, offsetM: 1.0, widthM: 0.9, heightM: 2.1, type: "door" },
    { wallIndex: 1, offsetM: 0.6, widthM: 1.2, heightM: 1.2, type: "window" },
  ],
};
const scanned = () => roomScanToElements(L_ROOM, { types, defaultMaterial: (t) => defaults[t] ?? null });
const ctx = { itemsById, typeGeometry, unpricedTypes: ["room"], rules: normalizeRules({}), unitSystem: "metric" };

test("the estimate matches the total the server calculated for the same room", () => {
  const totals = estimateTotal(scanned(), ctx);
  assert.equal(totals.total, 3297.45);
  assert.equal(totals.included_count, 10);
});

test("changing the floor in 3D changes the estimate by the floor's price difference", () => {
  const elements = scanned();
  const floor = elements.find((e) => e.type === "floor");
  const before = estimateTotal(elements, ctx).total;
  const after = estimateTotal(applyFinish(elements, [floor.id], { materialId: 8 }), ctx).total;
  assert.ok(after > before, "tile costs more than vinyl plank");
});

test("a colour is how a surface looks, never what it costs", () => {
  const elements = scanned();
  const walls = elements.filter((e) => e.type === "wall").map((e) => e.id);
  const painted = applyFinish(elements, walls, { color: "#a9b59a" });
  assert.equal(estimateTotal(painted, ctx).total, estimateTotal(elements, ctx).total);
  assert.ok(painted.filter((e) => e.type === "wall").every((e) => e.color === "#a9b59a"));
  // Clearing it removes the key rather than storing null.
  const cleared = applyFinish(painted, walls, { color: null });
  assert.ok(cleared.every((e) => !("color" in e)));
});

test("the look of a material is read from its name, in English and Hebrew", () => {
  assert.equal(finishOf({ name_en: "Ceramic tile 12x12" }, "floor").texture, "tile");
  assert.equal(finishOf({ name_en: "Luxury vinyl plank (LVP)" }, "floor").texture, "wood");
  assert.equal(finishOf({ name_en: "x", name_he: "ריצוף שיש" }, "floor").texture, "marble");
  assert.equal(finishOf({ name_en: "Carpet" }, "floor").texture, "carpet");
  assert.equal(finishOf({ name_en: "Concrete block wall" }, "wall").texture, "brick");
  assert.equal(finishOf({ name_en: "Black porcelain 60x60" }, "floor").color, "#2b2b2b");
  assert.equal(finishOf(null, "ceiling").texture, "paint");
});

test("a colour set in the price list, then one picked in 3D, take precedence in that order", () => {
  const tile = { name_en: "Ceramic tile", finish_color: "#112233", finish_texture: "stone" };
  assert.deepEqual([finishOf(tile, "floor").texture, finishOf(tile, "floor").color], ["stone", "#112233"]);
  assert.equal(finishOf(tile, "floor", "#AABBCC").color, "#aabbcc");
  assert.equal(finishOf({ name_en: "Tile", finish_color: "red", finish_texture: "lava" }, "floor").texture, "tile");
});

test("a finish applies to one element, one room, or every room", () => {
  const a = scanned();
  const b = scanned();
  const elements = [...a, ...b];
  const roomA = a.find((e) => e.type === "room").id;
  assert.equal(targetsFor(elements, "wall").length, 12);
  assert.equal(targetsFor(elements, "wall", { roomId: roomA }).length, 6);
  const door = a.find((e) => e.type === "door");
  assert.equal(roomOf(door, elements), roomA, "an opening belongs to its wall's room");
  assert.deepEqual(targetsFor(elements, "door", { elementId: door.id }).map((e) => e.id), [door.id]);
});
