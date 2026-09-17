// Scale test: Excel export for one or more inspection reports
// Endpoint: POST /api/report-exports/excel
//
// Run:
//   source scripts/scale-tests/.env
//   k6 run --vus 5 --duration 20s scripts/scale-tests/export-reports-excel.js

import http from "k6/http";
import { check, sleep } from "k6";
import { login } from "./_lib/auth.js";
import { BASE_URL } from "./_lib/config.js";

export const options = {
  vus: 5,
  duration: "20s",
  thresholds: {
    http_req_failed: ["rate<0.01"],
    "http_req_duration{name:excel-export}": ["p(95)<5000"],
  },
};

export function setup() {
  const reportUuids = String(__ENV.TEST_REPORT_UUIDS || "")
    .split(",")
    .map((value) => value.trim())
    .filter(Boolean);
  if (reportUuids.length === 0) {
    throw new Error("Missing TEST_REPORT_UUIDS env var");
  }

  return { token: login(), reportUuids };
}

export default function (data) {
  const response = http.post(
    `${BASE_URL}/api/report-exports/excel`,
    JSON.stringify({ report_uuids: data.reportUuids }),
    {
      headers: {
        Authorization: `Bearer ${data.token}`,
        "Content-Type": "application/json",
      },
      responseType: "binary",
      tags: { name: "excel-export" },
    },
  );

  check(response, {
    "status 200": (result) => result.status === 200,
    "xlsx content type": (result) =>
      String(result.headers["Content-Type"] || "").includes(
        "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
      ),
    "xlsx zip signature": (result) =>
      result.body && String.fromCharCode(...new Uint8Array(result.body.slice(0, 2))) === "PK",
  });
  sleep(1);
}