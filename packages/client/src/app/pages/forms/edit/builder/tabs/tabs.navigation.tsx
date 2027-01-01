import { Chevron } from "@ff-client/assets/icons/icon";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import {
  autoUpdate,
  FloatingFocusManager,
  FloatingPortal,
  flip,
  offset,
  shift,
  useClick,
  useDismiss,
  useFloating,
  useInteractions,
  useListNavigation,
  useRole,
} from "@floating-ui/react";
import {
  createElement,
  type MouseEventHandler,
  useCallback,
  useEffect,
  useId,
  useLayoutEffect,
  useRef,
  useState,
} from "react";
import { matchPath, NavLink, useLocation } from "react-router-dom";
import { fitTabs } from "./tabs.overflow";
import {
  NavigationTabs,
  OverflowMenu,
  TabMeasurements,
  TabsRegion,
} from "./tabs.styles";

export type BuilderTab = {
  to: string;
  label: string;
  end?: boolean;
  errors?: boolean;
};

function TabLabel({
  label,
  selected = false,
  more = false,
}: {
  label: string;
  selected?: boolean;
  more?: boolean;
}) {
  // Craft exposes selected as a read-only property backed by this attribute.
  const setTab = useCallback(
    (tab: HTMLElement | null) => {
      tab?.toggleAttribute("selected", selected);
    },
    [selected],
  );

  return createElement(
    "craft-tab",
    { ref: setTab },
    label,
    more && (
      <Chevron
        slot="suffix"
        aria-hidden="true"
        width="10"
        height="6"
        viewBox="4.5 7.5 15 9"
        strokeWidth="2.25"
      />
    ),
  );
}

