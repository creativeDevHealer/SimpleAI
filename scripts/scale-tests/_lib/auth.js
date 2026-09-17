// JWT login helper for scale tests
// Returns a bearer token. Call once in setup().

import http from "k6/http";
import { BASE_URL, TEST_EMAIL, TEST_PASSWORD } from "./config.js";

export function login(email = TEST_EMAIL, password = TEST_PASSWORD) {
  if (!email || !password) {
    throw new Error(
      "Missing K6_TEST_EMAIL / K6_TEST_PASSWORD env vars. See scripts/scale-tests/.env.example",
    );
  }

  const res = http.post(
    `${BASE_URL}/api/login`,
    JSON.stringify({ email, password }),
    { headers: { "Content-Type": "application/json" } },
  );

  if (res.status !== 200) {
    throw new Error(`Login failed: ${res.status} ${res.body}`);
  }

  const body = res.json();
  // Backend response shape: { status, data: { token, user, ... }, message }
  const token = (body && body.data && body.data.token) || (body && body.token);
  if (!token) {
    throw new Error(`No token in login response: ${res.body}`);
  }
  return token;
}
