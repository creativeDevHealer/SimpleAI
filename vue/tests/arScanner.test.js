import assert from "node:assert/strict";
import test from "node:test";
import { squareCorners } from "../src/utils/drawingOps.js";
import { roomScanToElements, squareRoomScan } from "../src/utils/arScanner.js";

const angleAt = (pts, i) => {
  const n = pts.length;
  const p = pts[i];
  const a = pts[(i - 1 + n) % n];
  const b = pts[(i + 1) % n];
  const v1 = [a[0] - p[0], a[1] - p[1]];
  const v2 = [b[0] - p[0], b[1] - p[1]];
  const cos = (v1[0] * v2[0] + v1[1] * v2[1]) / (Math.hypot(...v1) * Math.hypot(...v2));
  return (Math.acos(Math.max(-1, Math.min(1, cos))) * 180) / Math.PI;
};

// A 4 x 3 m room tapped by hand: every corner a few centimetres off, so the
// walls meet at 86-94 degrees and the drawing looks crooked.
const SKEWED = [[0, 0], [4.08, 0.12], [3.95, 3.1], [-0.07, 2.94]];

test("a hand-tapped rectangular room is squared to right angles", () => {
  const out = squareCorners(SKEWED);
  assert.ok(out, "recognised as a right-angled room");
  for (let i = 0; i < 4; i++) assert.ok(Math.abs(angleAt(out.corners, i) - 90) < 0.01, `corner ${i} is square`);
  const len = (i) => Math.hypot(out.corners[(i + 1) % 4][0] - out.corners[i][0], out.corners[(i + 1) % 4][1] - out.corners[i][1]);
  assert.ok(Math.abs(len(0) - len(2)) < 1e-3 && Math.abs(len(1) - len(3)) < 1e-3, "opposite walls are equal");
  assert.ok(Math.abs(len(0) - 4.05) < 0.08 && Math.abs(len(1) - 3.0) < 0.08, "sizes stay what was measured");
});

test("an L-shaped room stays an L, squared", () => {
  const L = [[0, 0], [6.05, 0.1], [6.0, 3.48], [3.52, 3.55], [3.45, 5.5], [-0.05, 5.46]];
  const out = squareCorners(L);
  assert.ok(out);
  assert.equal(out.corners.length, 6);
  for (let i = 0; i < 6; i++) {
    const a = angleAt(out.corners, i);
    assert.ok(Math.abs(a - 90) < 0.01 || Math.abs(a - 270) < 0.01, `corner ${i} is 90 or 270, got ${a}`);
  }
});

test("a room with a genuinely angled wall is left exactly as measured", () => {
  assert.equal(squareCorners([[0, 0], [4, 0], [4, 3], [2, 4.5], [0, 3]]), null);
  assert.equal(squareCorners([[0, 0], [4, 0], [2, 3]]), null, "a triangle has no right-angle grid");
});

test("doors and outlets follow their wall when it is stretched", () => {
  const scan = {
    corners: SKEWED.map(([x, z]) => ({ x, z })),
    wallHeightM: 2.6,
    openings: [{ wallIndex: 0, offsetM: 1, widthM: 0.9, heightM: 2.1, type: "door" }],
    points: [{ wallIndex: 1, offsetM: 1.5, heightM: 0.3, type: "outlet" }],
  };
  // Squaring only happens when the user asked for it (spec section 6).
  assert.equal(squareRoomScan(scan).squared, false);
  assert.deepEqual(squareRoomScan(scan).corners, scan.corners);
  const squared = squareRoomScan({ ...scan, squareRequested: true });
  assert.equal(squared.squared, true);
  const wall0Before = Math.hypot(SKEWED[1][0] - SKEWED[0][0], SKEWED[1][1] - SKEWED[0][1]);
  const wall0After = Math.hypot(squared.corners[1].x - squared.corners[0].x, squared.corners[1].z - squared.corners[0].z);
  assert.ok(Math.abs(squared.openings[0].offsetM - (1 * wall0After) / wall0Before) < 1e-6);
  assert.equal(squareRoomScan({ corners: [{ x: 0, z: 0 }, { x: 4, z: 0 }, { x: 2, z: 3 }], squareRequested: true }).squared, false);
  assert.equal(squareRoomScan({ ...scan, squareRequested: true, closed: false }).squared, false, "an open outline is never squared");
});

test("outlets and switches become electrical points inside their wall", () => {
  const types = ["room", "wall", "floor", "ceiling", "door", "window", "electrical"].map((code) => ({ code, is_active: true }));
  const scan = squareRoomScan({
    corners: [{ x: 0, z: 0 }, { x: 4, z: 0 }, { x: 4, z: 3 }, { x: 0, z: 3 }],
    wallHeightM: 2.6,
    openings: [],
    points: [
      { wallIndex: 0, offsetM: 1.0, heightM: 0.3, type: "outlet" },
      { wallIndex: 1, offsetM: 2.0, heightM: 1.1, type: "switch" },
    ],
  });
  const elements = roomScanToElements(scan, { types, defaultMaterial: (t) => (t === "electrical" ? 19 : null), labels: { outlet: "שקע", switch: "מפסק" } });
  const electrical = elements.filter((e) => e.type === "electrical");
  assert.equal(electrical.length, 2);
  const room = elements.find((e) => e.type === "room");
  for (const el of electrical) {
    assert.equal(el.room, room.id);
    assert.equal(el.count, 1);
    assert.equal(el.materialId, 19);
    const [x, y] = el.points[0];
    assert.ok(x > 0 && x < 4 && y > 0 && y < 3, `inside the room: ${x},${y}`);
  }
  assert.deepEqual(electrical.map((e) => e.label), ["שקע", "מפסק"]);
  assert.deepEqual(electrical[0].points[0], [1, 0.15]);
  // Without an active electrical element type, nothing is invented.
  const noElectrical = roomScanToElements(scan, { types: types.filter((t) => t.code !== "electrical") });
  assert.equal(noElectrical.filter((e) => e.type === "electrical").length, 0);
});

