/**
 * The quote's drawing as a 3D room you can stand in.
 *
 * Built straight from the drawing elements — the same walls, openings, floors
 * and ceilings the quote is priced from — so nothing here is a separate model
 * that could drift from the quote. Geometry is metres; a drawing point [x, y]
 * is the world point (x, 0, y), with y up.
 *
 * Two ways to look at it, like a property tour:
 *   inside   – standing in a room at eye height, dragging to look around 360°
 *   overview – the whole plan from above, ceilings off, orbit and zoom
 *
 * Surfaces are dressed in their catalogue material (finishes.js). Textures are
 * drawn on a canvas at real-world scale, so they need no image files and work
 * offline in the app.
 */
import * as THREE from "three";
import { OrbitControls } from "three/addons/controls/OrbitControls.js";
import { RoomEnvironment } from "three/addons/environments/RoomEnvironment.js";
import { distance, points, polygonCentroid } from "./quoteCalc.js";
import { pointInPolygon } from "./drawingOps.js";
import { finishOf } from "./finishes.js";

export const EYE_HEIGHT = 1.55;
const DEFAULT_HEIGHT = 2.438;
const WINDOW_SILL = 0.9;
const TRIM_COLOR = "#f3f1ec";

// Metres of surface one texture tile covers.
const TILE_METRES = { paint: 2, plaster: 1.6, wood: 1.2, tile: 1.2, marble: 1.6, stone: 1.2, concrete: 2, brick: 1.2, carpet: 1, metal: 1, glass: 1 };
const TEXTURE_PX = 512;

// ─── Textures ───────────────────────────────────────────────────────────────

