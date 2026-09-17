import assert from "node:assert/strict";
import test from "node:test";
import {
  clampOpenings,
  makeRoom,
  moveLinked,
  openingSegment,
  removeElement,
  roomAt,
  translateGroup,
} from "../src/utils/drawingOps.js";
import { measure } from "../src/utils/quoteCalc.js";

const types = [
  { code: "wall", default_height: 2.5, is_active: true },
  { code: "floor", is_active: true },
  { code: "ceiling", is_active: true },
  { code: "room", default_height: 2.5, is_active: true },
];

test("a room is an outline, four connected walls, a floor and a ceiling", () => {
  const els = makeRoom([0, 0], [4, 3], { types, defaultMaterial: (type) => (type === "wall" ? 7 : null) });
  const counts = els.reduce((acc, e) => ({ ...acc, [e.type]: (acc[e.type] || 0) + 1 }), {});
  assert.deepEqual(counts, { room: 1, wall: 4, floor: 1, ceiling: 1 });

  const walls = els.filter((e) => e.type === "wall");
  assert.deepEqual(walls.map((w) => w.label), ["Wall A", "Wall B", "Wall C", "Wall D"]);
  assert.ok(walls.every((w) => w.materialId === 7 && w.height === 2.5));
  // walls form a closed loop
  walls.forEach((w, i) => assert.deepEqual(w.points[1], walls[(i + 1) % 4].points[0]));
  assert.equal(measure(els.find((e) => e.type === "floor"), els).gross_area, 12);
});

test("dragging a shared corner reshapes every element on it", () => {
  const els = makeRoom([0, 0], [4, 3], { types });
  const moved = moveLinked(els, [{ from: [4, 3], to: [5, 4] }]);
  const touching = moved.filter((e) => e.points?.some((p) => p[0] === 5 && p[1] === 4));
  // room outline, walls B and C, floor, ceiling
  assert.equal(touching.length, 5);
  // (0,0) (4,0) (5,4) (0,3) — shoelace area 15.5
  assert.equal(measure(moved.find((e) => e.type === "floor"), moved).gross_area, 15.5);
});

test("doors stay inside a wall that got shorter", () => {
  const els = [
    { id: "w", type: "wall", points: [[0, 0], [2, 0]], height: 2.5 },
    { id: "d", type: "door", wallId: "w", offset: 1.5, width: 0.9, height: 2 },
  ];
  const [, door] = clampOpenings(els);
  assert.equal(door.width, 0.9);
  assert.equal(door.offset, 1.1);
  const seg = openingSegment(door, els[0]);
  assert.deepEqual(seg.end.map((v) => Math.round(v * 1000) / 1000), [2, 0]);
});

test("deleting a room removes everything in it and the doors on its walls", () => {
  const room = makeRoom([0, 0], [4, 3], { types });
  const wallA = room.find((e) => e.label === "Wall A");
  const els = [
    ...room,
    { id: "d", type: "door", wallId: wallA.id, offset: 1, width: 0.9, height: 2 },
    { id: "x", type: "electrical", points: [[1, 1]], room: room[0].id },
    { id: "y", type: "electrical", points: [[9, 9]] },
  ];
  assert.deepEqual(removeElement(els, room[0].id).map((e) => e.id), ["y"]);
});

test("deleting a wall removes its doors but keeps the rest of the room", () => {
  const room = makeRoom([0, 0], [4, 3], { types });
  const wallA = room.find((e) => e.label === "Wall A");
  const els = [...room, { id: "d", type: "door", wallId: wallA.id, offset: 1, width: 0.9, height: 2 }];
  const left = removeElement(els, wallA.id);
  assert.equal(left.length, room.length - 1);
  assert.ok(!left.some((e) => e.id === "d" || e.id === wallA.id));
});

test("moving a room moves its walls and floor", () => {
  const els = makeRoom([0, 0], [4, 3], { types });
  const moved = translateGroup(els, els[0].id, 1, 2);
  assert.ok(moved.every((e) => e.points.every((p, i) => p[0] === els.find((o) => o.id === e.id).points[i][0] + 1)));
});

test("finds the room under a point", () => {
  const els = makeRoom([0, 0], [4, 3], { types });
  assert.equal(roomAt(els, [2, 1]), els[0].id);
  assert.equal(roomAt(els, [9, 9]), undefined);
});
