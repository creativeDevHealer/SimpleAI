import api, { fetchApi } from "@/plugins/axios";
import { fileNameFromDisposition, saveBlob } from "@/utils/fileSave";
import { getApiBaseUrl } from "@/config/baseUrl";
import { getToken } from "@/utils/tokenStorage";

/**
 * API client for price quotes, price lists and customer invoices
 * (simpleai.pdf chapters 2–4). Every call resolves to the server's
 * { status, message, data, error_code? } envelope — it never throws.
 */

const q = (uuid) => `api/quotes/${encodeURIComponent(uuid)}`;
const pl = (uuid) => `api/price-lists/${encodeURIComponent(uuid)}`;
const inv = (uuid) => `api/customer-invoices/${encodeURIComponent(uuid)}`;

/**
 * A stored quote PDF is served by an authenticated endpoint, never from the
 * public web root: it holds customer names, prices and claim numbers. The PDF
 * opens in a browser tab, so the token travels in the query string — the same
 * way an inspection report PDF is opened.
 */
export async function quotePdfUrl(uuid, mode = "quote") {
  const token = await getToken();
  const query = new URLSearchParams();
  if (mode && mode !== "quote") query.set("mode", mode);
  if (token) query.set("token", token);
  const search = query.toString();
  return `${getApiBaseUrl()}/api/quotes/${encodeURIComponent(uuid)}/pdf${search ? `?${search}` : ""}`;
}

/**
 * Puts a token on a file URL the server handed back.
 *
 * Synchronous, so it can be used from a computed property that feeds an
 * `<img src>`: the token is read once (see the quote store's `viewToken`) and
 * handed in here rather than looked up per URL.
 */
export function appendAuthToken(url, token) {
  if (!url || !token || url.includes("token=")) return url;
  return `${url}${url.includes("?") ? "&" : "?"}token=${encodeURIComponent(token)}`;
}

/** Adds the caller's token to a file URL the server handed back. */
export async function withAuthToken(url) {
  if (!url) return url;
  return appendAuthToken(url, await getToken());
}

const get = (url, params = {}) => fetchApi(url, { method: "GET", params });
const post = (url, data = {}) => fetchApi(url, { method: "POST", data });
const put = (url, data = {}) => fetchApi(url, { method: "PUT", data });
const del = (url) => fetchApi(url, { method: "DELETE" });

export const QuoteApi = {
  list: (params) => get("api/quotes", params),
  create: (data) => post("api/quotes", data),
  get: (uuid) => get(q(uuid)),
  update: (uuid, data) => put(q(uuid), data),
  remove: (uuid) => del(q(uuid)),
  duplicate: (uuid, data = {}) => post(`${q(uuid)}/duplicate`, data),
  // A field report (e.g. an AR scan that failed on the phone) for the server log.
  reportDiagnostic: (data) => post("api/diagnostics", data),

  saveDrawing: (uuid, drawing, baseRevision = null, force = false) =>
    put(`${q(uuid)}/drawing`, { drawing, base_revision: baseRevision, force }),
  validateDrawing: (uuid, drawing = null) => post(`${q(uuid)}/drawing/validate`, drawing ? { drawing } : {}),
  // PNG of the drawing, used as the appendix of the quote PDF.
  saveDrawingSnapshot: (uuid, image) => post(`${q(uuid)}/drawing/snapshot`, { image }),

  // `options` carries the deliberate approval of a drawing that still has
  // errors: { override_errors, reason }.
  generateItems: (uuid, options = {}) => post(`${q(uuid)}/items/generate`, options),
  addItem: (uuid, data) => post(`${q(uuid)}/items`, data),
  updateItem: (uuid, itemUuid, data) => put(`${q(uuid)}/items/${encodeURIComponent(itemUuid)}`, data),
  deleteItem: (uuid, itemUuid) => del(`${q(uuid)}/items/${encodeURIComponent(itemUuid)}`),
  overrideQty: (uuid, itemUuid, qty, reason) =>
    post(`${q(uuid)}/items/${encodeURIComponent(itemUuid)}/override`, { qty, reason }),
  changeMaterial: (uuid, itemUuid, priceListItemId, updateDrawing) =>
    post(`${q(uuid)}/items/${encodeURIComponent(itemUuid)}/material`, {
      price_list_item_id: priceListItemId,
      update_drawing: updateDrawing,
    }),
  savePrice: (uuid, itemUuid, unitPrice) =>
    post(`${q(uuid)}/items/${encodeURIComponent(itemUuid)}/save-price`, { unit_price: unitPrice }),
  switchPriceList: (uuid, priceListUuid) => post(`${q(uuid)}/price-list`, { price_list_uuid: priceListUuid }),

  document: (uuid, mode = "quote") => get(`${q(uuid)}/document`, { mode }),
  finalize: (uuid) => post(`${q(uuid)}/finalize`),
  share: (uuid) => post(`${q(uuid)}/share`),
  sendEmail: (uuid, email) => post(`${q(uuid)}/send-email`, { email }),
  pdf: (uuid, mode = "quote") => post(`${q(uuid)}/pdf`, { mode }),
  convertToInvoice: (uuid) => post(`${q(uuid)}/invoice`),

  async exportExcel(uuid, withPrices = true) {
    try {
      const response = await api.get(`${q(uuid)}/excel`, {
        params: { prices: withPrices ? 1 : 0 },
        responseType: "blob",
      });
      const fileName = fileNameFromDisposition(response.headers?.["content-disposition"], "bill_of_quantities.xlsx");
      const saved = await saveBlob(response.data, fileName);
      return { status: true, data: saved };
    } catch (error) {
      let message = error?.message || "Export failed";
      const data = error?.response?.data;
      if (data instanceof Blob) {
        try {
          message = JSON.parse(await data.text())?.message || message;
        } catch {
          /* keep the generic message */
        }
      }
      return { status: false, message };
    }
  },

  uploadAttachment(uuid, file, kind = "photo", meta = null, fileName = null) {
    const form = new FormData();
    form.append("file", file, fileName || file.name || `${kind}.jpg`);
    form.append("kind", kind);
    if (meta) form.append("meta", JSON.stringify(meta));
    return fetchApi(`${q(uuid)}/attachments`, { method: "POST", data: form });
  },
  deleteAttachment: (uuid, attachmentUuid) => del(`${q(uuid)}/attachments/${encodeURIComponent(attachmentUuid)}`),
  planPages: (uuid, attachmentUuid) => post(`${q(uuid)}/plan-pages`, { attachment_uuid: attachmentUuid }),
  aiTakeoff: (uuid, payload) => post(`${q(uuid)}/ai-takeoff`, payload),
};

