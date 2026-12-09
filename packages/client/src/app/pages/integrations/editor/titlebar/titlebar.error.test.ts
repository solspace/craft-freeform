import { expect, it } from "vitest";
import { connectionErrorMessage } from "./titlebar.error";

it.each([
  [
    '{"message":"Authorization has been denied for this request."}',
    "Authorization has been denied for this request.",
  ],
  [
    'Client error: `GET https://test.invalid/path` resulted in a `401 Unauthorized` response: {"Code":100,"Message":"Invalid API Key"}',
    "Invalid API Key",
  ],
  ['{"error":{"message":"Access denied"}}', "Access denied"],
  ["Connection timed out.", "Connection timed out."],
  [
    "Server error: `GET https://test.invalid/path` resulted in a `503 Service Unavailable` response: <html>",
    "503 Service Unavailable",
  ],
  ['{"code":401}', undefined],
])("shows a readable message for %s", (input, message) => {
  expect(connectionErrorMessage(input)).toBe(message);
});
