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
            viewBox="0 0 512 512"
            aria-hidden="true"
          >
            <path d="M57.7 193l9.4 16.4c8.3 14.5 21.9 25.2 38 29.8L163 255.7c17.2 4.9 29 20.6 29 38.5v39.9c0 11 6.2 21 16 25.9s16 14.9 16 25.9v39c0 15.6 14.9 26.9 29.9 22.6c16.1-4.6 28.6-17.5 32.7-33.8l2.8-11.2c4.2-16.9 15.2-31.4 30.3-40l8.1-4.6c15-8.5 24.2-24.5 24.2-41.7v-8.3c0-12.7-5.1-24.9-14.1-33.9l-3.9-3.9c-9-9-21.2-14.1-33.9-14.1H257c-11.1 0-22.1-2.9-31.8-8.4l-34.5-19.7c-4.3-2.5-7.6-6.5-9.2-11.2c-3.2-9.6 1.1-20 10.2-24.5l5.9-3c6.6-3.3 14.3-3.9 21.3-1.5l23.2 7.7c8.2 2.7 17.2-.4 21.9-7.5c4.7-7 4.2-16.3-1.2-22.8l-13.6-16.3c-10-12-9.9-29.5 .3-41.3l15.7-18.3c8.8-10.3 10.2-25 3.5-36.7l-2.4-4.2c-3.5-.2-6.9-.3-10.4-.3C163.1 48 84.4 108.9 57.7 193zM464 256c0-36.8-9.6-71.4-26.4-101.5L412 164.8c-15.7 6.3-23.8 23.8-18.5 39.8l16.9 50.7c3.5 10.4 12 18.3 22.6 20.9l29.1 7.3c1.2-9 1.8-18.2 1.8-27.5zM0 256a256 256 0 1 1 512 0A256 256 0 1 1 0 256z"></path>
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
