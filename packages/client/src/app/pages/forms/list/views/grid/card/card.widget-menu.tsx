import config from "@config/freeform/freeform.config";
import { Chevron, Icon } from "@ff-client/assets/icons/icon";
import { useEscapeStack } from "@ff-client/contexts/escape/escape.context";
import translate from "@ff-client/utils/translations";
import sharedPaths from "@ff-icons/shared-paths";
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
  useRole,
} from "@floating-ui/react";
import { useState } from "react";
import styled from "styled-components";
import {
  ToolbarMenu,
  ToolbarMenuItem,
  ToolbarMenuTrigger,
} from "../../../list-view.styles";

const choices = [
  {
    type: "linear",
    label: "Linear Chart",
    path: "M3 3v18h18M6 15l4-5 4 3 6-8",
  },
  {
    type: "radial",
    label: "Radial Chart",
    path: "M12 3a9 9 0 1 0 9 9h-9V3Zm4 0v5h5a9 9 0 0 0-5-5Z",
  },
  {
    type: "recent",
    label: "Recent Submissions",
    path: sharedPaths.list,
  },
  {
    type: "quick-form",
    label: "Quick Form",
    path: "M4 3h16v18H4ZM8 7h8M8 11h8M8 15h4",
  },
  {
    type: "activity-health",
    label: "Activity & Health",
    path: "M3 12h4l3-8 4 16 3-8h4",
  },
  {
    type: "integration-status",
    label: "Integration Status",
    path: sharedPaths.triangleWarning,
  },
] as const;

const Choice = styled(ToolbarMenuItem)`
  svg { display: block; width: 20px; height: 20px; flex-shrink: 0; }
`;

export const WidgetTypeMenu = ({
  onSelect,
}: {
  onSelect: (type: string) => void;
}) => {
  const [open, setOpen] = useState(false);
  useEscapeStack(() => setOpen(false), open);
  const { refs, floatingStyles, context } = useFloating({
    open,
    onOpenChange: setOpen,
    placement: "bottom-end",
    strategy: "fixed",
    middleware: [offset(4), flip(), shift({ padding: 12 })],
    whileElementsMounted: autoUpdate,
  });
  const { getReferenceProps, getFloatingProps } = useInteractions([
    useClick(context),
    useDismiss(context, { escapeKey: false }),
    useRole(context, { role: "dialog" }),
  ]);
  return (
    <>
      <ToolbarMenuTrigger
        type="button"
        className="btn"
        aria-label={translate("Insert widget")}
        ref={refs.setReference}
        {...getReferenceProps()}
      >
        <Icon name="plus" width="12" height="12" strokeWidth="3" />
        {translate("Widgets")}
        <Chevron width="12" height="12" viewBox="3 3 18 18" strokeWidth="2.5" />
      </ToolbarMenuTrigger>
      {open && (
        <FloatingPortal>
          <FloatingFocusManager context={context} modal={false}>
            <ToolbarMenu
              ref={refs.setFloating}
              style={floatingStyles}
              {...getFloatingProps({
                "aria-label": translate("Insert widget"),
              })}
            >
              <ul>
                {choices
                  .filter(({ type }) => {
                    if (type === "activity-health") {
                      return config.metadata?.freeform?.canViewActivity;
                    }
                    if (type === "integration-status") {
                      return config.permissions.integrations !== "none";
                    }
                    return true;
                  })
                  .map(({ type, label, path }) => (
                    <li key={type}>
                      <Choice
                        type="button"
                        onClick={() => {
                          setOpen(false);
                          onSelect(type);
                        }}
                      >
                        <svg
                          viewBox="0 0 24 24"
                          aria-hidden="true"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="1.7"
                          strokeLinecap="round"
                          strokeLinejoin="round"
                        >
                          <path d={path} />
                        </svg>
                        {translate(label)}
                      </Choice>
                    </li>
                  ))}
              </ul>
            </ToolbarMenu>
          </FloatingFocusManager>
        </FloatingPortal>
      )}
    </>
  );
};
