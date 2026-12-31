import config from "@config/freeform/freeform.config";
import translate from "@ff-client/utils/translations";
import axios from "axios";
import { createElement, useEffect, useState } from "react";

type Warning = { line: number | null; message: string };

export const twigDiagnosticContext = (
  flags: string[] | undefined,
  context: unknown,
): string | undefined => {
  const mode = flags
    ?.find((flag) => flag.startsWith("twig-diagnostics:"))
    ?.split(":")[1];
  const settings = context as
    | {
        allowAdvancedSaveRedirectTwig?: boolean;
        buttons?: { allowAdvancedSaveRedirectTwig?: boolean };
        allowAdvancedSlackTwig?: boolean;
        values?: {
          allowAdvancedSlackTwig?: boolean;
          allowAdvancedPostForwardingDestinations?: boolean;
        };
        properties?: {
          twig?: boolean;
          allowAdvancedPaymentTwig?: boolean;
          allowAdvancedUploadLocationTwig?: boolean;
        };
      }
    | undefined;

  if (
    (mode === "resume" &&
      config.metadata.freeform.advancedSaveRedirectTwigEnabled &&
      (settings?.allowAdvancedSaveRedirectTwig ||
        settings?.buttons?.allowAdvancedSaveRedirectTwig)) ||
    (mode === "sandbox" &&
      (settings?.allowAdvancedSlackTwig ||
        settings?.values?.allowAdvancedSlackTwig)) ||
    (mode === "forwarding" &&
      settings?.values?.allowAdvancedPostForwardingDestinations) ||
    (mode === "isolated" && !settings?.properties?.twig)
  ) {
    return;
  }

  if (mode === "payment") {
    return settings?.properties?.allowAdvancedPaymentTwig
      ? undefined
      : "sandbox";
  }
  if (mode === "upload") {
    return settings?.properties?.allowAdvancedUploadLocationTwig
      ? undefined
      : "upload";
  }

  return mode;
};

export const TwigWarning = ({
  source,
  context,
  field,
}: {
  source: unknown;
  context?: string;
  field: string;
}) => {
  const [result, setResult] = useState<{
    source: string;
    context: string;
    field: string;
    warning: Warning | null;
  }>();

  useEffect(() => {
    if (
      typeof source !== "string" ||
      !context ||
      !source.trim() ||
      (context !== "forwarding" && !/\{[{%#]/.test(source))
    ) {
      return;
    }

    const abort = new AbortController();
    const timer = window.setTimeout(() => {
      axios
        .post<{ warning: Warning | null }>(
          "/api/native/twig/inspect",
          { source, context, field },
          { signal: abort.signal },
        )
        .then(({ data }) => {
          if (!abort.signal.aborted) {
            setResult({ source, context, field, warning: data.warning });
          }
        })
        .catch(() => {
          // Advisory checks never interrupt editing.
        });
    }, 450);

    return () => {
      clearTimeout(timer);
      abort.abort();
    };
  }, [source, context, field]);

  const warning =
    result?.source === source &&
    result?.context === context &&
    result?.field === field
      ? result?.warning
      : null;
  return (
    <div aria-live="polite">
      {warning &&
        createElement(
          "craft-callout",
          { variant: "warning", appearance: "plain", inline: true },
          warning.line && warning.line > 1
            ? translate("Line {line}. {message}", {
                line: String(warning.line),
                message: warning.message,
              })
            : warning.message,
        )}
    </div>
  );
};
