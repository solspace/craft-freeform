import PubSub from "@editor/store/middleware/pubsub";
import {
  TOPIC_ERRORS,
  TOPIC_SAVE,
  TOPIC_UPSERTED,
} from "@editor/store/middleware/state-persist";
import { act } from "react";
import { createRoot, type Root } from "react-dom/client";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { useSaveFeedback } from "./use-save-feedback";

const store = vi.hoisted(() => ({ getState: vi.fn() }));
vi.mock("@editor/store", () => ({ useAppStore: () => store }));

let host: HTMLDivElement;
let root: Root;

function Status() {
  return <>{useSaveFeedback("form-uid")}</>;
}

async function publish(topic: symbol) {
  await act(async () => PubSub.publish(topic, store));
}

async function advance(milliseconds: number) {
  await act(async () => {
    vi.advanceTimersByTime(milliseconds);
  });
}

beforeEach(async () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  vi.useFakeTimers({ toFake: ["performance", "setTimeout", "clearTimeout"] });
  host = document.createElement("div");
  root = createRoot(host);
  await act(async () => root.render(<Status />));
});

afterEach(async () => {
  await act(async () => root.unmount());
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

it("shows Saving for at least a second and Saved for three seconds", async () => {
  await publish(TOPIC_SAVE);
  await advance(100);
  await publish(TOPIC_UPSERTED);
  await advance(899);
  expect(host.textContent).toBe("saving");

  await advance(1);
  expect(host.textContent).toBe("saved");
  await advance(2999);
  expect(host.textContent).toBe("saved");
  await advance(1);
  expect(host.textContent).toBe("idle");
});

it("waits for a slow save to succeed", async () => {
  await publish(TOPIC_SAVE);
  await advance(1500);
  expect(host.textContent).toBe("saving");

  await publish(TOPIC_UPSERTED);
  expect(host.textContent).toBe("saved");
});

it("clears Saving immediately when a save fails", async () => {
  await publish(TOPIC_SAVE);
  await advance(100);
  await publish(TOPIC_ERRORS);
  expect(host.textContent).toBe("idle");
  await advance(4000);
  expect(host.textContent).toBe("idle");
});
