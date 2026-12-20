import { createElement, type ReactNode } from "react";

type Props = {
  children?: ReactNode;
  variant?: "primary" | "fill" | "dashed" | "plain" | "danger";
  icon?: string;
  "aria-label"?: string;
  disabled?: boolean;
  loading?: boolean;
  onClick: () => void;
};

export const SlideoutButton = (props: Props) =>
  createElement("craft-button", { type: "button", variant: "fill", ...props });