test("walls finished as an open outline: only the measured walls, and no invented floor area", () => {
  const types = ["room", "wall", "floor", "ceiling", "door", "window"].map((code) => ({ code, is_active: true }));
  // Three walls in a U (the client's example): four corners, no fourth wall.
  const scan = {
    corners: [{ x: 0, z: 0 }, { x: 0, z: 3 }, { x: 4, z: 3 }, { x: 4, z: 0 }],
    wallHeightM: 2.8,
    closed: false,
    heightSource: "default",
    openings: [{ wallIndex: 1, offsetM: 1, widthM: 1.2, heightM: 1.2, type: "window" }],
    points: [],
  };
  const elements = roomScanToElements(scan, { types });
  const walls = elements.filter((e) => e.type === "wall");
  assert.equal(walls.length, 3, "no wall from the last corner back to the first");
  assert.deepEqual(walls.map((w) => w.points), [[[0, 0], [0, 3]], [[0, 3], [4, 3]], [[4, 3], [4, 0]]]);
  // Spec section 12: no floor area from an imaginary closing line - it is missing, and the room says why.
  assert.equal(elements.filter((e) => e.type === "floor" || e.type === "ceiling").length, 0);
  assert.equal(elements.find((e) => e.type === "room").meta.outline, "open");
  assert.ok(walls.every((w) => w.height === 2.8));
  assert.ok(walls.every((w) => w.meta.height_source === "default"), "the wall area is based on a height that was not measured");
  assert.equal(elements.filter((e) => e.type === "window").length, 1);

  const closed = roomScanToElements({ ...scan, closed: true }, { types });
  const closedWalls = closed.filter((e) => e.type === "wall");
  assert.equal(closedWalls.length, 4);
  assert.equal(closedWalls[3].meta.geometry, "completed", "the closing wall is completed, not measured");
  assert.ok(closedWalls.slice(0, 3).every((w) => w.meta.geometry === undefined));
  assert.equal(closed.filter((e) => e.type === "floor").length, 1);
});

test("a single wall can be finished on its own", () => {
  const types = ["room", "wall", "floor", "ceiling"].map((code) => ({ code, is_active: true }));
  const elements = roomScanToElements({ corners: [{ x: 0, z: 0 }, { x: 3.2, z: 0 }], wallHeightM: 2.8, closed: false, openings: [], points: [] }, { types });
  assert.equal(elements.filter((e) => e.type === "wall").length, 1);
  assert.equal(elements.filter((e) => e.type === "floor").length, 0);
});

test("corners calculated from two walls stay marked as calculated", () => {
  const types = ["room", "wall", "floor", "ceiling"].map((code) => ({ code, is_active: true }));
  const scan = {
    corners: [{ x: 0, z: 0 }, { x: 4, z: 0 }, { x: 4, z: 3, computed: true }, { x: 0, z: 3 }],
    wallHeightM: 2.8, closed: true, openings: [], points: [],
  };
  const room = roomScanToElements(scan, { types }).find((e) => e.type === "room");
  assert.deepEqual(room.meta.computed_points, [[4, 3]]);
  assert.equal(squareRoomScan({ ...scan, squareRequested: true }).corners[2].computed, true, "squaring keeps the mark");
});

test("the scan record says whether the outline was closed and that the height is a default", async () => {
  const { roomScanMeta } = await import("../src/utils/arScanner.js");
  const meta = roomScanMeta({ corners: [{}, {}, {}, {}], openings: [], points: [], closed: false, heightSource: "default", wallHeightM: 2.8 });
  assert.equal(meta.closed, false);
  assert.equal(meta.height_source, "default");
  assert.equal(roomScanMeta({ corners: [], heightSource: "entered" }).height_source, "entered");
});

test("window sill and outlet heights measured in AR are kept on the drawing", () => {
  const types = ["room", "wall", "floor", "ceiling", "door", "window", "electrical"].map((code) => ({ code, is_active: true }));
  const elements = roomScanToElements(
    {
      corners: [{ x: 0, z: 0 }, { x: 4, z: 0 }, { x: 4, z: 3 }, { x: 0, z: 3 }],
      wallHeightM: 2.8,
      closed: true,
      openings: [
        { wallIndex: 0, offsetM: 1, widthM: 1.2, heightM: 1.1, bottomM: 0.9000001, type: "window" },
        { wallIndex: 1, offsetM: 0.5, widthM: 0.8, heightM: 2.0, type: "door" },
      ],
      points: [{ wallIndex: 2, offsetM: 1, heightM: 0.3, type: "outlet" }],
    },
    { types },
  );
  assert.deepEqual(elements.find((e) => e.type === "window").meta, { elevation_m: 0.9 });
  assert.equal(elements.find((e) => e.type === "door").meta, undefined, "no height measured: nothing invented");
  assert.deepEqual(elements.find((e) => e.type === "electrical").meta, { elevation_m: 0.3 });
});
