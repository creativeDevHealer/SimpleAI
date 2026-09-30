export const MAX_FOLDER_DEPTH = 2;

export const normalizeDocumentType = (documentType) => {
  const aliases = {
    regular: "regular",
    response: "response",
    worklog: "worklog",
    supervision: "supervision",
    meeting: "meeting",
    quote: "quote",
  };
  return aliases[documentType] || "regular";
};

export const getDocumentKey = (documentUuid, documentType = "regular") =>
  `${normalizeDocumentType(documentType)}:${documentUuid}`;

export const normalizeFolder = (folder) => {
  if (!folder) return null;
  return {
    ...folder,
    icon: ["folder", "building", "home"].includes(folder.icon)
      ? folder.icon
      : "folder",
    parent_uuid: folder.parent_uuid || null,
    is_default: Number(folder.is_default) === 1 ? 1 : 0,
    sort_order: Number(folder.sort_order) || 0,
  };
};

export const getFolderMoveTargets = (folderUuid, folders) => {
  const folder = folders.find((item) => item.uuid === folderUuid);
  if (!folder || Number(folder.is_default) === 1) return [];

  const excludedUuids = new Set(
    collectDescendantFolderUuids(folderUuid, folders),
  );
  const sourceDepth = getFolderDepth(folderUuid, folders);
  const subtreeDepth = Math.max(
    ...[...excludedUuids].map(
      (uuid) => getFolderDepth(uuid, folders) - sourceDepth,
    ),
  );

  return folders
    .map(normalizeFolder)
    .filter(
      (candidate) =>
        candidate.is_default !== 1 &&
        !excludedUuids.has(candidate.uuid) &&
        getFolderDepth(candidate.uuid, folders) + 1 + subtreeDepth <=
          MAX_FOLDER_DEPTH,
    );
};

export const getFolderDepth = (folderUuid, folders) => {
  const foldersByUuid = new Map(
    folders.map((folder) => [folder.uuid, normalizeFolder(folder)]),
  );
  const visited = new Set();
  let current = foldersByUuid.get(folderUuid);
  let depth = 0;

  while (current?.parent_uuid) {
    if (visited.has(current.uuid)) {
      throw new Error("Folder hierarchy contains a cycle");
    }
    visited.add(current.uuid);
    current = foldersByUuid.get(current.parent_uuid);
    if (!current) throw new Error("Parent folder not found");
    depth += 1;
  }
  return depth;
};

export const repairFolderHierarchy = (folders) => {
  const repaired = folders.map(normalizeFolder);
  const foldersByUuid = new Map(
    repaired.map((folder) => [folder.uuid, folder]),
  );

  for (const folder of repaired) {
    if (
      folder.is_default === 1 ||
      (folder.parent_uuid &&
        (!foldersByUuid.has(folder.parent_uuid) ||
          foldersByUuid.get(folder.parent_uuid).is_default === 1))
    ) {
      folder.parent_uuid = null;
    }
  }

  for (const folder of repaired) {
    const path = [];
    const pathIndexes = new Map();
    let current = folder;

    while (current?.parent_uuid) {
      if (pathIndexes.has(current.uuid)) {
        const cycle = path.slice(pathIndexes.get(current.uuid));
        const cycleRoot = [...cycle].sort((first, second) =>
          first.uuid.localeCompare(second.uuid),
        )[0];
        cycleRoot.parent_uuid = null;
        break;
      }
      pathIndexes.set(current.uuid, path.length);
      path.push(current);
      current = foldersByUuid.get(current.parent_uuid);
    }
  }

  for (const folder of repaired) {
    if (getFolderDepth(folder.uuid, repaired) > MAX_FOLDER_DEPTH) {
      folder.parent_uuid = null;
    }
  }

  return repaired;
};

