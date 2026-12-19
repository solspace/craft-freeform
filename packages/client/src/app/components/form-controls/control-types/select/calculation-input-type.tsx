import { ButtonGroup } from "@components/elements/button-group/button-group";
import { builderOptionIcons } from "@ff-client/utils/builder-option-icons";
import translate from "@ff-client/utils/translations";
import type { Choice } from "./choice-buttons";

export function CalculationInputType({
  label,
  value,
  options,
  disabled,
  onChange,
}: {
  label: string;
  value: unknown;
  options: Choice[];
  disabled?: boolean;
  onChange: (value: string) => void;
}) {
  return (
    <ButtonGroup
      label={label}
      value={typeof value === "string" ? value : ""}
      disabled={disabled}
      stacked
      options={options.map((option) => ({
        ...option,
        label:
          option.value === "regularTextInput"
            ? translate("Text input")
            : option.label,
      }))}
      renderIcon={(value) => (
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.75"
          strokeLinecap="round"
          strokeLinejoin="round"
        >
          {builderOptionIcons[value]?.map(({ d }) => (
            <path key={d} d={d} />
          ))}
        </svg>
      )}
      onClick={onChange}
    />
  );
}
