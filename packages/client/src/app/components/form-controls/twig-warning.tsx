import config from "@config/freeform/freeform.config";
import translate from "@ff-client/utils/translations";
import axios from "axios";
import { createElement, useEffect, useState } from "react";

export type TwigFinding = { line: number | null; message: string };
type Source = { source: unknown; context?: string; field: string };
const noWarnings: readonly TwigFinding[] = [];

export const twigWarningLines = (
  warnings: readonly TwigFinding[],
): Set<number> =>
  new Set(warnings.flatMap(({ line }) => (line && line > 0 ? [line] : [])));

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

export const useTwigWarnings = ({
  source,
  context,
  field,
}: Source): readonly TwigFinding[] => {
  const [result, setResult] = useState<{
    source: string;
    context: string;
    field: string;
    warnings: TwigFinding[];
  }>();

  useEffect(() => {
    if (
      typeof source !== "string" ||
      !context ||
      !source.trim() ||
      (context !== "forwarding" &&
        !(context === "resume" && source.includes("{")) &&
        !(
          context === "form-notification" && /(?:^|[\s,;])\$\w+/.test(source)
        ) &&
        !/\{[{%#]/.test(source))
    ) {
      return;
    }

    const abort = new AbortController();
    const timer = window.setTimeout(() => {
      axios
        .post<{ warnings?: TwigFinding[]; warning: TwigFinding | null }>(
          "/api/native/twig/inspect",
          { source, context, field },
          { signal: abort.signal },
        )
        .then(({ data }) => {
          if (!abort.signal.aborted) {
            const warnings =
              data.warnings ?? (data.warning ? [data.warning] : []);
            setResult({ source, context, field, warnings });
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

  return result?.source === source &&
    result?.context === context &&
    result?.field === field
    ? (result?.warnings ?? noWarnings)
    : noWarnings;
};

export const TwigWarningNotice = ({
  warnings,
  multiline = false,
}: {
  warnings: readonly TwigFinding[];
  multiline?: boolean;
}) => {
  const messages = new Set(
    warnings.map(({ line, message }) =>
      multiline && line
        ? translate("Line {line}: {message}", { line: String(line), message })
        : message,
    ),
  );

  return (
    <div className="ff-client-twig-warning" aria-live="polite">
      {Array.from(messages, (message) =>
        createElement(
          "craft-callout",
          {
            key: message,
            variant: "warning",
            appearance: "plain",
            icon: "triangle-exclamation",
            inline: true,
          },
          ...message
            .split(/`([^`]+)`/)
            .map((part, index) =>
              index % 2 === 0 ? part : createElement("code", null, part),
            ),
        ),
      )}
    </div>
  );
};

export const TwigWarning = (source: Source) => {
  const warnings = useTwigWarnings(source);
  return <TwigWarningNotice warnings={warnings} />;
};