export const PriceListApi = {
  overview: () => get("api/price-lists"),
  get: (uuid) => get(pl(uuid)),
  elementTypes: () => get("api/quote-element-types"),
  createPersonal: (data = {}) => post("api/price-lists/personal", data),
  activate: (uuid) => post(`${pl(uuid)}/activate`),
  update: (uuid, data) => put(pl(uuid), data),
  remove: (uuid) => del(pl(uuid)),
  createItem: (uuid, data) => post(`${pl(uuid)}/items`, data),
  updateItem: (uuid, itemUuid, data) => put(`${pl(uuid)}/items/${encodeURIComponent(itemUuid)}`, data),
  deleteItem: (uuid, itemUuid) => del(`${pl(uuid)}/items/${encodeURIComponent(itemUuid)}`),
};

export const AdminPricingApi = {
  elementTypes: () => get("api/admin/quote-element-types"),
  createElementType: (data) => post("api/admin/quote-element-types", data),
  updateElementType: (id, data) => put(`api/admin/quote-element-types/${id}`, data),
  deleteElementType: (id) => del(`api/admin/quote-element-types/${id}`),
  priceLists: () => get("api/admin/price-lists"),
  createPriceList: (data) => post("api/admin/price-lists", data),
  setDefault: (uuid) => post(`api/admin/price-lists/${encodeURIComponent(uuid)}/default`),
};

export const InvoiceApi = {
  list: (params) => get("api/customer-invoices", params),
  create: (data) => post("api/customer-invoices", data),
  get: (uuid) => get(inv(uuid)),
  document: (uuid) => get(`${inv(uuid)}/document`),
  update: (uuid, data) => put(inv(uuid), data),
  remove: (uuid) => del(inv(uuid)),
  issue: (uuid) => post(`${inv(uuid)}/issue`),
  markPaid: (uuid, paid = true) => post(`${inv(uuid)}/paid`, { paid }),
  cancel: (uuid, reason) => post(`${inv(uuid)}/cancel`, { reason }),
  share: (uuid) => post(`${inv(uuid)}/share`),
  sendEmail: (uuid, email) => post(`${inv(uuid)}/send-email`, { email }),
  pdf: (uuid) => post(`${inv(uuid)}/pdf`),
};

export const PublicDocumentApi = {
  quote: (token) => get(`api/public/quotes/${encodeURIComponent(token)}`),
  signQuote: (token, name, signature) => post(`api/public/quotes/${encodeURIComponent(token)}/sign`, { name, signature }),
  invoice: (token) => get(`api/public/invoices/${encodeURIComponent(token)}`),
};
