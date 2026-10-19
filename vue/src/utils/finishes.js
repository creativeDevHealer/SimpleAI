/**
 * How the finishes of a quote look, for the 3D room view.
 *
 * Every wall, floor and ceiling in a drawing is priced with a catalogue
 * material. The 3D view dresses the surface in that same material, so what the
 * customer sees and what the quote charges are always the same thing: change
 * the floor in 3D and the floor line of the quote changes with it.
 *
 * A catalogue row may say how it looks (`finish_color`, `finish_texture`, set
 * in the price list editor). Most rows never will, so the look is otherwise
 * read from the material's name, in English or Hebrew — "Ceramic tile 12x12"
 * is a tile, "פרקט" is wood — and from the element it belongs to.
 *
 * Pure functions only: the textures themselves are drawn in room3d.js.
 */
import * as calc from "./quoteCalc.js";

/** Patterns the view can draw. Mirrors PriceListItemModel::FINISH_TEXTURES. */
export const FINISH_TEXTURES = ["paint", "plaster", "wood", "tile", "marble", "stone", "concrete", "brick", "carpet", "metal", "glass"];

/**
 * The colour row of the finish panel — the shades a customer usually chooses
 * between. A colour is how a surface looks, not what it costs, so picking one
 * never changes the price.
 */
export const PALETTE = [
  { key: "white", color: "#f4f2ee" },
  { key: "warmWhite", color: "#efe8dc" },
  { key: "cream", color: "#e8dcc4" },
  { key: "beige", color: "#d6c3a3" },
  { key: "greige", color: "#b9b0a2" },
  { key: "lightGrey", color: "#cfcfcc" },
  { key: "grey", color: "#8f8f8c" },
  { key: "sage", color: "#a9b59a" },
  { key: "lightBlue", color: "#b9cddb" },
  { key: "terracotta", color: "#c07a58" },
  { key: "walnut", color: "#6b4a32" },
  { key: "charcoal", color: "#3d3d3d" },
  { key: "black", color: "#222222" },
];

// Most specific first: the first rule whose pattern matches the name wins.
const NAME_RULES = [
  [/marble|שיש/i, { texture: "marble", color: "#e9e6e1" }],
  [/carpet|rug|שטיח|מוקט/i, { texture: "carpet", color: "#8c8579" }],
  [/porcelain|ceramic|tile|פורצלן|קרמיקה|אריח|ריצוף|חרסינה/i, { texture: "tile", color: "#d9d4cb" }],
  [/shingle|רעפ/i, { texture: "tile", color: "#5a5550" }],
  [/plywood|osb|subfloor|דיקט|תת.?רצפה/i, { texture: "wood", color: "#c9a874" }],
  [/walnut|אגוז/i, { texture: "wood", color: "#6b4a32" }],
  [/parquet|laminate|lvp|vinyl plank|hardwood|oak|wood|timber|פרקט|למינציה|עץ|אלון/i, { texture: "wood", color: "#b08a5a" }],
  [/brick|לבנים/i, { texture: "brick", color: "#a0573a" }],
  [/block|בלוק/i, { texture: "brick", color: "#a8a59e" }],
  [/concrete|cement|screed|בטון|מלט/i, { texture: "concrete", color: "#9e9a93" }],
  [/stone|granite|travertine|אבן|גרניט/i, { texture: "stone", color: "#bdb5a6" }],
  [/alumin|steel|metal|iron|אלומיניום|פלדה|ברזל|מתכת/i, { texture: "metal", color: "#9aa0a6" }],
  [/glass|זכוכית/i, { texture: "glass", color: "#cfe3ee" }],
  [/plaster|stucco|טיח/i, { texture: "plaster", color: "#ece7df" }],
  [/paint|צבע/i, { texture: "paint", color: "#f2f0eb" }],
  [/drywall|gypsum|sheetrock|גבס/i, { texture: "paint", color: "#f3f1ec" }],
];

// A colour named in the material ("Black porcelain", "אריח אפור") tints it.
const COLOR_WORDS = [
  [/black|שחור/i, "#2b2b2b"],
  [/charcoal|anthracite|אנטרציט|פחם/i, "#3d3d3d"],
  [/white|לבן/i, "#f4f2ee"],
  [/cream|שמנת/i, "#e8dcc4"],
  [/beige|sand|בז|חול/i, "#d6c3a3"],
  [/grey|gray|אפור/i, "#9a9a98"],
  [/green|sage|ירוק/i, "#8fa384"],
  [/blue|כחול|תכלת/i, "#8fa9c2"],
  [/red|terracotta|אדום|טרקוטה/i, "#b0583e"],
  [/brown|חום/i, "#7a5a40"],
];

