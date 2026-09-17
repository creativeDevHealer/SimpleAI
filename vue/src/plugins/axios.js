// src/axios.js
import axios from "axios";
import {
  getToken,
  saveToken,
  getRefreshToken,
  saveRefreshToken,
} from "@/utils/tokenStorage";
import { getBaseUrl } from "@/config/baseUrl";

const baseURL = getBaseUrl();

const api = axios.create({
  baseURL,
});

api.interceptors.request.use(async (config) => {
  const token = await getToken();
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  config.headers.Accept = "application/json";

  if (config.data instanceof FormData) {
    // חשוב למחוק Content-Type אם נשארה הגדרה ממקום אחר
    delete config.headers["Content-Type"];
  } else {
    config.headers["Content-Type"] = "application/json";
  }

  return config;
});

// ─── 401 interceptor: silent token refresh ───────────────────────────────────
let _isRefreshing = false;
let _refreshQueue = []; // callbacks waiting for the new token

function _processQueue(error, token = null) {
  _refreshQueue.forEach((cb) => (error ? cb.reject(error) : cb.resolve(token)));
  _refreshQueue = [];
}

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const originalRequest = error.config;

    // Only intercept 401 errors that haven't already been retried
    if (error.response?.status !== 401 || originalRequest._isRetry) {
      return Promise.reject(error);
    }

    // If already refreshing, queue this request
    if (_isRefreshing) {
      return new Promise((resolve, reject) => {
        _refreshQueue.push({ resolve, reject });
      })
        .then((newToken) => {
          originalRequest.headers.Authorization = `Bearer ${newToken}`;
          return api(originalRequest);
        })
        .catch((err) => Promise.reject(err));
    }

    originalRequest._isRetry = true;
    _isRefreshing = true;

    try {
      const refreshToken = await getRefreshToken();

      if (!refreshToken) {
        throw new Error("No refresh token");
      }

      // Use a raw axios instance to avoid triggering this interceptor again
      const refreshResponse = await axios.post(
        `${baseURL}api/auth/refresh`,
        { refresh_token: refreshToken },
        {
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
          },
        },
      );

      const resData = refreshResponse.data;

      if (!resData?.status || !resData?.data?.token) {
        throw new Error("Refresh failed");
      }

      const newToken = resData.data.token;
      const newRefreshToken = resData.data.refresh_token;

      await saveToken(newToken);
      if (newRefreshToken) {
        await saveRefreshToken(newRefreshToken);
      }

      // Keep reactive consumers (including the WebSocket lifecycle) aligned
      // with the token that was persisted by the silent refresh.
      const { useAuthStore } = await import("@/stores/auth");
      const authStore = useAuthStore();
      authStore.token = newToken;

      // Update the default header for subsequent requests
      api.defaults.headers.common.Authorization = `Bearer ${newToken}`;

      _processQueue(null, newToken);

      originalRequest.headers.Authorization = `Bearer ${newToken}`;
      return api(originalRequest);
    } catch (refreshError) {
      _processQueue(refreshError, null);

      // Lazy-import auth store to avoid circular dependency at module load time
      try {
        const { useAuthStore } = await import("@/stores/auth");
        const authStore = useAuthStore();
        await authStore.logout();
      } catch (_) {
        // If store import fails, just clear tokens directly
        const { clearToken: _clearToken, clearRefreshToken: _clearRefresh } =
          await import("@/utils/tokenStorage");
        await _clearToken();
        await _clearRefresh();
      }

      return Promise.reject(refreshError);
    } finally {
      _isRefreshing = false;
    }
  },
);

/**
 * Fetch data from the API with standardized response handling.
 *
 * - If the request is successful (`status === true` and `message === 'Success'`),
 *   returns an object: { status: true, data: ... }.
 * - If the request fails or the server returns an error, returns the full server response,
 *   including status, message, and any data.
 *
 * @param {string} url - The API endpoint (without the baseURL).
 * @param {object} options - Optional request options:
 *   @property {string} [method='GET'] - HTTP method ('GET', 'POST', 'PUT', etc.).
 *   @property {object} [params={}] - Query parameters for GET requests.
 *   @property {object|FormData} [data={}] - Request body for POST/PUT requests.
 * @returns {Promise<object>} - The API response:
 *   - On success: { status: true, data: ... }
 *   - On failure: { status: false, message: string, data?: any } or the server's full response.
 */

export async function fetchApi(url, options = {}) {
  try {
    const { method = "GET", params = {}, data = {} } = options;

    const response = await api.request({
      url,
      method,
      params,
      data,
    });
    return response.data; // כולל status/message/data
  } catch (err) {
    if (err.response && err.response.data) {
      return err.response.data; // JSON עם status=false
    }
    return { status: false, message: err.message || "API error", data: null };
  }
}

// ייצוא baseURL לשימוש בתמונות ונכסים סטטיים אחרים
export { baseURL };

export default api;
