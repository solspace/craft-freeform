import { type RefObject, useEffect } from "react";

export const useFocusAfterPaint = (
  ref: RefObject<HTMLElement | null>,
  enabled = true,
  selector?: string,
): void => {
  useEffect(() => {
    if (!enabled) return;

    const previousFocus = document.activeElement;
    let focusFrame = 0;

    // Let the browser paint the new surface before focus forces layout.
    const paintFrame = requestAnimationFrame(() => {
      focusFrame = requestAnimationFrame(() => {
        if (document.activeElement !== previousFocus) return;

        const container = ref.current;
        const target = selector
          ? container?.querySelector<HTMLElement>(selector)
          : container;
        target?.focus({ preventScroll: true });
      });
    });

    return () => {
      cancelAnimationFrame(paintFrame);
      cancelAnimationFrame(focusFrame);
    };
  }, [ref, enabled, selector]);
};
