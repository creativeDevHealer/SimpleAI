// Scale test: issue image upload (binary multipart)
// Endpoint: POST /api/sync/issues/upload-image
//
// Validates the perf fix in feature/issue-image-upload-performance:
//   - Server skips GD re-encoding when image is already optimal (JPEG, < 2MB, <= 1600px)
//   - Client now compresses to 1600/0.82 to match
//
// Run:
//   source scripts/scale-tests/.env
//   k6 run --vus 10 --duration 30s scripts/scale-tests/upload-image.js
//
// Ramp test (more realistic):
//   k6 run --stage 10s:5,30s:25,10s:0 scripts/scale-tests/upload-image.js

import { check } from "k6";
import { login } from "./_lib/auth.js";
import { uploadMultipart, randomUuid } from "./_lib/helpers.js";
import { BASE_URL } from "./_lib/config.js";

// Open the fixture file once at script-init time (k6 requirement)
const SAMPLE_IMG = open("./_fixtures/sample-1600.jpg", "b");

export const options = {
  vus: 10,
  duration: "30s",
  thresholds: {
    http_req_failed: ["rate<0.01"], // < 1% errors
    http_req_duration: ["p(95)<2000"], // 95% under 2s
    "http_req_duration{name:upload}": ["p(95)<2000"],
  },
};

export function setup() {
  const token = login();
  const issueUuid = __ENV.TEST_ISSUE_UUID;
  if (!issueUuid) {
    throw new Error("Missing TEST_ISSUE_UUID env var");
  }
  return { token, issueUuid };
}

export default function (data) {
  const imageUuid = randomUuid();

  const res = uploadMultipart(
    `${BASE_URL}/api/sync/issues/upload-image`,
    data.token,
    {
      uuid: imageUuid,
      issue_uuid: data.issueUuid,
      image_type: "photo",
      caption: "k6 scale test",
      is_edited: "0",
      display_order: "0",
    },
    {
      image: {
        data: SAMPLE_IMG,
        filename: `${imageUuid}.jpg`,
        content_type: "image/jpeg",
      },
    },
    { tags: { name: "upload" } },
  );

  check(res, {
    "status 200": (r) => r.status === 200,
    "response ok": (r) => {
      try {
        return r.json("status") === true;
      } catch (_) {
        return false;
      }
    },
  });
}
