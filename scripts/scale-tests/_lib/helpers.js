// Helpers shared across scale tests
import http from "k6/http";

/**
 * Send a multipart/form-data request with text fields + binary file fields.
 *
 * @param {string} url
 * @param {string} token  Bearer token
 * @param {Object} fields plain text form fields { key: stringValue }
 * @param {Object} files  binary fields { key: { data, filename, content_type } }
 *                        `data` must be the result of `open(path, 'b')`
 */
export function uploadMultipart(url, token, fields, files, params) {
  fields = fields || {};
  files = files || {};
  const payload = {};
  for (const k in fields) {
    if (Object.prototype.hasOwnProperty.call(fields, k)) payload[k] = fields[k];
  }
  for (const key in files) {
    if (!Object.prototype.hasOwnProperty.call(files, key)) continue;
    const file = files[key];
    payload[key] = http.file(file.data, file.filename, file.content_type);
  }

  const reqParams = { headers: { Authorization: `Bearer ${token}` } };
  if (params && params.tags) reqParams.tags = params.tags;

  return http.post(url, payload, reqParams);
}

/** Random UUID-ish string (good enough for k6 idempotency keys) */
export function randomUuid() {
  return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    const v = c === "x" ? r : (r & 0x3) | 0x8;
    return v.toString(16);
  });
}