export function TabsNavigation({
  tabs,
  previewActive,
  overflowLink,
}: {
  tabs: BuilderTab[];
  previewActive?: number;
  overflowLink?: {
    href: string;
    label: string;
    onClick: MouseEventHandler<HTMLElement>;
  };
}) {
  const tabCount = tabs.length;
  const reserveMore = Boolean(overflowLink);
  const { pathname } = useLocation();
  const active =
    previewActive ??
    Math.max(
      0,
      tabs.findIndex((tab) =>
        matchPath({ path: tab.to, end: tab.end ?? false }, pathname),
      ),
    );
  const region = useRef<HTMLDivElement>(null);
  const measurements = useRef<HTMLDivElement>(null);
  const [visible, setVisible] = useState<number[]>([active]);
  const [open, setOpen] = useState(false);
  const [focusIndex, setFocusIndex] = useState<number | null>(null);
  const listRef = useRef<Array<HTMLAnchorElement | null>>([]);
  const menuId = useId();

  // ResizeObserver already tracks label and error widths across renders.
  useLayoutEffect(() => {
    const measure = () => {
      if (!region.current || !measurements.current) return;
      const available = region.current.getBoundingClientRect().width - 2;
      if (available <= 0) return;
      const nodes = Array.from(measurements.current.children);
      const widths = nodes
        .slice(0, tabCount)
        .map((node) => node.getBoundingClientRect().width);
      const moreWidth = nodes[tabCount]?.getBoundingClientRect().width ?? 0;
      const gap =
        parseFloat(getComputedStyle(measurements.current).columnGap) || 0;
      const next = fitTabs(
        widths.map((width) => width + gap),
        available,
        moreWidth + gap,
        active,
        reserveMore,
      );
      setVisible((previous) =>
        previous.join() === next.join() ? previous : next,
      );
    };
    measure();
    const observer =
      typeof ResizeObserver === "undefined"
        ? null
        : new ResizeObserver(measure);
    if (region.current) observer?.observe(region.current);
    if (measurements.current) {
      Array.from(measurements.current.children).forEach((node) => {
        observer?.observe(node);
      });
    }
    window.addEventListener("resize", measure);
    document.fonts?.addEventListener("loadingdone", measure);
    return () => {
      observer?.disconnect();
      window.removeEventListener("resize", measure);
      document.fonts?.removeEventListener("loadingdone", measure);
    };
  }, [active, tabCount, reserveMore]);

  const overflow = tabs.filter((_, index) => !visible.includes(index));
  const hasMore = overflow.length > 0 || reserveMore;
  useEffect(() => {
    if (!hasMore) setOpen(false);
  }, [hasMore]);

  const { refs, floatingStyles, context } = useFloating({
    open,
    onOpenChange: setOpen,
    placement: "bottom-end",
    strategy: "fixed",
    middleware: [offset(6), flip(), shift({ padding: 8 })],
    whileElementsMounted: autoUpdate,
  });
  const { getReferenceProps, getFloatingProps, getItemProps } = useInteractions(
    [
      useClick(context),
      useDismiss(context),
      useRole(context, { role: "menu" }),
      useListNavigation(context, {
        listRef,
        activeIndex: focusIndex,
        onNavigate: setFocusIndex,
        loop: true,
      }),
    ],
  );

  return (
    <TabsRegion ref={region} data-wizard-tour="tabs">
      <NavigationTabs>
        {tabs.map((tab, index) =>
          visible.includes(index) ? (
            previewActive !== undefined ? (
              <button
                key={tab.to}
                type="button"
                tabIndex={-1}
                className={classes(
                  index === active && "active",
                  tab.errors && "errors",
                )}
                data-builder-tab={tab.to}
              >
                <TabLabel label={tab.label} selected={index === active} />
              </button>
            ) : (
              <NavLink
                key={tab.to}
                to={tab.to}
                end={tab.end}
                className={classes(tab.errors && "errors")}
              >
                {({ isActive }) => (
                  <TabLabel label={tab.label} selected={isActive} />
                )}
              </NavLink>
            )
          ) : null,
        )}
        {hasMore && (
          <button
            ref={refs.setReference}
            type="button"
            className={classes(overflow.some((tab) => tab.errors) && "errors")}
            {...getReferenceProps({
              "aria-controls": open ? menuId : undefined,
            })}
          >
            <TabLabel label={translate("More")} more />
          </button>
        )}
      </NavigationTabs>
      <TabMeasurements ref={measurements} aria-hidden="true" inert>
        {tabs.map((tab) => (
          <span key={tab.to}>
            <TabLabel label={tab.label} />
          </span>
        ))}
        <span>
          <TabLabel label={translate("More")} more />
        </span>
      </TabMeasurements>
      {open && hasMore && (
        <FloatingPortal>
          <FloatingFocusManager
            context={context}
            modal={false}
            initialFocus={-1}
          >
            <OverflowMenu
              ref={refs.setFloating}
              style={floatingStyles}
              {...getFloatingProps({ id: menuId })}
            >
              {overflow.map((tab, index) => (
                <NavLink
                  key={tab.to}
                  ref={(node) => {
                    listRef.current[index] = node;
                  }}
                  to={tab.to}
                  end={tab.end}
                  role="menuitem"
                  tabIndex={focusIndex === index ? 0 : -1}
                  className={classes(tab.errors && "errors")}
                  {...getItemProps({ onClick: () => setOpen(false) })}
                >
                  {tab.label}
                  {tab.errors && <span data-icon="alert" aria-hidden="true" />}
                </NavLink>
              ))}
              {overflowLink && (
                <a
                  ref={(node) => {
                    listRef.current[overflow.length] = node;
                  }}
                  href={overflowLink.href}
                  role="menuitem"
                  tabIndex={focusIndex === overflow.length ? 0 : -1}
                  {...getItemProps({
                    onClick: (event) => {
                      setOpen(false);
                      overflowLink.onClick(event);
                    },
                  })}
                >
                  {overflowLink.label}
                </a>
              )}
            </OverflowMenu>
          </FloatingFocusManager>
        </FloatingPortal>
      )}
    </TabsRegion>
  );
}
