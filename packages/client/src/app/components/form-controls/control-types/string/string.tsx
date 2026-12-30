import { Control } from "@components/form-controls/control";
import { EnvironmentBadge } from "@components/form-controls/environment-badge";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import {
  TwigWarnings,
  twigContext,
} from "@components/form-controls/twig-warnings";
import type { ControlType } from "@components/form-controls/types";
import type { StringProperty } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import { useQuery } from "@tanstack/react-query";
import axios from "axios";
import type React from "react";
import { useEffect, useId, useRef } from "react";
import { Suggestions } from "./suggestions/suggestions";
import { InputWithSuggestionsFieldWrapper } from "./suggestions/suggestions.styles";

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
  const noticeId = useId();

  useEffect(() => {
    if (autoFocus) {
      ref.current?.focus({ preventScroll: true });
    }
  }, [autoFocus]);

  const isCode = property.flags?.includes("code");
  const twigReadOnly = property.flags?.includes("twig-readonly");
  const showReadOnlyBadge = property.flags?.includes("read-only-badge");
  const isReadonly =
    twigReadOnly ||
    property.flags?.includes("readonly") ||
    property.flags?.includes("as-readonly-in-instance");
  const isEnvSuggest = property.flags?.includes("env-suggest");
  const checkBasicTwig = (context as { checkBasicTwig?: boolean } | undefined)
    ?.checkBasicTwig;

  const { data } = useQuery({
    queryKey: ["autosuggest", "env"],
    queryFn: () => axios.get("/api/autosuggest/env").then((res) => res.data),
    enabled: isEnvSuggest,
    staleTime: Infinity,
    gcTime: Infinity,
  });

  return (
    <Control property={property} errors={errors} context={context}>
      <InputWithSuggestionsFieldWrapper
        className={isEnvSuggest ? "freeform-env-control" : undefined}
      >
        <input
          id={handle}
          ref={ref}
          type="text"
          autoComplete="off"
          data-1p-ignore
          readOnly={isReadonly}
          aria-describedby={twigReadOnly ? noticeId : undefined}
          className={classes(
            "text",
            "fullwidth",
            isCode && "code",
            isReadonly && "readonly",
            (twigReadOnly || showReadOnlyBadge) && "ff-twig-read-only-input",
          )}
          value={value ?? ""}
          placeholder={property.placeholder}
          onChange={(event) => updateValue(event.target.value)}
        />
        {isEnvSuggest && !twigReadOnly && !!data && (
          <Suggestions
            inputRef={ref}
            filter={value}
            suggestions={data}
            update={(value) => updateValue(value)}
          />
        )}
        {isEnvSuggest && <EnvironmentBadge />}
      </InputWithSuggestionsFieldWrapper>
      {twigReadOnly && <TwigReadOnly id={noticeId} />}
      {!twigReadOnly && !errors?.length && (
        <TwigWarnings
          source={value ?? ""}
          context={
            checkBasicTwig ? "sandbox" : twigContext(property.flags, context)
          }
        />
      )}
    </Control>
  );
};

export default StringInput;
