import assert from "node:assert/strict";
import test from "node:test";
import {
  MAX_FOLDER_DEPTH,
  calculateFolderCounts,
  collectDescendantFolderUuids,
  flattenFolderTree,
  getFolderBreadcrumbs,
  getFolderDepth,
  getFolderMoveTargets,
  repairFolderHierarchy,
} from "../src/utils/folderHierarchy.js";

const folders = [
  { uuid: "default", is_default: 1, parent_uuid: null },
  { uuid: "root", is_default: 0, parent_uuid: null },
  { uuid: "child", is_default: 0, parent_uuid: "root" },
  { uuid: "grandchild", is_default: 0, parent_uuid: "child" },
];

test("supports exactly three folder levels", () => {
  assert.equal(getFolderDepth("root", folders), 0);
  assert.equal(getFolderDepth("child", folders), 1);
  assert.equal(getFolderDepth("grandchild", folders), MAX_FOLDER_DEPTH);
});

test("flattens folders in parent-first order and omits the default folder", () => {
  assert.deepEqual(
    flattenFolderTree(folders).map(({ uuid, depth }) => ({ uuid, depth })),
    [
      { uuid: "root", depth: 0 },
      { uuid: "child", depth: 1 },
      { uuid: "grandchild", depth: 2 },
    ],
  );
});

test("returns breadcrumbs and all descendants for a branch", () => {
  assert.deepEqual(
    getFolderBreadcrumbs("grandchild", folders).map(({ uuid }) => uuid),
    ["root", "child", "grandchild"],
  );
  assert.deepEqual(collectDescendantFolderUuids("root", folders), [
    "root",
    "child",
    "grandchild",
  ]);
});

test("offers only folder move targets that cannot create cycles or exceed depth", () => {
  const movableFolders = [
    ...folders,
    { uuid: "other-root", is_default: 0, parent_uuid: null },
    { uuid: "other-child", is_default: 0, parent_uuid: "other-root" },
  ];

  assert.deepEqual(
    getFolderMoveTargets("child", movableFolders).map(({ uuid }) => uuid),
    ["root", "other-root"],
  );
  assert.deepEqual(
    getFolderMoveTargets("root", movableFolders).map(({ uuid }) => uuid),
    [],
  );
});

test("aggregates active reports through descendants and counts all reports in default", () => {
  const assignments = [
    { report_uuid: "report-root", folder_uuid: "root" },
    { report_uuid: "report-child", folder_uuid: "child" },
    { report_uuid: "report-grandchild", folder_uuid: "grandchild" },
    { report_uuid: "report-deleted", folder_uuid: "grandchild" },
  ];
  const reports = [
    { uuid: "report-root" },
    { uuid: "report-child" },
    { uuid: "report-grandchild" },
    { uuid: "report-unassigned" },
    { uuid: "report-deleted", deleted_at: "2026-07-23" },
  ];

  assert.deepEqual(calculateFolderCounts(folders, assignments, reports), {
    default: 4,
    root: 3,
    child: 2,
    grandchild: 1,
  });
});

test("keeps assignments separate when document types share a UUID", () => {
  const sharedUuid = "shared-document-uuid";
  const assignments = [
    {
      document_type: "response",
      document_uuid: sharedUuid,
      folder_uuid: "child",
    },
  ];
  const reports = [
    { uuid: sharedUuid, reportType: "regular" },
    { uuid: sharedUuid, reportType: "response" },
  ];

  assert.deepEqual(calculateFolderCounts(folders, assignments, reports), {
    default: 2,
    root: 1,
    child: 1,
    grandchild: 0,
  });
});

test("rejects cyclic hierarchies", () => {
  assert.throws(
    () =>
      getFolderDepth("a", [
        { uuid: "a", parent_uuid: "b" },
        { uuid: "b", parent_uuid: "a" },
      ]),
    /cycle/,
  );
});

test("repairs orphan and cyclic folders into visible deterministic roots", () => {
  const repaired = repairFolderHierarchy([
    { uuid: "default", is_default: 1, parent_uuid: null },
    { uuid: "under-default", parent_uuid: "default" },
    { uuid: "orphan", parent_uuid: "missing" },
    { uuid: "b", parent_uuid: "a" },
    { uuid: "a", parent_uuid: "b" },
  ]);
  const repairedByUuid = new Map(
    repaired.map((folder) => [folder.uuid, folder]),
  );

  assert.equal(repairedByUuid.get("under-default").parent_uuid, null);
  assert.equal(repairedByUuid.get("orphan").parent_uuid, null);
  assert.equal(repairedByUuid.get("a").parent_uuid, null);
  assert.equal(repairedByUuid.get("b").parent_uuid, "a");
  assert.deepEqual(
    flattenFolderTree(repaired).map(({ uuid }) => uuid),
    ["under-default", "orphan", "a", "b"],
  );
});
