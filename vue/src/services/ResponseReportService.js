import { t } from '@/plugins/i18n'
import { fetchApi } from "@/plugins/axios";
import api from "@/plugins/axios";

/**
 * Response Report API Service
 */

export async function createResponseReport(formData) {
  console.log("[ResponseReportService] createResponseReport called");
  console.log(
    "[ResponseReportService] FormData entries:",
    [...formData.entries()].map(
      ([k, v]) =>
        `${k}=${
          v instanceof File ? `File(${v.name}, ${v.size}B, ${v.type})` : v
        }`,
    ),
  );
  try {
    const response = await api.post("api/response-reports", formData);
    console.log("[ResponseReportService] create success:", response.data);
    return response.data;
  } catch (err) {
    console.error(
      "[ResponseReportService] create error:",
      err?.response?.status,
      err?.response?.data,
      err?.message,
    );
    if (err.response && err.response.data) {
      return err.response.data;
    }
    return { status: false, message: err.message || t('common.networkError'), data: null };
  }
}

export async function getResponseReport(uuid) {
  return fetchApi(`api/response-reports/${uuid}`);
}

export async function updateResponseReport(uuid, data) {
  return fetchApi(`api/response-reports/${uuid}`, {
    method: "PUT",
    data,
  });
}

export async function deleteResponseReport(uuid) {
  return fetchApi(`api/response-reports/${uuid}`, {
    method: "DELETE",
  });
}

export async function listResponseReports() {
  return fetchApi("api/response-reports/list");
}

export async function pdfToImages(uuid) {
  return fetchApi(`api/response-reports/${uuid}/pdf-to-images`, {
    method: "POST",
  });
}

export async function extractClaims(uuid) {
  return fetchApi(`api/response-reports/${uuid}/extract-claims`, {
    method: "POST",
  });
}

export async function addClaim(reportUuid, formData) {
  const response = await api.post(
    `api/response-reports/${reportUuid}/claims`,
    formData,
    { headers: { "Content-Type": "multipart/form-data" } },
  );
  return response.data;
}

export async function updateClaim(claimUuid, data) {
  return fetchApi(`api/response-reports/claims/${claimUuid}`, {
    method: "PUT",
    data,
  });
}

export async function deleteClaim(claimUuid) {
  return fetchApi(`api/response-reports/claims/${claimUuid}`, {
    method: "DELETE",
  });
}

export async function reorderClaims(reportUuid, claimUuids) {
  return fetchApi(`api/response-reports/${reportUuid}/reorder`, {
    method: "POST",
    data: { claim_uuids: claimUuids },
  });
}

export async function uploadClaimImage(claimUuid, formData) {
  const response = await api.post(
    `api/response-reports/claims/${claimUuid}/upload-image`,
    formData,
    { headers: { "Content-Type": "multipart/form-data" } },
  );
  return response.data;
}

export async function updateClaimImage(imageUuid, formData) {
  const response = await api.post(
    `api/response-reports/claims/images/${imageUuid}/update`,
    formData,
    { headers: { "Content-Type": "multipart/form-data" } },
  );
  return response.data;
}

export async function deleteClaimImage(imageUuid) {
  return fetchApi(`api/response-reports/claims/images/${imageUuid}`, {
    method: "DELETE",
  });
}

export async function generateResponseReportPdf(uuid) {
  const response = await api.post(`api/response-reports/${uuid}/generate-pdf`);
  return response.data;
}

export async function uploadResponseReportPdf(uuid, formData) {
  try {
    const response = await api.post(
      `api/response-reports/${uuid}/upload-pdf`,
      formData,
      { headers: { "Content-Type": "multipart/form-data" } },
    );
    return response.data;
  } catch (err) {
    if (err.response && err.response.data) {
      return err.response.data;
    }
    return { status: false, message: err.message || t('common.networkError'), data: null };
  }
}
