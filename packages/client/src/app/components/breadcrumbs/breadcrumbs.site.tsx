import config from "@config/freeform/freeform.config";
import { useSiteContext } from "@ff-client/contexts/site/site.context";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import { createElement, type FC, useEffect, useRef, useState } from "react";

import { Crumb, PopupMenu, TriggerButton } from "./breadcrumbs.site.style";

export const SiteCrumb: FC = () => {
  const [open, setOpen] = useState(false);
  const crumb = useRef<HTMLLIElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);
  const { current, list, change } = useSiteContext();

  const {
    sites: { enabled },
  } = config;

  useEffect(() => {
    if (!open) return;
    const dismiss = (event: MouseEvent): void => {
      if (!crumb.current?.contains(event.target as Node)) setOpen(false);
    };
    const onKeyDown = (event: KeyboardEvent): void => {
      if (event.key === "Escape") {
        setOpen(false);
        trigger.current?.focus();
      }
    };
    document.addEventListener("click", dismiss);
    document.addEventListener("keydown", onKeyDown);
    crumb.current
      ?.querySelector<HTMLButtonElement>("#site-crumb-menu button")
      ?.focus();
    return () => {
      document.removeEventListener("click", dismiss);
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [open]);

  if (!enabled) {
    return null;
  }

  if (list.length <= 1) {
    return null;
  }

  return (
    <Crumb className="crumb" ref={crumb}>
      <span id="site-crumb" className="crumb-link">
        <span className="cp-icon puny">
          <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            aria-hidden="true"
          >
            <path
              d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zm-18 0h18m-9-9c5 5 5 13 0 18-5-5-5-13 0-18z"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.5"
            ></path>
          </svg>
        </span>
        <span>{current.name}</span>
      </span>
      <TriggerButton
        ref={trigger}
        className="btn menubtn site-switcher-toggle"
        type="button"
        aria-label={translate("Select site")}
        aria-controls="site-crumb-menu"
        aria-expanded={open}
        onClick={() => setOpen(!open)}
      />
      {open && (
        <PopupMenu
          id="site-crumb-menu"
          className="menu"
          style={{ display: "block" }}
        >
          <ul className="padded">
            {list.map((site) => (
              <li key={site.id}>
                <button
                  type="button"
                  aria-current={
                    current.handle === site.handle ? "true" : undefined
                  }
                  onClick={() => {
                    change(site.handle);
                    setOpen(false);
                    trigger.current?.focus();
                  }}
                  className={classes(
                    "menu-item",
                    current.handle === site.handle && "sel",
                  )}
                >
                  <span className="menu-item-label">{site.name}</span>
                </button>
              </li>
            ))}
          </ul>
        </PopupMenu>
      )}
    </Crumb>
  );
};

type SiteActionMenu = HTMLElement & {
  actions: {
    label: string;
    current: boolean;
    onClick: () => void;
  }[];
};

export const CraftSiteCrumb: FC = () => {
  const { current, list, change } = useSiteContext();
  const menu = useRef<SiteActionMenu>(null);

  useEffect(() => {
    const element = menu.current;
    if (!element || !list) return;

    void customElements.whenDefined("craft-action-menu").then(() => {
      if (menu.current !== element) return;
      element.actions = list.map((site) => ({
        label: site.name,
        current: site.handle === current?.handle,
        onClick: () => change(site.handle),
      }));
    });
  }, [change, current?.handle, list]);

  if (!config.sites.enabled || !current || !list || list.length < 2) {
    return null;
  }

  const label = translate("Select site");

  return createElement(
    "craft-breadcrumb-item",
    null,
    createElement("craft-icon", { name: "globe", slot: "prefix" }),
    <span className="text-box-trim">{current.name}</span>,
    createElement(
      "craft-action-menu",
      { ref: menu, slot: "suffix", label },
      createElement("craft-button", {
        slot: "invoker",
        className: "freeform-site-crumb-trigger",
        type: "button",
        variant: "plain",
        size: "small",
        flush: "inline-end",
        icon: "chevron-down",
        inherit: "",
        "aria-label": label,
      }),
    ),
  );
};
