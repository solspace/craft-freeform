import { Control } from "@components/form-controls/control";
import {
  TwigWarning,
  twigDiagnosticContext,
} from "@components/form-controls/twig-warning";
import type { ControlType } from "@components/form-controls/types";
import type { StringProperty } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import type React from "react";
import { useEffect, useRef, useState } from "react";
import { EnvSuggestInput } from "./env-suggest";

const StringInput: React.FC<ControlType<StringProperty>> = ({
  value,
  property,
  errors,
  updateValue,
  autoFocus,
  context,
}) => {
  const { handle } = property;
  const ref = useRef<HTMLInputElement>(null);
  const [dismissedErrors, setDismissedErrors] = useState<string[]>();
  const diagnosticContext = twigDiagnosticContext(property.flags, context);
  const checkPlaceholderTwig = handle === "placeholder" && !!diagnosticContext;
  const visibleErrors =
    checkPlaceholderTwig && errors === dismissedErrors ? undefined : errors;

  useEffect(() => {
    if (autoFocus) {
      ref.current?.focus({ preventScroll: true });
    }
  }, [autoFocus]);

  const isCode = property.flags?.includes("code");
  const isReadonly =
    property.flags?.includes("readonly") ||
    property.flags?.includes("as-readonly-in-instance");
  const isEnvSuggest = property.flags?.includes("env-suggest");

  return (
    <Control property={property} errors={visibleErrors} context={context}>
      {isEnvSuggest ? (
        <EnvSuggestInput
          value={value}
          property={property}
          updateValue={updateValue}
          errors={errors}
          autoFocus={autoFocus}
        />
      ) : (
        <input
          id={handle}
          ref={ref}
          type="text"
          autoComplete="off"
          aria-invalid={visibleErrors?.length ? true : undefined}
          data-1p-ignore
          readOnly={isReadonly}
          className={classes(
            "text",
            "fullwidth",
            isCode && "code",
            isReadonly && "readonly",
          )}
          value={value ?? ""}
          placeholder={property.placeholder}
          onChange={(event) => {
            if (checkPlaceholderTwig && errors?.length)
              setDismissedErrors(errors);
            updateValue(event.target.value);
          }}
        />
      )}
      {diagnosticContext &&
        !(checkPlaceholderTwig && visibleErrors?.length) && (
          <TwigWarning
            source={value}
            context={diagnosticContext}
            field={property.handle}
          />
        )}
    </Control>
  );
};

export default StringInput;
