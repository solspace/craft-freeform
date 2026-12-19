import { ErrorBoundary } from "@components/form-controls/boundaries/ErrorBoundary";
import { RenderContextProvider } from "@components/form-controls/context/render.context";
import { useAppDispatch } from "@editor/store";
import { contextActions } from "@editor/store/slices/context";
import { contextSelectors } from "@editor/store/slices/context/context.selectors";
import { useEscapeStack } from "@ff-client/contexts/escape/escape.context";
import { useClickOutside } from "@ff-client/hooks/use-click-outside";
import { easings, useTransition } from "@react-spring/web";
import type React from "react";
import { useSelector } from "react-redux";

import { FieldProperties } from "./editors/fields/field-properties";
import { PageProperties } from "./editors/pages/page-properties";
import { AnimatedBlock, PropertyEditorWrapper } from "./property-editor.styles";

const routineFieldInstructions = [
  "label",
  "handle",
  "instructions",
  "placeholder",
];

export const PropertyEditor: React.FC = () => {
  const dispatch = useAppDispatch();

  const context = useSelector(contextSelectors.focus);
  const { active, type } = context;

  useEscapeStack(() => dispatch(contextActions.unfocus()), active);

  const ref = useClickOutside<HTMLDivElement>({
    callback: () => {
      dispatch(contextActions.unfocus());
    },
    isEnabled: active,
    excludeClassNames: [
      "field-layout",
      "page-buttons",
      "page-tab",
      "save-button",
      "main-tabs",
      "editable-content",
      "slideout-container",
      "cp-slideout-shade",
      "ff-delete-confirmation",
      "dropdown-rollout",
      "breadcrumbs",
      "tagify__dropdown",
      "tox",
      "elementselectormodal",
      "icon-picker-modal",
      "ff-datetime-picker",
      "ff-delete-confirmation",
      // Keep legacy and native slideouts outside the editor's click-away path.
      "freeform-slideout",
      "slideout-shade",
    ],
  });

  const transitions = useTransition(active ? [context] : null, {
    from: { transform: "translate3d(20px, 0, 0)", opacity: 0 },
    enter: { transform: "translate3d(0px, 0, 0)", opacity: 1, zIndex: 2 },
    leave: { transform: "translate3d(-12px, 0, 0)", opacity: 0 },
    config: { duration: 150, easing: easings.easeOutCubic },
    immediate: window.matchMedia?.("(prefers-reduced-motion: reduce)").matches,
  });

  return (
    <RenderContextProvider
      size="small"
      collapsibleInstructions={
        type === "field" ? routineFieldInstructions : undefined
      }
    >
      <PropertyEditorWrapper $active={active} ref={ref}>
        <ErrorBoundary
          message={`Could not load property editor for "${type}" type`}
        >
          {transitions((style, item) => (
            <AnimatedBlock style={style}>
              {!!item && item.type === "field" && (
                <FieldProperties uid={item.uid} />
              )}
              {!!item && item.type === "page" && (
                <PageProperties uid={item.uid} />
              )}
            </AnimatedBlock>
          ))}
        </ErrorBoundary>
      </PropertyEditorWrapper>
    </RenderContextProvider>
  );
};