function seeded(key) {
  let h = 2166136261;
  for (let i = 0; i < key.length; i++) h = Math.imul(h ^ key.charCodeAt(i), 16777619);
  return () => {
    h += 0x6d2b79f5;
    let t = h;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

function rgb(hex) {
  const n = parseInt(String(hex).slice(1), 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

/** The colour lightened (amount > 0) or darkened (amount < 0), as CSS. */
function shade(hex, amount, alpha = 1) {
  const [r, g, b] = rgb(hex).map((c) => Math.round(Math.max(0, Math.min(255, amount >= 0 ? c + (255 - c) * amount : c * (1 + amount)))));
  return alpha === 1 ? `rgb(${r},${g},${b})` : `rgba(${r},${g},${b},${alpha})`;
}

function speckle(ctx, size, rand, count, hex, spread, alpha, radius = 1) {
  for (let i = 0; i < count; i++) {
    ctx.fillStyle = shade(hex, (rand() - 0.5) * spread, alpha);
    ctx.fillRect(rand() * size, rand() * size, radius, radius);
  }
}

/** Draw one tile of a finish onto a square canvas of `size` px. */
function paintFinish(ctx, size, { texture, color }, rand) {
  const px = size / (TILE_METRES[texture] || 1); // pixels per metre
  ctx.fillStyle = color;
  ctx.fillRect(0, 0, size, size);

  switch (texture) {
    case "wood": {
      const plank = 0.2 * px;
      for (let x = 0, col = 0; x < size; x += plank, col++) {
        // Planks of random length, ends staggered column to column.
        let y = -rand() * size;
        while (y < size) {
          const len = (0.6 + rand() * 0.9) * px;
          ctx.fillStyle = shade(color, (rand() - 0.5) * 0.22);
          ctx.fillRect(x, y, plank, len);
          ctx.strokeStyle = shade(color, -0.25, 0.25);
          for (let g = 0; g < 7; g++) {
            const gx = x + rand() * plank;
            ctx.lineWidth = 0.6 + rand();
            ctx.beginPath();
            ctx.moveTo(gx, y);
            ctx.bezierCurveTo(gx + (rand() - 0.5) * 6, y + len / 3, gx + (rand() - 0.5) * 6, y + (2 * len) / 3, gx + (rand() - 0.5) * 4, y + len);
            ctx.stroke();
          }
          ctx.fillStyle = shade(color, -0.4, 0.6);
          ctx.fillRect(x, y + len - 1, plank, 1.5);
          y += len;
        }
        ctx.fillStyle = shade(color, -0.45, 0.7);
        ctx.fillRect(x, 0, 1.5, size);
      }
      break;
    }
    case "tile":
    case "stone": {
      const tile = (texture === "tile" ? 0.6 : 0.4) * px;
      const spread = texture === "tile" ? 0.06 : 0.18;
      for (let y = 0; y < size; y += tile) {
        for (let x = 0; x < size; x += tile) {
          ctx.fillStyle = shade(color, (rand() - 0.5) * spread);
          ctx.fillRect(x, y, tile, tile);
        }
      }
      speckle(ctx, size, rand, texture === "stone" ? 9000 : 2500, color, 0.25, 0.35, 1.5);
      ctx.fillStyle = shade(color, -0.3);
      for (let v = 0; v < size; v += tile) {
        ctx.fillRect(v, 0, 3, size);
        ctx.fillRect(0, v, size, 3);
      }
      break;
    }
    case "marble": {
      speckle(ctx, size, rand, 3000, color, 0.08, 0.5, 2);
      ctx.lineCap = "round";
      for (let v = 0; v < 10; v++) {
        ctx.strokeStyle = shade(color, -0.35 - rand() * 0.35, 0.35 + rand() * 0.4);
        ctx.lineWidth = 0.8 + rand() * 2.6;
        ctx.beginPath();
        let x = rand() * size;
        let y = 0;
        ctx.moveTo(x, y);
        while (y < size) {
          const nx = x + (rand() - 0.5) * 80;
          const ny = y + 30 + rand() * 60;
          ctx.quadraticCurveTo(x + (rand() - 0.5) * 60, (y + ny) / 2, nx, ny);
          x = nx;
          y = ny;
        }
        ctx.stroke();
      }
      ctx.fillStyle = shade(color, -0.15, 0.6);
      ctx.fillRect(0, 0, size, 2);
      ctx.fillRect(0, 0, 2, size);
      break;
    }
    case "brick": {
      const bw = 0.3 * px;
      const bh = 0.1 * px;
      ctx.fillStyle = shade(color, 0.35);
      ctx.fillRect(0, 0, size, size);
      for (let y = 0, row = 0; y < size; y += bh, row++) {
        for (let x = row % 2 ? -bw / 2 : 0; x < size; x += bw) {
          ctx.fillStyle = shade(color, (rand() - 0.5) * 0.25);
          ctx.fillRect(x + 2, y + 2, bw - 4, bh - 4);
        }
      }
      speckle(ctx, size, rand, 4000, color, 0.4, 0.3, 1.5);
      break;
    }
    case "carpet":
      speckle(ctx, size, rand, 60000, color, 0.35, 0.5, 1.2);
      break;
    case "concrete":
      speckle(ctx, size, rand, 20000, color, 0.25, 0.35, 1.5);
      for (let i = 0; i < 40; i++) {
        ctx.fillStyle = shade(color, (rand() - 0.5) * 0.12, 0.25);
        ctx.beginPath();
        ctx.arc(rand() * size, rand() * size, 10 + rand() * 50, 0, Math.PI * 2);
        ctx.fill();
      }
      break;
    case "metal":
      for (let y = 0; y < size; y++) {
        ctx.fillStyle = shade(color, (rand() - 0.5) * 0.12, 0.6);
        ctx.fillRect(0, y, size, 1);
      }
      break;
    case "plaster":
      for (let i = 0; i < 90; i++) {
        ctx.fillStyle = shade(color, (rand() - 0.5) * 0.08, 0.2);
        ctx.beginPath();
        ctx.arc(rand() * size, rand() * size, 15 + rand() * 60, 0, Math.PI * 2);
        ctx.fill();
      }
      speckle(ctx, size, rand, 4000, color, 0.08, 0.4);
      break;
    case "paint":
      speckle(ctx, size, rand, 3000, color, 0.04, 0.4);
      break;
    default:
      break;
  }
}

const textureCache = new Map();
const materialCache = new Map();
const swatchCache = new Map();

function finishTexture(finish) {
  const key = `${finish.texture}|${finish.color}`;
  if (textureCache.has(key)) return textureCache.get(key);
  const canvas = document.createElement("canvas");
  canvas.width = canvas.height = TEXTURE_PX;
  paintFinish(canvas.getContext("2d"), TEXTURE_PX, finish, seeded(key));
  const tex = new THREE.CanvasTexture(canvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
  const metres = TILE_METRES[finish.texture] || 1;
  tex.repeat.set(1 / metres, 1 / metres);
  tex.anisotropy = 4;
  textureCache.set(key, tex);
  return tex;
}

function finishMaterial(finish) {
  const key = `${finish.texture}|${finish.color}`;
  if (materialCache.has(key)) return materialCache.get(key);
  const mat =
    finish.texture === "glass"
      ? new THREE.MeshStandardMaterial({ color: finish.color, transparent: true, opacity: 0.25, roughness: 0.05, side: THREE.DoubleSide })
      : new THREE.MeshStandardMaterial({
          map: finishTexture(finish),
          roughness: finish.roughness,
          metalness: finish.metalness,
          side: THREE.DoubleSide,
        });
  materialCache.set(key, mat);
  return mat;
}

/** A round preview of a finish for the swatch row, as a data URL. */
export function swatchUrl(finish, px = 96) {
  const key = `${finish.texture}|${finish.color}|${px}`;
  if (swatchCache.has(key)) return swatchCache.get(key);
  const big = document.createElement("canvas");
  big.width = big.height = 256;
  paintFinish(big.getContext("2d"), 256, finish, seeded(key));
  const canvas = document.createElement("canvas");
  canvas.width = canvas.height = px;
  canvas.getContext("2d").drawImage(big, 0, 0, px, px);
  const url = canvas.toDataURL("image/png");
  swatchCache.set(key, url);
  return url;
}

// Shared materials that are not catalogue finishes.
const plainMaterial = (color, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.8, side: THREE.DoubleSide, ...extra });
const STATIC = {
  trim: plainMaterial(TRIM_COLOR, { roughness: 0.6 }),
  handle: plainMaterial("#b8b8b8", { metalness: 0.8, roughness: 0.3 }),
  glass: new THREE.MeshStandardMaterial({ color: "#cfe3ee", transparent: true, opacity: 0.2, roughness: 0.05, metalness: 0.1, side: THREE.DoubleSide, depthWrite: false }),
  ground: plainMaterial("#a9ad97", { roughness: 1 }),
  placeholderFloor: plainMaterial("#d8d2c8"),
  placeholderCeiling: plainMaterial("#fafaf8"),
  highlight: new THREE.LineBasicMaterial({ color: "#0ea5e9" }),
};

// ─── Geometry ───────────────────────────────────────────────────────────────

const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));

/** A point inside the polygon, near its middle — the centroid of an L is outside it. */
export function interiorPoint(poly) {
  const c = polygonCentroid(poly);
  if (pointInPolygon(c, poly)) return c;
  const xs = poly.map((p) => p[0]);
  const ys = poly.map((p) => p[1]);
  const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
  let best = null;
  let bestD = Infinity;
  for (let i = 1; i < 24; i++) {
    for (let j = 1; j < 24; j++) {
      const p = [x0 + ((x1 - x0) * i) / 24, y0 + ((y1 - y0) * j) / 24];
      if (!pointInPolygon(p, poly)) continue;
      // Prefer points away from the walls, then close to the centroid.
      let edge = Infinity;
      for (let k = 0; k < poly.length; k++) {
        const a = poly[k];
        const b = poly[(k + 1) % poly.length];
        const dx = b[0] - a[0];
        const dy = b[1] - a[1];
        const t = clamp(((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / (dx * dx + dy * dy || 1), 0, 1);
        edge = Math.min(edge, distance(p, [a[0] + t * dx, a[1] + t * dy]));
      }
      const score = distance(p, c) - edge * 2;
      if (score < bestD) {
        bestD = score;
        best = p;
      }
    }
  }
  return best || c;
}

/**
 * The openings of a wall laid out along it: clamped inside the wall, sorted,
 * and with any that overlap the previous one dropped (a hole cannot overlap
 * another hole).
 */
function layoutOpenings(openings, length, height) {
  const out = [];
  const sorted = [...openings].sort((a, b) => (Number(a.offset) || 0) - (Number(b.offset) || 0));
  for (const op of sorted) {
    const w = clamp(Number(op.width) || 0, 0.1, Math.max(0.1, length - 0.1));
    const o = clamp(Number(op.offset) || 0, 0.05, Math.max(0.05, length - w - 0.05));
    const h = clamp(Number(op.height) || 0, 0.1, height - 0.08);
    const sill = op.type === "window" ? clamp(WINDOW_SILL, 0.05, Math.max(0.05, height - h - 0.08)) : 0;
    if (o + w > length - 0.02) continue;
    const prev = out[out.length - 1];
    if (prev && o < prev.o + prev.w + 0.03) continue;
    out.push({ el: op, o, w, h, sill });
  }
  return out;
}

function box(w, h, d, material, x, y, z) {
  const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), material);
  mesh.position.set(x, y, z);
  return mesh;
}

/**
 * One wall as a group in the wall's own frame: x along the wall from its first
 * point, y up, z across its thickness. Doors are notches in the outline,
 * windows are holes, and each gets its frame, leaf or glass.
 */
function buildWall(wall, openings, ctx) {
  const pts = points(wall);
  const a = pts[0];
  const b = pts[pts.length - 1];
  const length = distance(a, b);
  if (!(length > 0.05)) return null;
  const height = Number(wall.height) > 0 ? Number(wall.height) : ctx.defaultHeight;
  const t = Math.max(0.06, Number(wall.thickness) || 0.12);
  const laid = layoutOpenings(openings, length, height);

  // Outline, extended by half the thickness at each end so corners close.
  const shape = new THREE.Shape();
  shape.moveTo(-t / 2, 0);
  for (const op of laid) {
    if (op.sill > 0) continue;
    shape.lineTo(op.o, 0);
    shape.lineTo(op.o, op.h);
    shape.lineTo(op.o + op.w, op.h);
    shape.lineTo(op.o + op.w, 0);
  }
  shape.lineTo(length + t / 2, 0);
  shape.lineTo(length + t / 2, height);
  shape.lineTo(-t / 2, height);
  shape.closePath();
  for (const op of laid) {
    if (op.sill <= 0) continue;
    const hole = new THREE.Path();
    hole.moveTo(op.o, op.sill);
    hole.lineTo(op.o + op.w, op.sill);
    hole.lineTo(op.o + op.w, op.sill + op.h);
    hole.lineTo(op.o, op.sill + op.h);
    hole.closePath();
    shape.holes.push(hole);
  }

  const geometry = new THREE.ExtrudeGeometry(shape, { depth: t, bevelEnabled: false });
  geometry.translate(0, 0, -t / 2);

  const group = new THREE.Group();
  const ux = (b[0] - a[0]) / length;
  const uy = (b[1] - a[1]) / length;
  const basis = new THREE.Matrix4().makeBasis(new THREE.Vector3(ux, 0, uy), new THREE.Vector3(0, 1, 0), new THREE.Vector3(-uy, 0, ux));
  group.quaternion.setFromRotationMatrix(basis);
  group.position.set(a[0], 0, a[1]);

  const wallMesh = new THREE.Mesh(geometry, ctx.material(wall));
  wallMesh.userData = { elementId: wall.id, type: wall.type };
  group.add(wallMesh);
  ctx.pickables.push(wallMesh);

  for (const op of laid) {
    const el = op.el;
    const cx = op.o + op.w / 2;
    const parts = [];
    const finish = ctx.material(el);
    const trim = el.type === "window" ? finish : STATIC.trim;
    const casing = 0.05;
    const depth = t + 0.02;
    // Frame: the two jambs and the head, plus a sill board under a window.
    parts.push(box(casing, op.h + casing, depth, trim, op.o - casing / 2, op.sill + (op.h + casing) / 2, 0));
    parts.push(box(casing, op.h + casing, depth, trim, op.o + op.w + casing / 2, op.sill + (op.h + casing) / 2, 0));
    parts.push(box(op.w + casing * 2, casing, depth, trim, cx, op.sill + op.h + casing / 2, 0));

    if (el.type === "door") {
      const leaf = box(op.w - 0.02, op.h - 0.015, 0.04, finish, cx, (op.h - 0.015) / 2, 0);
      parts.push(leaf);
      for (const side of [-1, 1]) {
        const handle = new THREE.Mesh(new THREE.SphereGeometry(0.03, 12, 8), STATIC.handle);
        handle.position.set(op.o + op.w - 0.09, 1.0, side * 0.045);
        parts.push(handle);
      }
    } else if (el.type === "window") {
      parts.push(box(op.w + 0.12, 0.03, t + 0.08, STATIC.trim, cx, op.sill - 0.015, 0));
      const glass = new THREE.Mesh(new THREE.PlaneGeometry(op.w, op.h), STATIC.glass);
      glass.position.set(cx, op.sill + op.h / 2, 0);
      glass.renderOrder = 2;
      parts.push(glass);
      // A mullion and transom so it reads as a window from inside.
      parts.push(box(0.035, op.h, 0.05, finish, cx, op.sill + op.h / 2, 0));
      if (op.h > 1) parts.push(box(op.w, 0.035, 0.05, finish, cx, op.sill + op.h * 0.62, 0));
    }

    for (const part of parts) {
      part.userData = { elementId: el.id, type: el.type };
      group.add(part);
      ctx.pickables.push(part);
    }
  }
  return group;
}

/** A floor (y = 0) or ceiling (y = height) polygon, textured in metres. */
function buildSurface(poly, y, facingUp, material, userData) {
  const shape = new THREE.Shape(poly.map(([x, z]) => new THREE.Vector2(x, facingUp ? -z : z)));
  const geometry = new THREE.ShapeGeometry(shape);
  geometry.rotateX(facingUp ? -Math.PI / 2 : Math.PI / 2);
  const mesh = new THREE.Mesh(geometry, material);
  mesh.position.y = y;
  mesh.userData = userData || {};
  return mesh;
}

/**
 * Everything the drawing describes, as a THREE.Group, plus what the viewer
 * needs to move around it: the rooms (centre, height, extent) and the meshes a
 * tap can select.
 */
export function buildRoomModel(drawing, { itemsById = {}, typeGeometry = {}, defaultHeight = DEFAULT_HEIGHT } = {}) {
  const elements = (drawing?.elements || []).filter((e) => e && e.id && e.type);
  const byId = Object.fromEntries(elements.map((e) => [e.id, e]));
  const geometryOf = (el) => typeGeometry[el.type] || null;
  const ctx = {
    defaultHeight,
    pickables: [],
    material: (el) => finishMaterial(finishOf(itemsById[String(el.materialId ?? "")] || null, el.type, el.color)),
  };

  const group = new THREE.Group();
  const ceilings = new THREE.Group();
  group.add(ceilings);

  const rooms = elements
    .filter((e) => e.type === "room" && points(e).length >= 3)
    .map((room) => {
      const poly = points(room);
      const walls = elements.filter((w) => w.room === room.id && geometryOf(w) === "line");
      const height = Number(room.height) > 0 ? Number(room.height) : Math.max(defaultHeight, ...walls.map((w) => Number(w.height) || 0));
      return { id: room.id, label: room.label || "", poly, height, center: interiorPoint(poly) };
    });
  const roomById = Object.fromEntries(rooms.map((r) => [r.id, r]));

  // Walls with the openings that sit on them.
  const openingsByWall = {};
  for (const el of elements) {
    if (el.wallId && geometryOf(el) === "opening") (openingsByWall[el.wallId] ||= []).push(el);
  }
  for (const el of elements) {
    if (geometryOf(el) !== "line" || points(el).length < 2) continue;
    const wall = buildWall(el, openingsByWall[el.id] || [], ctx);
    if (wall) group.add(wall);
  }

  // Floors and ceilings, at the height of the room they belong to.
  const floored = new Set();
  const ceiled = new Set();
  for (const el of elements) {
    const poly = points(el);
    if (poly.length < 3) continue;
    const data = { elementId: el.id, type: el.type };
    if (el.type === "floor") {
      const mesh = buildSurface(poly, 0.002, true, ctx.material(el), data);
      group.add(mesh);
      ctx.pickables.push(mesh);
      if (el.room) floored.add(el.room);
    } else if (el.type === "ceiling") {
      const h = roomById[el.room]?.height || defaultHeight;
      const mesh = buildSurface(poly, h, false, ctx.material(el), data);
      ceilings.add(mesh);
      ctx.pickables.push(mesh);
      if (el.room) ceiled.add(el.room);
    }
  }
  // A room drawn without a floor or ceiling still gets one, so standing in it
  // looks like a room. These are not quote elements, so they cannot be picked.
  for (const room of rooms) {
    if (!floored.has(room.id)) group.add(buildSurface(room.poly, 0.001, true, STATIC.placeholderFloor));
    if (!ceiled.has(room.id)) ceilings.add(buildSurface(room.poly, room.height, false, STATIC.placeholderCeiling));
  }

  // Where everything is, for the cameras.
  const all = elements.flatMap((e) => points(e));
  const xs = all.map((p) => p[0]);
  const zs = all.map((p) => p[1]);
  const bounds = all.length
    ? { minX: Math.min(...xs), maxX: Math.max(...xs), minZ: Math.min(...zs), maxZ: Math.max(...zs) }
    : { minX: -2, maxX: 2, minZ: -2, maxZ: 2 };

  return { group, ceilings, rooms, bounds, pickables: ctx.pickables, byId };
}

function disposeGroup(group) {
  group?.traverse((obj) => {
    if (obj.geometry) obj.geometry.dispose();
  });
}

// ─── Viewer ─────────────────────────────────────────────────────────────────

/**
 * A 3D viewer in `host` (an element it fills). Call `update(drawing, ctx)`
 * whenever the drawing or its materials change; the camera stays put.
 *
 * `onPick({ elementId, type } | null)` is called when a surface is tapped.
 */
export function createRoomViewer(host, { onPick, onInteract } = {}) {
  const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: "high-performance" });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  // Neutral keeps a chosen paint colour looking like its swatch; ACES would
  // wash pale shades out to white.
  renderer.toneMapping = THREE.NeutralToneMapping;
  renderer.toneMappingExposure = 0.95;
  host.appendChild(renderer.domElement);
  renderer.domElement.style.display = "block";
  renderer.domElement.style.touchAction = "none";

  const scene = new THREE.Scene();
  scene.background = new THREE.Color("#c9dcec");
  const pmrem = new THREE.PMREMGenerator(renderer);
  const envTarget = pmrem.fromScene(new RoomEnvironment(), 0.04);
  scene.environment = envTarget.texture;
  scene.environmentIntensity = 0.35;

  // Soft sky light plus a low sun from one side, so walls facing different
  // ways get different shades and corners read as corners.
  // The "ground" colour is the light bounced off the floor — it is all a
  // ceiling ever gets, so it has to be bright or every ceiling looks grey.
  scene.add(new THREE.HemisphereLight("#ffffff", "#e9e2d6", 0.95));
  const sun = new THREE.DirectionalLight("#fff3e0", 1.35);
  sun.position.set(7, 9, 3);
  scene.add(sun);
  const fill = new THREE.DirectionalLight("#e6eefc", 0.35);
  fill.position.set(-6, 5, -8);
  scene.add(fill);
  // Light bouncing up off the floor; only surfaces facing down — ceilings,
  // window heads — receive it.
  const bounce = new THREE.DirectionalLight("#fffaf0", 0.75);
  bounce.position.set(0, -10, 0);
  scene.add(bounce);

  const ground = new THREE.Mesh(new THREE.PlaneGeometry(400, 400), STATIC.ground);
  ground.rotation.x = -Math.PI / 2;
  ground.position.y = -0.02;
  scene.add(ground);

  const camera = new THREE.PerspectiveCamera(70, 1, 0.05, 500);
  const controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;

  const highlight = new THREE.Group();
  scene.add(highlight);

  let model = null;
  let mode = "inside";
  let roomId = null;
  let tween = null;
  let frame = 0;
  let disposed = false;
  // Pinch / wheel while standing inside: <1 narrows the lens, >1 widens it.
  let lens = 1;
  // Pixels at the bottom covered by the page's own panel.
  let insetBottom = 0;

  // About 76° across whatever the screen shape, so a phone held upright still
  // sees a room rather than a strip of one wall.
  const insideFov = () => {
    const across = (76 * Math.PI) / 180;
    const vertical = (2 * Math.atan(Math.tan(across / 2) / Math.max(0.3, camera.aspect)) * 180) / Math.PI;
    return clamp(clamp(vertical, 60, 92) * lens, 30, 100);
  };

  function resize() {
    const w = host.clientWidth || 1;
    const h = host.clientHeight || 1;
    renderer.setSize(w, h, false);
    renderer.domElement.style.width = "100%";
    renderer.domElement.style.height = "100%";
    // With a panel over the bottom, render as if the picture were taller and
    // show its lower part: the centre of view then sits in the middle of what
    // is still visible, instead of behind the panel.
    const inset = Math.min(insetBottom, h * 0.6);
    camera.aspect = w / (h + inset);
    if (inset > 0) camera.setViewOffset(w, h + inset, 0, inset, w, h);
    else camera.clearViewOffset();
    if (mode === "inside" && !tween) camera.fov = insideFov();
    camera.updateProjectionMatrix();
  }
  const observer = new ResizeObserver(resize);
  observer.observe(host);
  resize();

  function moveCamera(position, target, fov) {
    tween = {
      from: { p: camera.position.clone(), t: controls.target.clone(), fov: camera.fov },
      to: { p: position, t: target, fov },
      start: performance.now(),
      ms: 650,
    };
  }

  function placeInside(id, { animate = true } = {}) {
    const room = model?.rooms.find((r) => r.id === id) || model?.rooms[0];
    const b = model?.bounds;
    const c = room ? room.center : b ? [(b.minX + b.maxX) / 2, (b.minZ + b.maxZ) / 2] : [0, 0];
    roomId = room?.id || null;
    // Face the room's farthest corner, a little downwards: two walls, the
    // floor and the ceiling in one view, the way a room is photographed.
    const corner = room ? room.poly.reduce((far, q) => (distance(q, c) > distance(far, c) ? q : far), room.poly[0]) : [c[0], c[1] - 1];
    const dir = new THREE.Vector3(corner[0] - c[0], 0, corner[1] - c[1]);
    if (dir.lengthSq() < 1e-8) dir.set(0, 0, -1);
    dir.normalize();
    dir.y = -0.18;
    dir.normalize().multiplyScalar(0.01);
    const p = new THREE.Vector3(c[0], EYE_HEIGHT, c[1]);
    const t = p.clone().add(dir);
    lens = 1;
    controls.enableZoom = false;
    controls.enablePan = false;
    controls.rotateSpeed = -0.35;
    controls.minPolarAngle = 0.25;
    controls.maxPolarAngle = Math.PI - 0.25;
    controls.minDistance = 0;
    controls.maxDistance = Infinity;
    if (animate) moveCamera(p, t, insideFov());
    else {
      camera.position.copy(p);
      controls.target.copy(t);
      camera.fov = insideFov();
      camera.updateProjectionMatrix();
    }
  }

  function placeOverview({ animate = true } = {}) {
    const b = model?.bounds || { minX: -2, maxX: 2, minZ: -2, maxZ: 2 };
    const cx = (b.minX + b.maxX) / 2;
    const cz = (b.minZ + b.maxZ) / 2;
    const r = Math.max(3, b.maxX - b.minX, b.maxZ - b.minZ);
    controls.enableZoom = true;
    controls.enablePan = true;
    controls.screenSpacePanning = false;
    controls.rotateSpeed = 0.7;
    controls.minPolarAngle = 0;
    controls.maxPolarAngle = 1.45;
    controls.minDistance = 1.5;
    controls.maxDistance = r * 5;
    const p = new THREE.Vector3(cx + r * 0.55, r * 1.1, cz + r * 0.95);
    const t = new THREE.Vector3(cx, 0, cz);
    if (animate) moveCamera(p, t, 50);
    else {
      camera.position.copy(p);
      controls.target.copy(t);
      camera.fov = 50;
      camera.updateProjectionMatrix();
    }
  }

  function applyMode() {
    if (model) model.ceilings.visible = mode === "inside";
  }

  // Pinch / wheel zoom while standing inside changes the lens, not the position.
  function onWheel(e) {
    if (mode !== "inside") return;
    e.preventDefault();
    lens = clamp(lens + e.deltaY * 0.0006, 0.5, 1.2);
    camera.fov = insideFov();
    camera.updateProjectionMatrix();
  }
  const touches = new Map();
  let pinch = null;
  let down = null;

  function onPointerDown(e) {
    touches.set(e.pointerId, [e.clientX, e.clientY]);
    down = touches.size === 1 ? { x: e.clientX, y: e.clientY, t: performance.now() } : null;
    if (touches.size === 2 && mode === "inside") {
      const [p1, p2] = [...touches.values()];
      pinch = { d: Math.hypot(p1[0] - p2[0], p1[1] - p2[1]), lens };
    }
    onInteract?.();
  }
  function onPointerMove(e) {
    if (!touches.has(e.pointerId)) return;
    touches.set(e.pointerId, [e.clientX, e.clientY]);
    if (pinch && touches.size === 2) {
      const [p1, p2] = [...touches.values()];
      const d = Math.hypot(p1[0] - p2[0], p1[1] - p2[1]);
      lens = clamp(pinch.lens * (pinch.d / Math.max(1, d)), 0.5, 1.2);
      camera.fov = insideFov();
      camera.updateProjectionMatrix();
    }
  }
  function onPointerUp(e) {
    touches.delete(e.pointerId);
    if (touches.size < 2) pinch = null;
    if (!down || !model) return;
    const moved = Math.hypot(e.clientX - down.x, e.clientY - down.y);
    const quick = performance.now() - down.t < 450;
    down = null;
    if (moved > 8 || !quick) return;
    const rect = renderer.domElement.getBoundingClientRect();
    const ndc = new THREE.Vector2(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
    const ray = new THREE.Raycaster();
    ray.setFromCamera(ndc, camera);
    const visible = model.pickables.filter((m) => m.parent?.visible !== false && m.visible);
    const hit = ray.intersectObjects(visible, false)[0];
    onPick?.(hit ? { ...hit.object.userData } : null);
  }

  const el = renderer.domElement;
  el.addEventListener("wheel", onWheel, { passive: false });
  el.addEventListener("pointerdown", onPointerDown);
  el.addEventListener("pointermove", onPointerMove);
  el.addEventListener("pointerup", onPointerUp);
  el.addEventListener("pointercancel", onPointerUp);
  controls.addEventListener("start", () => {
    controls.autoRotate = false;
  });

  function loop(now) {
    if (disposed) return;
    frame = requestAnimationFrame(loop);
    if (tween) {
      const k = clamp((now - tween.start) / tween.ms, 0, 1);
      const e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2;
      camera.position.lerpVectors(tween.from.p, tween.to.p, e);
      controls.target.lerpVectors(tween.from.t, tween.to.t, e);
      camera.fov = tween.from.fov + (tween.to.fov - tween.from.fov) * e;
      camera.updateProjectionMatrix();
      if (k >= 1) tween = null;
    }
    controls.update();
    renderer.render(scene, camera);
  }
  frame = requestAnimationFrame(loop);

  return {
    /** Rebuild from the drawing. The first call also places the camera. */
    update(drawing, ctx) {
      const first = !model;
      if (model) {
        scene.remove(model.group);
        disposeGroup(model.group);
      }
      model = buildRoomModel(drawing, ctx);
      scene.add(model.group);
      applyMode();
      if (first) {
        if (mode === "inside") placeInside(roomId, { animate: false });
        else placeOverview({ animate: false });
        controls.autoRotate = mode === "inside";
        controls.autoRotateSpeed = -0.5;
      } else if (roomId && !model.rooms.some((r) => r.id === roomId)) {
        roomId = model.rooms[0]?.id || null;
      }
      return model.rooms;
    },
    setMode(next) {
      mode = next === "overview" ? "overview" : "inside";
      applyMode();
      if (mode === "inside") placeInside(roomId);
      else placeOverview();
    },
    focusRoom(id) {
      roomId = id;
      if (mode !== "inside") {
        mode = "inside";
        applyMode();
      }
      placeInside(id);
    },
    /** Outline the given elements, so the user sees what a finish will change. */
    setHighlight(ids = []) {
      highlight.children.forEach((c) => c.geometry?.dispose());
      highlight.clear();
      if (!model || !ids.length) return;
      const set = new Set(ids);
      for (const mesh of model.pickables) {
        if (!set.has(mesh.userData.elementId) || mesh.geometry.type === "SphereGeometry") continue;
        mesh.updateWorldMatrix(true, false);
        const lines = new THREE.LineSegments(new THREE.EdgesGeometry(mesh.geometry, 30), STATIC.highlight);
        lines.applyMatrix4(mesh.matrixWorld);
        highlight.add(lines);
      }
    },
    /** How many pixels at the bottom the page covers (its finishes panel). */
    setInset(px) {
      const next = Math.max(0, Math.round(Number(px) || 0));
      if (next === insetBottom) return;
      insetBottom = next;
      resize();
    },
    get roomId() {
      return roomId;
    },
    get mode() {
      return mode;
    },
    /** The current view as a JPEG data URL (for sharing or the quote). */
    snapshot() {
      renderer.render(scene, camera);
      return renderer.domElement.toDataURL("image/jpeg", 0.85);
    },
    dispose() {
      disposed = true;
      cancelAnimationFrame(frame);
      observer.disconnect();
      el.removeEventListener("wheel", onWheel);
      el.removeEventListener("pointerdown", onPointerDown);
      el.removeEventListener("pointermove", onPointerMove);
      el.removeEventListener("pointerup", onPointerUp);
      el.removeEventListener("pointercancel", onPointerUp);
      controls.dispose();
      if (model) disposeGroup(model.group);
      highlight.children.forEach((c) => c.geometry?.dispose());
      ground.geometry.dispose();
      envTarget.dispose();
      pmrem.dispose();
      renderer.dispose();
      renderer.domElement.remove();
    },
  };
}
