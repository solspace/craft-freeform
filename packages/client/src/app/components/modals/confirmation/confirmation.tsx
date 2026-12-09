import { useSuspendEscapeStack } from "@ff-client/contexts/escape/escape.context";
import translate from "@ff-client/utils/translations";
import { createElement, useLayoutEffect, useRef } from "react";
import { createPortal } from "react-dom";

import {
  Actions,
  CancelButton,
  ContinueButton,
  DeleteButton,
  DialogStyles,
  Message,
} from "./confirmation.styles";
import type { ConfirmationOptions } from "./confirmation.types";

type CraftDialogElement = HTMLElement & {
  open: boolean;
  updateComplete: Promise<boolean>;
  dialogElement: HTMLDialogElement | null;
};

type Props = ConfirmationOptions & {
  appearance?: "settings";
  onClose: () => void;
};

export const ConfirmationDialog: React.FC<Props> = ({
  title,
  message,
  onConfirm,
  confirmLabel = translate("Delete"),
  destructive = true,
  appearance,
  onClose,
}) => {
  const ref = useRef<CraftDialogElement>(null);
  const cancelRef = useRef<HTMLButtonElement>(null);
  const deleteRef = useRef<HTMLButtonElement>(null);
  const current = useRef({ onConfirm, onClose });
  current.current = { onConfirm, onClose };
  const finished = useRef(false);
  useSuspendEscapeStack();

  useLayoutEffect(() => {
    const element = ref.current;
    if (!element) return;
    let disposed = false;
    const cancel = () => {
      if (!finished.current) {
        finished.current = true;
        current.current.onClose();
      }
    };
    element.addEventListener("craft-before-hide", cancel);

    void customElements.whenDefined("craft-dialog").then(async () => {
      await element.updateComplete;
      if (disposed) return;
      element.open = true;
      await element.updateComplete;
      if (!disposed) cancelRef.current?.focus();
    });

    return () => {
      disposed = true;
      element.removeEventListener("craft-before-hide", cancel);
      // Close before removing the component so focus returns to its opener.
      element.open = false;
      element.dialogElement?.close();
    };
  }, []);

  const close = () => {
    if (finished.current) return;
    finished.current = true;
    current.current.onClose();
  };
  const confirm = () => {
    if (finished.current) return;
    finished.current = true;
    current.current.onClose();
    current.current.onConfirm();
  };

  const ConfirmButton = destructive ? DeleteButton : ContinueButton;
  const useSettingsAppearance = appearance === "settings";

  return createPortal(
    <>
      {!useSettingsAppearance && <DialogStyles />}
      {createElement(
        "craft-dialog",
        {
          ref,
          className: useSettingsAppearance
            ? "ff-settings-delete-dialog"
            : "ff-delete-confirmation",
          label: title,
          ...(useSettingsAppearance ? {} : { "no-close": true }),
          onKeyDownCapture: (event: React.KeyboardEvent) => {
            if (useSettingsAppearance) return;

            // Let the native dialog handle these keys without reaching the
            // builder or the Craft slideout underneath it.
            if (event.key === "Escape" || event.key === "Tab") {
              event.stopPropagation();
            }
            if (event.key === "Tab") {
              const wrapsBack =
                event.shiftKey && event.target === cancelRef.current;
              const wrapsForward =
                !event.shiftKey && event.target === deleteRef.current;
              if (wrapsBack || wrapsForward) {
                event.preventDefault();
                (wrapsBack ? deleteRef : cancelRef).current?.focus();
              }
            }
          },
        },
        <Message>{message}</Message>,
        useSettingsAppearance ? (
          [
            createElement(
              "craft-button",
              {
                key: "cancel",
                ref: cancelRef,
                type: "button",
                slot: "footer",
                onClick: close,
              },
              translate("Cancel"),
            ),
            createElement(
              "craft-button",
              {
                key: "confirm",
                ref: deleteRef,
                type: "button",
                slot: "footer",
                variant: destructive ? "danger" : "primary",
                onClick: confirm,
              },
              confirmLabel,
            ),
          ]
        ) : (
          <Actions>
            <CancelButton ref={cancelRef} onClick={close}>
              {translate("Cancel")}
            </CancelButton>
            <ConfirmButton ref={deleteRef} onClick={confirm}>
              {confirmLabel}
            </ConfirmButton>
          </Actions>
        ),
      )}
    </>,
    document.body,
  );
};
