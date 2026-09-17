import { fetchApi } from "@/plugins/axios";
import { getApiBaseUrl } from "@/config/baseUrl";
import { getToken } from "@/utils/tokenStorage";

const MAX_PDF_SIZE = 30 * 1024 * 1024;

const assertSuccess = (response) => {
  if (!response?.status) {
    throw new Error(response?.message || "Folder PDF request failed");
  }
  return response.data;
};

export const validateFolderPdf = (file) => {
  if (!file) throw new Error("missing_file");
  if (
    file.type !== "application/pdf" &&
    !file.name.toLowerCase().endsWith(".pdf")
  ) {
    throw new Error("invalid_type");
  }
  if (file.size <= 0 || file.size > MAX_PDF_SIZE) {
    throw new Error("invalid_size");
  }
};

export const listFolderFiles = async (folderUuid) =>
  assertSuccess(await fetchApi(`api/folders/${folderUuid}/files`));

export const listFolderFileCounts = async () =>
  assertSuccess(await fetchApi("api/folder-files/counts"));

export const uploadFolderFile = async (folderUuid, file) => {
  validateFolderPdf(file);
  const data = new FormData();
  data.append("pdf", file);
  return assertSuccess(
    await fetchApi(`api/folders/${folderUuid}/files`, {
      method: "POST",
      data,
    }),
  );
};

export const moveFolderFile = async (fileUuid, folderUuid) =>
  assertSuccess(
    await fetchApi(`api/folder-files/${fileUuid}/move`, {
      method: "PUT",
      data: { folder_uuid: folderUuid },
    }),
  );

export const renameFolderFile = async (fileUuid, name) =>
  assertSuccess(
    await fetchApi(`api/folder-files/${fileUuid}/rename`, {
      method: "PUT",
      data: { name },
    }),
  );

export const deleteFolderFile = async (fileUuid) =>
  assertSuccess(
    await fetchApi(`api/folder-files/${fileUuid}`, {
      method: "DELETE",
    }),
  );

export const getFolderFileViewUrl = async (fileUuid) => {
  const token = await getToken();
  return `${getApiBaseUrl()}/api/folder-files/${fileUuid}?token=${encodeURIComponent(
    token || "",
  )}`;
};

export { MAX_PDF_SIZE };
