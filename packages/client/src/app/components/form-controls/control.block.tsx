import {
  ControlWrapper,
  ExtraContent,
  FormField,
  LabelGroup,
  LabelInstructionsWrapper,
} from "@components/form-controls/control.styles";
import FormInstructions, {
  CollapsibleFieldHelp,
} from "@components/form-controls/instructions";
import FormLabel from "@components/form-controls/label";
import config, { Edition } from "@config/freeform/freeform.config";
import type { Message } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import capitalize from "lodash/capitalize";
import type React from "react";
import { type PropsWithChildren, useEffect, useRef } from "react";

import { useRenderContext } from "./context/render.context";
import { FormErrorList } from "./error-list";
import { FormMessageList } from "./message-list";

let focusedReviewLocation: string;

export type ControlProps = {
  edition?: Edition;
  label?: string;
  handle?: string;
  required?: boolean;
  instructions?: string;
  translatable?: boolean;
  hasTranslation?: boolean;
  isEncrypted?: boolean;
  adminSensitive?: boolean;
  showReadOnlyBadge?: boolean;
  removeTranslation?: () => void;
  width?: number;
  disabled?: boolean;
  errors?: string[];
  messages?: Message[];
  preContent?: React.ReactNode;
  extraContent?: React.ReactNode;
  align?: "start" | "center" | "end";
  justify?: "start" | "center" | "end";
};

export const ControlBlock: React.FC<PropsWithChildren<ControlProps>> = ({
  edition,
  label,
  handle,
  required,
  instructions,
  translatable,
  hasTranslation,
  removeTranslation,
  width,
  disabled,
  children,
  errors,
  messages,
  isEncrypted,
  adminSensitive,
  showReadOnlyBadge,
  preContent,
  extraContent,
  align,
  justify,
}) => {
  const control = useRef<HTMLDivElement>(null);
  const { size, collapsibleInstructions } = useRenderContext();
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const location = window.location.href;
    const element = control.current;
    if (!element || !handle || params.get("ffFocus") !== handle) return;

    const frame = requestAnimationFrame(() => {
      if (
        !element.getClientRects().length ||
        focusedReviewLocation === location
      )
        return;

      const editor = element.querySelector<HTMLElement>(
        "[data-property-editor-trigger]",
      );
      const input = element.querySelector<HTMLElement>(
        'input:not([type="hidden"]):not([disabled]), textarea, select, iframe, [contenteditable="true"]',
      );
      focusedReviewLocation = location;
      element.dataset.ffReviewFocus = "";
      element.scrollIntoView({ block: "center" });
      if (editor) editor.click();
      else
        (input ?? element.querySelector("button"))?.focus({
          preventScroll: true,
        });
    });

    return () => {
      cancelAnimationFrame(frame);
      delete element.dataset.ffReviewFocus;
    };
  }, [handle]);
  const hasHelp =
    !!label &&
    !!handle &&
    !!instructions &&
    !!collapsibleInstructions?.includes(handle);
  const {
    editions: { isAtLeast },
  } = config;
  const upsell =
    edition !== Edition.Express && !isAtLeast(edition || Edition.Express);
  const formLabel = (
    <FormLabel
      label={label}
      handle={handle}
      required={required}
      translatable={translatable}
      hasTranslation={hasTranslation}
      isEncrypted={isEncrypted}
      adminSensitive={adminSensitive}
      showReadOnlyBadge={showReadOnlyBadge}
      removeTranslation={removeTranslation}
    />
  );

  return (
    <ControlWrapper
      ref={control}
      className={classes(
        !!errors && "errors",
        disabled && "disabled",
        size && `size-${size}`,
        upsell && "upsell",
        adminSensitive && "ff-admin-toggle",
      )}
      data-upsell={translate("Upgrade to {edition} to unlock this setting.", {
        edition: capitalize(edition),
      })}
      $width={width}
    >
      <LabelGroup>
        {preContent !== undefined && <ExtraContent>{preContent}</ExtraContent>}

        <LabelInstructionsWrapper>
          {hasHelp ? (
            <CollapsibleFieldHelp label={label} instructions={instructions}>
              {formLabel}
            </CollapsibleFieldHelp>
          ) : (
            <>
              {formLabel}
              <FormInstructions instructions={instructions} />
            </>
          )}
          {adminSensitive && (
            <FormMessageList
              className="ff-admin-toggle-messages"
              messages={messages}
            />
          )}
        </LabelInstructionsWrapper>

        {extraContent !== undefined && (
          <ExtraContent>{extraContent}</ExtraContent>
        )}
      </LabelGroup>

      <FormField
        className={classes(
          align && `align-${align}`,
          justify && `justify-${justify}`,
        )}
      >
        {children}
      </FormField>

      <FormErrorList errors={errors} />
      {!adminSensitive && <FormMessageList messages={messages} />}
    </ControlWrapper>
  );
};