// What a surface looks like when nothing at all is known about its material.
const TYPE_DEFAULTS = {
  wall: { texture: "paint", color: "#f1eee8" },
  floor: { texture: "tile", color: "#d8d2c8" },
  ceiling: { texture: "paint", color: "#fafaf8" },
  roof: { texture: "tile", color: "#6b625a" },
  door: { texture: "paint", color: "#f1efe9" },
  window: { texture: "paint", color: "#f6f6f4" },
  opening: { texture: "paint", color: "#f1eee8" },
};

const ROUGHNESS = { paint: 0.9, plaster: 0.95, wood: 0.6, tile: 0.35, marble: 0.2, stone: 0.7, concrete: 0.9, brick: 0.95, carpet: 1, metal: 0.35, glass: 0.05 };

const isHex = (v) => typeof v === "string" && /^#[0-9a-f]{6}$/i.test(v);

/**
 * The look of one surface: { color, texture, roughness, metalness }.
 *
 * `item` is the catalogue material (or null), `type` the element type, and
 * `override` a colour chosen in the 3D view, which wins over everything.
 */
export function finishOf(item, type, override = null) {
  const base = { ...(TYPE_DEFAULTS[type] || TYPE_DEFAULTS.wall) };
  if (item) {
    const name = `${item.name_en || ""} ${item.name_he || ""}`;
    const rule = NAME_RULES.find(([re]) => re.test(name));
    if (rule) Object.assign(base, rule[1]);
    const word = COLOR_WORDS.find(([re]) => re.test(name));
    if (word) base.color = word[1];
    if (FINISH_TEXTURES.includes(item.finish_texture)) base.texture = item.finish_texture;
    if (isHex(item.finish_color)) base.color = item.finish_color.toLowerCase();
  }
  if (isHex(override)) base.color = override.toLowerCase();
  return {
    color: base.color,
    texture: base.texture,
    roughness: ROUGHNESS[base.texture] ?? 0.8,
    metalness: base.texture === "metal" ? 0.6 : 0,
  };
}

/**
 * The quote total the drawing would produce, worked out on the device.
 *
 * It follows the server's calculation (QuoteService::generateItems): the unit
 * of the quote's system, the price converted to it, waste, minimum price and
 * tax. It is an estimate for the live price in the 3D view only — the quote
 * itself is always recalculated by the server, which also knows about lines
 * edited by hand.
 */
export function estimateTotal(elements, { itemsById = {}, typeGeometry = {}, unpricedTypes = ["room"], rules, unitSystem = "metric", taxRate = 0 } = {}) {
  const r = rules || calc.normalizeRules({});
  const rows = [];
  for (const el of elements || []) {
    if (unpricedTypes.includes(el.type)) continue;
    const item = itemsById[String(el.materialId ?? "")];
    if (!item) continue;
    const unit = calc.unitForSystem(item.unit, unitSystem);
    const q = calc.quantity(calc.measure(el, elements, typeGeometry), unit, item.calc_basis || "auto", r);
    if (!q.ok) continue;
    const factor = unit === String(item.unit || "").toUpperCase() ? 1 : calc.unitFactor(item.unit) / calc.unitFactor(unit);
    const row = {
      geo_qty: q.qty,
      waste_pct: Number(item.waste_pct) || 0,
      unit_price: calc.round(calc.salePrice(item) * factor, 2),
      min_price: Number(item.min_price) || 0,
      discount_pct: 0,
      include_in_quote: 1,
    };
    rows.push({ ...row, ...calc.line(row, r) });
  }
  return calc.totals(rows, taxRate, r);
}

/** Elements a finish change applies to: one element, one room, or every room. */
export function targetsFor(elements, type, { elementId = null, roomId = null } = {}) {
  if (elementId) return elements.filter((e) => e.id === elementId);
  return elements.filter((e) => e.type === type && (!roomId || roomOf(e, elements) === roomId));
}

/** The room an element belongs to — openings through their wall. */
export function roomOf(el, elements) {
  if (el.room) return el.room;
  if (el.wallId) return elements.find((w) => w.id === el.wallId)?.room || null;
  return null;
}

/** The drawing with a material and/or colour applied to some elements. */
export function applyFinish(elements, ids, { materialId, color } = {}) {
  const set = new Set(ids);
  return elements.map((el) => {
    if (!set.has(el.id)) return el;
    const next = { ...el };
    if (materialId !== undefined) next.materialId = materialId;
    if (color === null) delete next.color;
    else if (color !== undefined) next.color = color;
    return next;
  });
}
