/**
 * Pure operations on quote drawings (simpleai.pdf, screen 3.1).
 * Coordinates are metres; every function returns new objects.
 */
import { distance, points, polygonCentroid, polylineLength } from "./quoteCalc.js";

/** Vertices closer than this (metres) are the same corner. */
export const VERTEX_TOLERANCE = 0.01;

export const r4 = (v) => Math.round(Number(v) * 10000) / 10000;
export const pt = (p) => [r4(p[0]), r4(p[1])];

export function newElementId(prefix = "el") {
  return `${prefix}_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;
}

export function rectCorners(a, b) {
  const x1 = Math.min(a[0], b[0]);
  const y1 = Math.min(a[1], b[1]);
  const x2 = Math.max(a[0], b[0]);
  const y2 = Math.max(a[1], b[1]);
  return [[x1, y1], [x2, y1], [x2, y2], [x1, y2]].map(pt);
}

export function pointInPolygon(p, poly) {
  let inside = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const [xi, yi] = poly[i];
    const [xj, yj] = poly[j];
    if (yi > p[1] !== yj > p[1] && p[0] < ((xj - xi) * (p[1] - yi)) / (yj - yi || 1e-12) + xi) inside = !inside;
  }
  return inside;
}

/** The room whose outline contains a point, if any. */
export function roomAt(elements, p) {
  for (const el of elements) {
    if (el.type === "room" && pointInPolygon(p, points(el))) return el.id;
  }
  return undefined;
}

function withMaterial(el, defaultMaterial) {
  const id = defaultMaterial ? defaultMaterial(el.type) : null;
  return id ? { ...el, materialId: id } : el;
}

/**
 * A room drawn as a rectangle: the room outline, walls A–D (clockwise from the
 * top), the floor and — when the catalog has it — the ceiling. They share
 * corners, so dragging a corner reshapes all of them together.
 */
export function makeRoom(a, b, { types = [], elements = [], defaultMaterial = null, labels = {} } = {}) {
  const corners = rectCorners(a, b);
  const byCode = Object.fromEntries(types.map((t) => [t.code, t]));
  const height = Number(byCode.room?.default_height || byCode.wall?.default_height || 2.438);
  const roomId = newElementId("room");
  const number = elements.filter((e) => e.type === "room").length + 1;

  const out = [{ id: roomId, type: "room", label: `${labels.room || "Room"} ${number}`, points: corners, height }];
  ["A", "B", "C", "D"].forEach((letter, i) => {
    out.push(
      withMaterial(
        {
          id: newElementId("wall"),
          type: "wall",
          room: roomId,
          label: `${labels.wall || "Wall"} ${letter}`,
          points: [corners[i], corners[(i + 1) % 4]],
          height,
          thickness: 0.12,
        },
        defaultMaterial,
      ),
    );
  });
  for (const surface of ["floor", "ceiling"]) {
    const type = byCode[surface];
    if (types.length && (!type || type.is_active === false)) continue;
    out.push(
      withMaterial(
        { id: newElementId(surface), type: surface, room: roomId, label: labels[surface] || surface[0].toUpperCase() + surface.slice(1), points: corners },
        defaultMaterial,
      ),
    );
  }
  return out;
}

/**
 * The same room, built from an arbitrary polygon instead of a rectangle.
 *
 * A room measured with AR comes back as the corners the user walked, which is
 * rarely four and rarely square, so `makeRoom`'s rectangle cannot represent it.
 * Everything else follows makeRoom exactly: one wall per edge sharing its
 * corners with its neighbours, a floor, a ceiling when the catalog has one, and
 * the same ids, labels, thickness and material rules.
 *
 * Coordinates are metres, like every other drawing in the app.
 *
 * `open: true` is an outline the user finished without closing (three walls
 * in a U, or even a single wall): only the measured walls are created - the
 * last corner is not joined to the first - and NO floor or ceiling is made:
 * an open outline has no area, and an area from an imaginary closing line
 * would be invented (client's spec, section 12). The room says so
 * (`meta.outline: "open"`), so the missing area is explained, not zero.
 *
 * The scan's provenance is kept on the elements:
 * - `closingCompleted`: the closing wall was completed geometrically, not
 *   measured -> its `meta.geometry` is "completed";
 * - `computedPoints`: corners calculated from two walls (hidden corner) ->
 *   the room's `meta.computed_points`;
 * - `heightSource`: "default" when the 2.80 m default was kept -> each
 *   wall's `meta.height_source`, so a wall area is marked as based on a
 *   height that was not measured.
 */
export function makeRoomFromPolygon(
  corners,
  { types = [], elements = [], defaultMaterial = null, labels = {}, height = null, open = false, closingCompleted = false, computedPoints = [], heightSource = null } = {},
) {
  const points = (corners || [])
    .filter((p) => Array.isArray(p) && Number.isFinite(Number(p[0])) && Number.isFinite(Number(p[1])))
    .map((p) => [Number(p[0]), Number(p[1])]);
  if (points.length < (open ? 2 : 3)) return [];

  const byCode = Object.fromEntries(types.map((t) => [t.code, t]));
  const wallHeight = Number(height) > 0
    ? Number(height)
    : Number(byCode.room?.default_height || byCode.wall?.default_height || 2.438);

  const roomId = newElementId("room");
  const number = elements.filter((e) => e.type === "room").length + 1;

  const roomMeta = {};
  if (open) roomMeta.outline = "open";
  if (computedPoints.length) roomMeta.computed_points = computedPoints.map(pt);
  const out = [{
    id: roomId,
    type: "room",
    label: `${labels.room || "Room"} ${number}`,
    points,
    height: wallHeight,
    ...(Object.keys(roomMeta).length ? { meta: roomMeta } : {}),
  }];

  const wallMeta = (i) => {
    const meta = {};
    if (closingCompleted && i === points.length - 1) meta.geometry = "completed";
    if (heightSource === "default" || heightSource === "entered") meta.height_source = heightSource;
    return Object.keys(meta).length ? { meta } : {};
  };

  points.forEach((corner, i) => {
    if (open && i === points.length - 1) return;
    out.push(
      withMaterial(
        {
          id: newElementId("wall"),
          type: "wall",
          room: roomId,
          label: `${labels.wall || "Wall"} ${wallLetter(i)}`,
          points: [corner, points[(i + 1) % points.length]],
          height: wallHeight,
          thickness: 0.12,
          ...wallMeta(i),
        },
        defaultMaterial,
      ),
    );
  });

  if (open) return out;

  for (const surface of ["floor", "ceiling"]) {
    const type = byCode[surface];
    if (types.length && (!type || type.is_active === false)) continue;
    out.push(
      withMaterial(
        { id: newElementId(surface), type: surface, room: roomId, label: labels[surface] || surface[0].toUpperCase() + surface.slice(1), points },
        defaultMaterial,
      ),
    );
  }
  return out;
}

/**
 * Square up a room traced by hand (in AR, corner by corner).
 *
 * Tapped corners are never exact, so a rectangular room comes back with
 * 87° and 93° corners and looks crooked on the drawing. When every wall is
 * within `toleranceDeg` of a common right-angle grid, each wall is snapped to
 * that grid and the outline is closed exactly: lengths along each axis are
 * balanced so opposite sides agree, splitting the difference between them.
 *
 * Returns `null` when the room is not a right-angled room (a genuinely angled
 * wall, a bay) — it is then left exactly as measured. Otherwise returns
 * `{ corners, scale }`, where `scale[i]` is how much wall i (corner i → i+1)
 * was stretched, so things placed along it can follow.
 */
export function squareCorners(corners, { toleranceDeg = 12 } = {}) {
  const pts = (corners || []).map((p) => [Number(p[0]), Number(p[1])]);
  const n = pts.length;
  if (n < 4) return null;

  const edges = pts.map((p, i) => {
    const q = pts[(i + 1) % n];
    const dx = q[0] - p[0];
    const dy = q[1] - p[1];
    return { length: Math.hypot(dx, dy), angle: Math.atan2(dy, dx) };
  });
  if (edges.some((e) => e.length < 0.05)) return null;

  // The grid's orientation: a length-weighted mean of the wall directions,
  // folded so that walls at right angles to each other agree.
  let s = 0;
  let c = 0;
  for (const e of edges) {
    s += e.length * Math.sin(4 * e.angle);
    c += e.length * Math.cos(4 * e.angle);
  }
  const theta = Math.atan2(s, c) / 4;
  const quarter = Math.PI / 2;
  const tolerance = (toleranceDeg * Math.PI) / 180;

  const snapped = [];
  for (const e of edges) {
    const k = Math.round((e.angle - theta) / quarter);
    if (Math.abs(e.angle - theta - k * quarter) > tolerance) return null;
    snapped.push({ length: e.length, k: ((k % 4) + 4) % 4 });
  }

  // Close the outline: along each axis the walls going one way must add up
  // to the walls coming back. Meet in the middle.
  const scale = snapped.map(() => 1);
  for (const axis of [0, 1]) {
    let forward = 0;
    let back = 0;
    snapped.forEach((e) => {
      if (e.k % 2 !== axis) return;
      if (e.k < 2) forward += e.length;
      else back += e.length;
    });
    if (!forward || !back) return null;
    const target = (forward + back) / 2;
    snapped.forEach((e, i) => {
      if (e.k % 2 !== axis) return;
      scale[i] = e.k < 2 ? target / forward : target / back;
    });
  }

  const out = [pts[0]];
  for (let i = 0; i < n - 1; i++) {
    const angle = theta + snapped[i].k * quarter;
    const length = snapped[i].length * scale[i];
    const p = out[i];
    out.push([p[0] + length * Math.cos(angle), p[1] + length * Math.sin(angle)]);
  }

  // Keep the room where it was measured: same centre.
  const centre = (list) => list.reduce((acc, p) => [acc[0] + p[0] / list.length, acc[1] + p[1] / list.length], [0, 0]);
  const before = centre(pts);
  const after = centre(out);
  return {
    corners: out.map((p) => pt([p[0] + before[0] - after[0], p[1] + before[1] - after[1]])),
    scale,
  };
}

/** A, B, … Z, then AA, AB — so a 30-corner room still labels every wall. */
function wallLetter(index) {
  let label = "";
  let n = index;
  do {
    label = String.fromCharCode(65 + (n % 26)) + label;
    n = Math.floor(n / 26) - 1;
  } while (n >= 0);
  return label;
}

/** Move every vertex sitting on one of the `from` points to its `to` point. */
export function moveLinked(elements, moves, { tolerance = VERTEX_TOLERANCE } = {}) {
  if (!moves.length) return elements;
  return elements.map((el) => {
    if (!Array.isArray(el.points)) return el;
    let changed = false;
    const next = el.points.map((p) => {
      for (const m of moves) {
        if (Math.abs(p[0] - m.from[0]) <= tolerance && Math.abs(p[1] - m.from[1]) <= tolerance) {
          changed = true;
          return pt(m.to);
        }
      }
      return p;
    });
    return changed ? { ...el, points: next } : el;
  });
}

/** Keep doors and windows inside their wall after the wall got shorter. */
export function clampOpenings(elements) {
  const walls = {};
  for (const el of elements) {
    if (!el.wallId && Array.isArray(el.points) && el.points.length >= 2) walls[el.id] = el;
  }
  return elements.map((el) => {
    if (!el.wallId || !walls[el.wallId]) return el;
    const length = polylineLength(points(walls[el.wallId]));
    const width = Math.min(Number(el.width) || 0, length);
    const offset = Math.max(0, Math.min(Number(el.offset) || 0, length - width));
    return width !== el.width || offset !== el.offset ? { ...el, width: r4(width), offset: r4(offset) } : el;
  });
}

/**
 * Remove an element. Deleting a room removes its walls, floor and ceiling;
 * deleting a wall removes the doors and windows on it.
 */
export function removeElement(elements, id) {
  const target = elements.find((e) => e.id === id);
  if (!target) return elements;
  const remove = new Set([id]);
  if (target.type === "room") {
    for (const e of elements) if (e.room === id) remove.add(e.id);
  }
  for (const e of elements) if (e.wallId && remove.has(e.wallId)) remove.add(e.id);
  return elements
    .filter((e) => !remove.has(e.id))
    .map((e) => {
      if (e.room && remove.has(e.room)) {
        const { room: _room, ...rest } = e;
        return rest;
      }
      return e;
    });
}

export function translateElement(el, dx, dy) {
  if (!Array.isArray(el.points)) return el;
  return { ...el, points: el.points.map((p) => pt([p[0] + dx, p[1] + dy])) };
}

/** Moving a room moves everything that belongs to it. */
export function translateGroup(elements, id, dx, dy) {
  const target = elements.find((e) => e.id === id);
  if (!target) return elements;
  const ids = new Set([id]);
  if (target.type === "room") for (const e of elements) if (e.room === id) ids.add(e.id);
  return elements.map((e) => (ids.has(e.id) ? translateElement(e, dx, dy) : e));
}

export function projectOnSegment(p, a, b) {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const len2 = dx * dx + dy * dy;
  if (!len2) return { t: 0, point: a, dist: distance(p, a), along: 0 };
  const t = Math.max(0, Math.min(1, ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / len2));
  const q = [a[0] + t * dx, a[1] + t * dy];
  return { t, point: q, dist: distance(p, q), along: t * Math.sqrt(len2) };
}

/** Where a door/window sits on its wall, plus the wall's direction and normal. */
export function openingSegment(op, wall) {
  const pts = points(wall);
  if (pts.length < 2) return null;
  const a = pts[0];
  const b = pts[pts.length - 1];
  const len = distance(a, b) || 1;
  const ux = (b[0] - a[0]) / len;
  const uy = (b[1] - a[1]) / len;
  const s = Math.max(0, Number(op.offset) || 0);
  const w = Math.max(0, Number(op.width) || 0);
  return {
    start: [a[0] + ux * s, a[1] + uy * s],
    end: [a[0] + ux * (s + w), a[1] + uy * (s + w)],
    ux,
    uy,
    nx: -uy,
    ny: ux,
    length: len,
  };
}

export function boundsOf(elements, extraPoints = []) {
  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  const add = (p) => {
    minX = Math.min(minX, p[0]);
    minY = Math.min(minY, p[1]);
    maxX = Math.max(maxX, p[0]);
    maxY = Math.max(maxY, p[1]);
  };
  for (const el of elements) points(el).forEach(add);
  extraPoints.forEach(add);
  return Number.isFinite(minX) ? { minX, minY, maxX, maxY } : null;
}

/** Normal of a wall pointing away from its room (for dimension labels and door swings). */
export function outwardNormal(wall, elements) {
  const pts = points(wall);
  if (pts.length < 2) return [0, -1];
  const a = pts[0];
  const b = pts[pts.length - 1];
  const len = distance(a, b) || 1;
  let nx = -(b[1] - a[1]) / len;
  let ny = (b[0] - a[0]) / len;
  const room = wall.room ? elements.find((e) => e.id === wall.room) : null;
  if (room) {
    const c = polygonCentroid(points(room));
    const mid = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
    if ((mid[0] - c[0]) * nx + (mid[1] - c[1]) * ny < 0) {
      nx = -nx;
      ny = -ny;
    }
  }
  return [nx, ny];
}
