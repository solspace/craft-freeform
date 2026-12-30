import config from "@config/freeform/freeform.config";
import { useCodeblockText } from "@ff-client/hooks/use-codeblock-text";
import { useEffect, useState } from "react";

export type TwigWarning = { line: number; message: string };

declare global {
  interface Window {
    FreeformTwigDiagnostics?: {
      inspect: (source: string, context: string) => Promise<TwigWarning[]>;
    };
  }
}

export const twigContext = (
  flags?: string[],
  context?: unknown,
): string | undefined => {
  const mode = flags
    ?.find((flag) => flag.startsWith("twig-diagnostics:"))
    ?.split(":")[1];
  const settings = context as
    | {
        allowAdvancedReturnUrlTwig?: boolean;
        allowAdvancedSaveRedirectTwig?: boolean;
        allowLegacyFieldAttributeTwig?: boolean;
        allowLegacyHtmlBlockTwig?: boolean;
        properties?: {
          allowAdvancedUploadLocationTwig?: boolean;
          allowAdvancedPaymentTwig?: boolean;
          twig?: boolean;
        };
        values?: {
          allowAdvancedSlackTwig?: boolean;
          allowAdvancedPostForwardingDestinations?: boolean;
        };
      }
    | undefined;
  const global = config.metadata.freeform;

  if (
    mode === "resume" &&
    settings?.allowAdvancedSaveRedirectTwig &&
    global?.advancedSaveRedirectTwigEnabled
  )
    return;
  if (
    mode === "sandbox" &&
    (settings?.allowAdvancedReturnUrlTwig ||
      settings?.values?.allowAdvancedSlackTwig)
  )
    return;
  if (
    mode === "upload" &&
    settings?.properties?.allowAdvancedUploadLocationTwig
  )
    return;
  if (mode === "isolated") {
    if (!settings?.properties?.twig || !global?.htmlBlockTwigEnabled) return;
    if (!settings.allowLegacyHtmlBlockTwig) return "sandbox";
    return global.advancedHtmlBlockTwigEnabled ? undefined : "isolated";
  }

  if (mode === "payment") {
    return settings?.properties?.allowAdvancedPaymentTwig
      ? undefined
      : "sandbox";
  }

  if (mode === "field-attribute") {
    return settings?.allowLegacyFieldAttributeTwig ? "isolated" : "sandbox";
  }

  if (
    mode === "post-forwarding" &&
    settings?.values?.allowAdvancedPostForwardingDestinations
  )
    return;

  return mode;
};

export const useTwigWarnings = (
  source: string | null = "",
  context?: string,
): TwigWarning[] => {
  const [result, setResult] = useState<{
    source: string;
    context: string;
    warnings: TwigWarning[];
  }>();

  useEffect(() => {
    const diagnostics = window.FreeformTwigDiagnostics;
    const hasNotificationTokens =
      context?.startsWith("notification:") &&
      source?.includes("data-freeform-token");
    if (
      !context ||
      !source ||
      (context !== "post-forwarding" &&
        !source.includes("{") &&
        !hasNotificationTokens) ||
      !diagnostics
    )
      return;

    let active = true;
    const timer = window.setTimeout(() => {
      diagnostics
        .inspect(source, context)
        .then((warnings) => {
          if (active) setResult({ source, context, warnings });
        })
        .catch(() => {
          // Diagnostics are advisory and do not interrupt editing.
        });
    }, 450);

    return () => {
      active = false;
      clearTimeout(timer);
    };
  }, [context, source]);

  return result?.source === source && result.context === context
    ? result.warnings
    : [];
};

const TwigWarningMessage = ({ message }: { message: string }) => {
  const content = useCodeblockText(message);
  return (
    <p>
      <span>{content}</span>
    </p>
  );
};

export const TwigWarningMessages = ({
  warnings,
}: {
  warnings: TwigWarning[];
}) => (
  <div className="ff-twig-warning" aria-live="polite">
    {warnings.map(({ line, message }) => (
      <TwigWarningMessage key={line} message={message} />
    ))}
  </div>
);

export const TwigWarnings = ({
  source,
  context,
}: {
  source?: string;
  context?: string;
}) => {
  const warnings = useTwigWarnings(source, context);
  return context ? <TwigWarningMessages warnings={warnings} /> : null;
};
