// Shared config for scale tests
// Override via env vars when running k6:
//   BASE_URL=https://simpleai.co.il k6 run script.js

export const BASE_URL = __ENV.BASE_URL || "https://dev.simpleai.co.il";

export const TEST_EMAIL = __ENV.K6_TEST_EMAIL || "";
export const TEST_PASSWORD = __ENV.K6_TEST_PASSWORD || "";

export const DEFAULT_THRESHOLDS = {
  http_req_failed: ["rate<0.01"],
  http_req_duration: ["p(95)<2000"],
};
