import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import { createElement, useEffect, useRef } from "react";

import type { ActionMenuChoice } from "./action-menu.types";

type Props = {
  ariaLabel?: string;
  choices: ActionMenuChoice[];
};

type CraftActionMenu = HTMLElement & {
  actions: {
    type: "button";
    label: string;
    icon?: string;
    variant?: "danger";
    onClick: () => void;
  }[];
};

export const ActionMenu: FC<Props> = ({
  choices,
  ariaLabel = translate("Actions"),
}) => {
  const menu = useRef<CraftActionMenu>(null);

  useEffect(() => {
    const element = menu.current;
    if (!element) return;

    let active = true;
    void customElements.whenDefined("craft-action-menu").then(() => {
      if (!active) return;
      element.actions = choices.map(
        ({ label, icon, destructive, onClick }) => ({
          type: "button",
          label,
          icon,
          variant: destructive ? "danger" : undefined,
          onClick,
        }),
      );
    });

    return () => {
      active = false;
    };
  }, [choices]);

  return createElement(
    "craft-action-menu",
    { ref: menu, label: ariaLabel, placement: "bottom-end" },
    createElement("craft-button", {
      slot: "invoker",
      type: "button",
      variant: "plain",
      icon: "ellipsis",
      "aria-label": ariaLabel,
    }),
  );
};