export const flattenFolderTree = (folders) => {
  const normalizedFolders = repairFolderHierarchy(folders);
  const folderByUuid = new Map(
    normalizedFolders.map((folder) => [folder.uuid, folder]),
  );
  const childrenByParent = new Map();
  const roots = [];

  for (const folder of normalizedFolders) {
    if (folder.is_default === 1) continue;
    if (!folder.parent_uuid || !folderByUuid.has(folder.parent_uuid)) {
      roots.push(folder);
      continue;
    }
    const children = childrenByParent.get(folder.parent_uuid) || [];
    children.push(folder);
    childrenByParent.set(folder.parent_uuid, children);
  }

  const flattened = [];
  const append = (folder, depth, visited) => {
    if (visited.has(folder.uuid)) return;
    const nextVisited = new Set(visited);
    nextVisited.add(folder.uuid);
    flattened.push({ ...folder, depth });
    for (const child of childrenByParent.get(folder.uuid) || []) {
      append(child, depth + 1, nextVisited);
    }
  };
  roots.forEach((folder) => append(folder, 0, new Set()));
  return flattened;
};

export const getFolderBreadcrumbs = (folderUuid, folders) => {
  const foldersByUuid = new Map(
    folders.map((folder) => [folder.uuid, normalizeFolder(folder)]),
  );
  const breadcrumbs = [];
  const visited = new Set();
  let current = foldersByUuid.get(folderUuid);

  while (current && !visited.has(current.uuid)) {
    visited.add(current.uuid);
    breadcrumbs.unshift(current);
    current = current.parent_uuid
      ? foldersByUuid.get(current.parent_uuid)
      : null;
  }
  return breadcrumbs;
};

export const collectDescendantFolderUuids = (folderUuid, folders) => {
  const childrenByParent = new Map();
  for (const folder of folders.map(normalizeFolder)) {
    if (!folder.parent_uuid) continue;
    const children = childrenByParent.get(folder.parent_uuid) || [];
    children.push(folder.uuid);
    childrenByParent.set(folder.parent_uuid, children);
  }

  const collected = [];
  const pending = [folderUuid];
  const visited = new Set();
  while (pending.length > 0) {
    const currentUuid = pending.shift();
    if (visited.has(currentUuid)) continue;
    visited.add(currentUuid);
    collected.push(currentUuid);
    pending.push(...(childrenByParent.get(currentUuid) || []));
  }
  return collected;
};

export const calculateFolderCounts = (folders, assignments, reports) => {
  const activeDocumentKeys = new Set(
    reports
      .filter((report) => !report.deleted_at)
      .map((report) =>
        getDocumentKey(report.uuid, report.reportType || report.document_type),
      ),
  );
  const activeDocumentUuids = new Set(
    reports.filter((report) => !report.deleted_at).map((report) => report.uuid),
  );
  const directCounts = new Map();
  for (const assignment of assignments) {
    const documentUuid = assignment.document_uuid || assignment.report_uuid;
    const isActive = assignment.document_type
      ? activeDocumentKeys.has(
          getDocumentKey(documentUuid, assignment.document_type),
        )
      : activeDocumentUuids.has(documentUuid);
    if (!isActive) continue;
    directCounts.set(
      assignment.folder_uuid,
      (directCounts.get(assignment.folder_uuid) || 0) + 1,
    );
  }

  const childrenByParent = new Map();
  for (const folder of folders.map(normalizeFolder)) {
    if (!folder.parent_uuid) continue;
    const children = childrenByParent.get(folder.parent_uuid) || [];
    children.push(folder.uuid);
    childrenByParent.set(folder.parent_uuid, children);
  }

  const memo = new Map();
  const aggregateCount = (folderUuid, visiting = new Set()) => {
    if (memo.has(folderUuid)) return memo.get(folderUuid);
    if (visiting.has(folderUuid)) return 0;
    const nextVisiting = new Set(visiting);
    nextVisiting.add(folderUuid);
    let count = directCounts.get(folderUuid) || 0;
    for (const childUuid of childrenByParent.get(folderUuid) || []) {
      count += aggregateCount(childUuid, nextVisiting);
    }
    memo.set(folderUuid, count);
    return count;
  };

  return Object.fromEntries(
    folders.map((folder) => [
      folder.uuid,
      Number(folder.is_default) === 1
        ? activeDocumentKeys.size
        : aggregateCount(folder.uuid),
    ]),
  );
};
