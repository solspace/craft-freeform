import { act, useEffect, useState } from "react";
import { afterEach, expect, it, vi } from "vitest";
import { mountFreeformApp } from "./mount-freeform-app";

let dispose: (() => void) | undefined;
afterEach(async () => {
  await act(() => dispose?.());
  dispose = undefined;
  document.body.replaceChildren();
});

it("mounts restored screen fragments, cleans up old roots, and ignores unrelated screens", async () => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  const cleanup = vi.fn();
  const Editor = () => {
    const [value, setValue] = useState("Original");
    useEffect(() => cleanup, []);
    return (
      <button type="button" onClick={() => setValue("Unsaved edit")}>
        {value}
      </button>
    );
  };
  await act(() => {
    dispose = mountFreeformApp(() => <Editor />);
  });
  expect(document.querySelector("button")).toBeNull();

  await act(async () => {
    document.body.innerHTML = '<main><div id="freeform-client"></div></main>';
  });
  const button = document.querySelector("button")!;
  await act(() => button.click());
  await act(async () => {
    document.querySelector("main")!.append(document.createElement("aside"));
  });
  expect(document.querySelector("button")).toBe(button);
  expect(button.textContent).toBe("Unsaved edit");
  expect(cleanup).not.toHaveBeenCalled();

  await act(async () => {
    document.body.innerHTML = "<main>Native Craft screen</main>";
  });
  expect(cleanup).toHaveBeenCalledTimes(1);
  expect(document.getElementById("freeform-client")).toBeNull();

  await act(async () => {
    document.body.innerHTML = '<main><div id="freeform-client"></div></main>';
  });
  expect(document.querySelector("button")?.textContent).toBe("Original");
  expect(document.querySelector("button")).not.toBe(button);
});

it("lets the native screen own its React root and dispose it on navigation", async () => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  document.body.innerHTML =
    '<div id="freeform-client" data-freeform-native></div>';
  const target = document.getElementById("freeform-client")!;
  const release = vi.fn();
  const Editor = (): React.ReactElement => {
    useEffect(() => release, []);
    return <button type="button">Native builder</button>;
  };

  await act(() => {
    dispose = mountFreeformApp(() => <p>Bridged builder</p>);
  });
  expect(target.textContent).toBe("");

  let unmount: (() => void) | undefined;
  await act(() => {
    unmount = mountFreeformApp(() => <Editor />, target);
  });
  expect(target.textContent).toBe("Native builder");

  await act(() => unmount?.());
  expect(target.textContent).toBe("");
  expect(release).toHaveBeenCalledOnce();
});
