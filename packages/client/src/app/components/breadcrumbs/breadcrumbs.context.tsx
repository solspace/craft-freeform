import translate from "@ff-client/utils/translations";
import type React from "react";
import type { PropsWithChildren } from "react";
import {
  createContext,
  createElement,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
} from "react";
import { createPortal } from "react-dom";
import { Link } from "react-router-dom";

import { CraftSiteCrumb, SiteCrumb } from "./breadcrumbs.site";
import type { Breadcrumb } from "./breadcrumbs.types";

type ContextType = {
  stack: Breadcrumb[];
  push: (crumb: Breadcrumb) => void;
  pop: (id: string) => void;
  update: (crumb: Breadcrumb) => void;
};

const BreadcrumbContext = createContext<ContextType>({
  stack: [],
  push: () => void {},
  pop: () => void {},
  update: () => void {},
});

export const useBreadcrumbs = (crumb: Breadcrumb): void => {
  const { push, pop, update } = useContext(BreadcrumbContext);
  const { id, label, url, external } = crumb;
  const latestCrumb = useRef(crumb);

  latestCrumb.current = { id, label, url, external };

  useEffect(() => {
    update({ id, label, url, external });
  }, [external, id, label, update, url]);

  useEffect(() => {
    push(latestCrumb.current);

    return () => {
      pop(id);
    };
  }, [id, pop, push]);
};

export const BreadcrumbProvider: React.FC<PropsWithChildren> = ({
  children,
}) => {
  const [stack, setStack] = useState<Breadcrumb[]>([]);
  const craftHeader = document.querySelector<HTMLElement>(
    ".cp-header-bar__breadcrumbs",
  );
  // The native row also holds Craft's home control on narrow or condensed headers.
  const craftRow = craftHeader?.firstElementChild ?? craftHeader;
  const legacyHeader = document.getElementById("crumbs");

  const push = useCallback((crumb: Breadcrumb): void => {
    setStack((stack) => {
      const index = stack.findIndex((item) => item.id === crumb.id);
      if (index === -1) {
        return [...stack, crumb];
      }

      const current = stack[index];
      if (
        current.label === crumb.label &&
        current.url === crumb.url &&
        current.external === crumb.external
      ) {
        return stack;
      }

      const clone = [...stack];
      clone[index] = crumb;

      return clone;
    });
  }, []);

  const pop = useCallback((id: string): void => {
    setStack((stack) => stack.filter((crumb) => crumb.id !== id));
  }, []);

  const update = useCallback((crumb: Breadcrumb): void => {
    setStack((stack) => {
      const index = stack.findIndex((item) => item.id === crumb.id);
      if (index === -1) {
        return stack;
      }

      const current = stack[index];
      if (
        current.label === crumb.label &&
        current.url === crumb.url &&
        current.external === crumb.external
      ) {
        return stack;
      }

      const clone = [...stack];
      clone[index] = {
        ...current,
        ...crumb,
      };

      return clone;
    });
  }, []);

  useEffect(() => {
    if (craftHeader || !legacyHeader) return;
    legacyHeader.style.display = "block";
    legacyHeader.style.overflow = "initial";
    legacyHeader.classList.remove("empty");
  }, [craftHeader, legacyHeader]);

  return (
    <BreadcrumbContext.Provider value={{ stack, push, pop, update }}>
      {children}
      {craftRow
        ? createPortal(
            createElement(
              "craft-breadcrumbs",
              {
                className: "text-xs freeform-breadcrumbs",
                label: translate("Breadcrumbs"),
              },
              <CraftSiteCrumb />,
              stack.map(({ id, label, url, external }, index) => {
                const labelElement = (
                  <span className="text-box-trim">{label}</span>
                );
                const className = "inline-flex cp-link";
                const content =
                  index === stack.length - 1 ? (
                    labelElement
                  ) : external ? (
                    <a className={className} href={url}>
                      {labelElement}
                    </a>
                  ) : (
                    <Link className={className} to={url}>
                      {labelElement}
                    </Link>
                  );

                return createElement(
                  "craft-breadcrumb-item",
                  { key: id },
                  content,
                );
              }),
            ),
            craftRow,
          )
        : legacyHeader &&
          createPortal(
            <nav
              aria-label="Breadcrumbs"
              className="breadcrumbs freeform-breadcrumbs"
            >
              <ul id="crumb-list" className="breadcrumb-list">
                <SiteCrumb />
                {stack.map(({ id, label, url, external }) => (
                  <li key={id} className="crumb">
                    {external && <a href={url}>{label}</a>}
                    {!external && <Link to={url}>{label}</Link>}
                  </li>
                ))}
              </ul>
            </nav>,
            legacyHeader,
          )}
    </BreadcrumbContext.Provider>
  );
};
