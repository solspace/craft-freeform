import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import type { Property } from "@ff-client/types/properties";
import type React from "react";
import type { PropsWithChildren } from "react";

import { ControlBlock } from "./control.block";

type Props = {
  property?: Property;
  label?: string;
  handle?: string;
  required?: boolean;
  instructions?: string;
  width?: number;
  disabled?: boolean;
  errors?: string[];
  context?: unknown;
  preContent?: React.ReactNode;
  extraContent?: React.ReactNode;
  align?: "start" | "center" | "end";
  justify?: "start" | "center" | "end";
};

export const Control: React.FC<PropsWithChildren<Props>> = ({
  children,
  property,
  label,
  handle,
  required,
  instructions,
  width,
  disabled,
  errors,
  context,
  preContent,
  extraContent,
  align,
  justify,
}) => {
  const { hasTranslation, removeTranslation, isTranslationsEnabled } =
    // biome-ignore lint/suspicious/noExplicitAny: Context is unknown, and useTranslations expects a specific type. This is a temporary solution until we can properly type the context.
    useTranslations(context as any);

  const { edition, translatable, messages } = property || {};
  const resolvedHandle = property?.handle || handle;
  const canRemoveTranslation =
    resolvedHandle && !property?.flags?.includes("twig-lock-translation");

  return (
    <ControlBlock
      edition={edition}
      label={property?.label || label}
      handle={resolvedHandle}
      required={property?.required || required}
      instructions={property?.instructions || instructions}
      width={property?.width || width}
      disabled={property?.disabled || disabled}
      errors={errors}
      messages={messages}
      translatable={isTranslationsEnabled && translatable}
      hasTranslation={resolvedHandle ? hasTranslation(resolvedHandle) : false}
      isEncrypted={property?.flags?.includes("encrypted")}
      adminSensitive={property?.flags?.includes("admin-sensitive")}
      showReadOnlyBadge={property?.flags?.includes("read-only-badge")}
      removeTranslation={
        canRemoveTranslation
          ? () => removeTranslation(resolvedHandle)
          : undefined
      }
      preContent={preContent}
      extraContent={extraContent}
      align={align}
      justify={justify}
    >
      {children}
    </ControlBlock>
  );
};
