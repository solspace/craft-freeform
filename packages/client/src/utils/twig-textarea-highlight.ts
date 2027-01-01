export function highlightTwigTextarea(
  textarea: HTMLTextAreaElement,
  warningLines: ReadonlySet<number>,
): (() => void) | undefined {
  const parent = textarea.parentElement;
  const lines = textarea.value.split("\n");
  if (!parent || !warningLines.size) return;

  const mirror = document.createElement("div");
  mirror.className = "ff-twig-textarea-mirror";
  mirror.setAttribute("aria-hidden", "true");
  for (const [index, text] of lines.entries()) {
    const row = document.createElement("span");
    row.textContent = text || "\u00a0";
    row.classList.toggle("ff-twig-textarea-line", warningLines.has(index + 1));
    mirror.append(row);
  }

  const originalColor = getComputedStyle(textarea).backgroundColor;
  const positionParent = getComputedStyle(parent).position === "static";
  if (positionParent) parent.classList.add("ff-twig-textarea-position");
  if (textarea.slot) {
    // Keep the textarea first so Craft can still find its input.
    mirror.slot = textarea.slot;
    textarea.after(mirror);
  } else {
    textarea.before(mirror);
  }
  textarea.classList.add("ff-twig-textarea-marked");

  const scroll = () => {
    mirror.scrollTop = textarea.scrollTop;
    mirror.scrollLeft = textarea.scrollLeft;
  };
  const layout = () => {
    const style = getComputedStyle(textarea);
    for (const property of [
      "font",
      "line-height",
      "letter-spacing",
      "padding",
      "border-width",
      "border-radius",
      "direction",
      "tab-size",
      "white-space",
      "overflow-wrap",
      "text-align",
    ]) {
      mirror.style.setProperty(property, style.getPropertyValue(property));
    }
    Object.assign(mirror.style, {
      inset: "auto",
      top: `${textarea.offsetTop}px`,
      left: `${textarea.offsetLeft}px`,
      width: `${textarea.clientWidth + textarea.clientLeft * 2}px`,
      height: `${textarea.offsetHeight}px`,
      backgroundColor: originalColor,
    });
    scroll();
  };
  const observer =
    typeof ResizeObserver === "undefined"
      ? undefined
      : new ResizeObserver(layout);
  observer?.observe(textarea);
  textarea.addEventListener("scroll", scroll);
  layout();

  return () => {
    textarea.removeEventListener("scroll", scroll);
    observer?.disconnect();
    mirror.remove();
    textarea.classList.remove("ff-twig-textarea-marked");
    if (positionParent) parent.classList.remove("ff-twig-textarea-position");
  };
}
