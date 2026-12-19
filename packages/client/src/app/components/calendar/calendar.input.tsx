import { type ComponentPropsWithRef, createElement } from "react";

export const CalendarInput = (props: ComponentPropsWithRef<"input">) =>
  createElement(
    "craft-input",
    { width: "full", disabled: props.disabled },
    <input {...props} slot="input" />,
  );
