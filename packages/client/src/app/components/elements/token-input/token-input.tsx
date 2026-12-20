import type { OptionCollection } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { createElement, useMemo } from "react";

type Props = {
  value: string | string[];
  options?: OptionCollection;
  onChange?: (value: string[]) => void;
  allowCustom?: boolean;
  placeholder?: string;
};

const emptyOptions: OptionCollection = [];

function readValues(value: string | string[]): string[] {
  if (Array.isArray(value)) return value.map(String);
  if (!value?.trim()) return [];

  try {
    const decoded: unknown = JSON.parse(value);
    if (Array.isArray(decoded)) {
      return decoded.filter((item) => item !== null).map(String);
    }
  } catch {
    // Existing rules can store plain or comma-separated values.
  }

  return value.split(",").map((item) => item.trim());
}

function toComboboxOptions(
  options: OptionCollection,
): { value: string; label: string }[] {
  return options.flatMap((option) =>
    "value" in option
      ? option.value === ""
        ? []
        : [{ value: String(option.value), label: option.label }]
      : toComboboxOptions(option.children),
  );
}

export const TokenInput: React.FC<Props> = ({
  value,
  options = emptyOptions,
  onChange,
  allowCustom = false,
  placeholder,
}) => {
  const values = useMemo(() => readValues(value), [value]);
  const suggestions = useMemo(() => toComboboxOptions(options), [options]);

  return createElement("craft-combobox", {
    multiple: true,
    requireOptionMatch: !allowCustom,
    showAllOnEmpty: !allowCustom,
    label: translate("Value"),
    "label-sr-only": true,
    placeholder: placeholder ?? translate("Add values"),
    value: values,
    options: suggestions,
    onchange: (event: Event) => {
      const input = event.currentTarget as HTMLElement & { value: string[] };
      onChange?.(input.value);
    },
  });
};
