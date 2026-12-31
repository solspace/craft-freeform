import { type PropsWithChildren, useEffect, useRef } from "react";

type Props = PropsWithChildren<{ active: boolean }>;

export function ReviewField({ active, children }: Props) {
  const field = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const container = field.current;
    if (!active || !container) return;

    const frame = requestAnimationFrame(() => {
      const control =
        container.querySelector<HTMLElement>(
          'input:not([type="hidden"]):enabled, textarea:enabled, select:enabled, [contenteditable="true"]',
        ) ??
        container.querySelector<HTMLElement>("button:enabled, craft-switch");
      container.scrollIntoView({ block: "center", inline: "nearest" });
      (control ?? container).focus({ preventScroll: true });
    });

    return () => cancelAnimationFrame(frame);
  }, [active]);

  return active ? (
    <div ref={field} tabIndex={-1}>
      {children}
    </div>
  ) : (
    children
  );
}
