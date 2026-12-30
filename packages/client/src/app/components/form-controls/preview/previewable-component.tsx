import { PopUpPortal } from "@components/elements/pop-up-portal";
import { useEscapeStack } from "@ff-client/contexts/escape/escape.context";
import { useClickOutside } from "@ff-client/hooks/use-click-outside";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import type React from "react";
import type { ReactElement } from "react";
import { useEffect, useRef, useState } from "react";
import styled from "styled-components";

import { useZIndex } from "../context/z-index.context";

import { useEditorAnimations } from "./previewable-component.animations";
import {
  EditableContentWrapper,
  PreviewWrapper,
} from "./previewable-component.styles";
import { PropertyPreview } from "./property-preview";
import { PreviewSurface } from "./property-preview.styles";

const PreviewTrigger = styled(PreviewSurface)``;

type Props = {
  preview: ReactElement;
  onEdit?: () => void;
  onAfterEdit?: () => void;
  excludeClassNames?: string[];
  covered?: boolean;
  children:
    | React.ReactNode
    | ((isEditing: boolean, close: () => void) => React.ReactNode);
};

export const PreviewableComponent: React.FC<Props> = ({
  preview,
  onEdit,
  onAfterEdit,
  excludeClassNames = [],
  covered = false,
  children,
}) => {
  const [isEditing, setIsEditing] = useState(undefined);
  const [hasOpened, setHasOpened] = useState(false);

  const wrapperRef = useRef<HTMLDivElement>(null);
  const editorRef = useRef<HTMLDivElement>(null);
  const previousEditingRef = useRef(isEditing);

  const { editorAnimation } = useEditorAnimations({
    wrapper: wrapperRef.current,
    editor: editorRef.current,
    isEditing,
  });

  useClickOutside<HTMLDivElement>({
    callback: () => {
      setIsEditing(false);
    },
    isEnabled: isEditing && !covered,
    refObject: editorRef,
    excludeClassNames: [
      "tagify__dropdown",
      "dropdown-rollout",
      "elementselectormodal",
      "login-modal",
      "login-modal-shade",
      ...excludeClassNames,
    ],
  });

  const close = (): void => {
    setIsEditing(false);
  };

  const zIndex = useZIndex();
  const open = (): void => {
    setHasOpened(true);
    setIsEditing(true);
    onEdit?.();
  };
  useEscapeStack(() => setIsEditing(false), !!isEditing);

  // Call after-edit callbacks when the editor is being closed
  useEffect(() => {
    const wasEditing = previousEditingRef.current;

    if (wasEditing && isEditing === false) {
      onAfterEdit?.();
    }

    previousEditingRef.current = isEditing;
  }, [isEditing, onAfterEdit]);

  return (
    <PreviewWrapper ref={wrapperRef}>
      <PopUpPortal>
        <EditableContentWrapper
          style={{
            zIndex,
            visibility: covered ? "hidden" : "visible",
            pointerEvents: isEditing ? "initial" : "none",
            ...editorAnimation,
          }}
          className={classes(isEditing && "active", "editable-content")}
          ref={editorRef}
        >
          {typeof children === "function"
            ? children(isEditing, close)
            : hasOpened && children}
        </EditableContentWrapper>
      </PopUpPortal>

      <PreviewTrigger
        role="button"
        tabIndex={0}
        aria-label={translate("Click to edit data")}
        aria-expanded={!!isEditing}
        onClick={open}
        onKeyDown={(event) => {
          if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            open();
          }
        }}
      >
        <PropertyPreview>{preview}</PropertyPreview>
      </PreviewTrigger>
    </PreviewWrapper>
  );
};
