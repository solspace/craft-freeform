import { expect, it } from "vitest";
import { highlightTwigTextarea } from "./twig-textarea-highlight";

it("shows every warning line in Craft's input slot and keeps the textarea first", () => {
  const host = document.createElement("div");
  const slot = document.createElement("slot");
  slot.name = "input";
  host.attachShadow({ mode: "open" }).append(slot);
  const textarea = document.createElement("textarea");
  textarea.slot = "input";
  textarea.value = "First warning\nNormal text\nSecond warning";
  host.append(textarea);
  document.body.append(host);

  try {
    const remove = highlightTwigTextarea(textarea, new Set([1, 3]));
    const [input, mirror] = slot.assignedElements();
    expect(input).toBe(textarea);
    expect(mirror?.getAttribute("aria-hidden")).toBe("true");
    expect(
      Array.from(
        mirror.querySelectorAll(".ff-twig-textarea-line"),
        (line) => line.textContent,
      ),
    ).toEqual(["First warning", "Second warning"]);

    remove?.();
    expect(slot.assignedElements()).toEqual([textarea]);
    expect(textarea.classList.contains("ff-twig-textarea-marked")).toBe(false);
  } finally {
    host.remove();
  }
});
