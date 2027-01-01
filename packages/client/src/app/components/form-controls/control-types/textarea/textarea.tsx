import { Control } from "@components/form-controls/control";
import {
  TwigWarningNotice,
  twigDiagnosticContext,
  twigWarningLines,
  useTwigWarnings,
} from "@components/form-controls/twig-warning";
import type { ControlType } from "@components/form-controls/types";
import type { TextareaProperty } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import { highlightTwigTextarea } from "@ff-client/utils/twig-textarea-highlight";
import React, { useEffect, useImperativeHandle, useRef } from "react";

import { TextArea } from "./textarea.styles";

const Textarea = React.forwardRef<
  HTMLTextAreaElement,
  ControlType<TextareaProperty>
>(
  (
    { value, property, errors, updateValue, autoFocus, focus, context },
    ref,
  ) => {
    const { handle, rows } = property;
    const innerRef = useRef<HTMLTextAreaElement>(null);
    const readOnly = property.flags?.includes("as-readonly-in-instance");
    const warnings = useTwigWarnings({
      source: value,
      context: readOnly
        ? undefined
        : twigDiagnosticContext(property.flags, context),
      field: handle,
    });

    useImperativeHandle(ref, () => innerRef.current as HTMLTextAreaElement);

    useEffect(() => {
      if (innerRef.current) {
        return highlightTwigTextarea(
          innerRef.current,
          twigWarningLines(warnings),
        );
      }
    }, [warnings]);

    useEffect(() => {
      if (focus) {
        innerRef.current?.focus();
      }
    }, [focus]);

    return (
      <Control property={property} errors={errors} context={context}>
        <TextArea
          id={handle}
          ref={innerRef}
          className={classes(
            "text",
            "fullwidth",
            property.flags?.includes("as-readonly-in-instance") && "read-only",
            property.flags?.includes("code") && "code",
          )}
          readOnly={readOnly}
          rows={rows}
          value={value ?? ""}
          placeholder={property.placeholder}
          autoFocus={autoFocus}
          onChange={(event) => updateValue(event.target.value)}
        />
        <TwigWarningNotice warnings={warnings} multiline />
      </Control>
    );
  },
);

Textarea.displayName = "Textarea";

export default Textarea;
