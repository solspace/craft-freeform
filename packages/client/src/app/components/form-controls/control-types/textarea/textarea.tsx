import { Control } from "@components/form-controls/control";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import {
  TwigWarnings,
  twigContext,
} from "@components/form-controls/twig-warnings";
import type { ControlType } from "@components/form-controls/types";
import type { TextareaProperty } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import React, { useEffect, useId, useImperativeHandle, useRef } from "react";

import { TextArea } from "./textarea.styles";

const Textarea = React.forwardRef<
  HTMLTextAreaElement,
  ControlType<TextareaProperty>
>(
  (
    { value, property, errors, updateValue, autoFocus, focus, context },
    ref,
  ) => {
    const { handle, rows, readOnlyMessage } = property;
    const readOnly = property.flags?.includes("as-readonly-in-instance");
    const noticeId = useId();
    const showNotice = readOnly && !!readOnlyMessage;
    const innerRef = useRef<HTMLTextAreaElement>(null);

    useImperativeHandle(ref, () => innerRef.current as HTMLTextAreaElement);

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
            readOnly && "read-only",
            showNotice && "ff-twig-read-only-input",
            property.flags?.includes("code") && "code",
          )}
          readOnly={readOnly}
          aria-describedby={showNotice ? noticeId : undefined}
          rows={rows}
          value={value ?? ""}
          placeholder={property.placeholder}
          autoFocus={autoFocus}
          onChange={(event) => updateValue(event.target.value)}
        />
        {showNotice && <TwigReadOnly id={noticeId} message={readOnlyMessage} />}
        <TwigWarnings
          source={value ?? ""}
          context={twigContext(property.flags, context)}
        />
      </Control>
    );
  },
);

Textarea.displayName = "Textarea";

export default Textarea;
