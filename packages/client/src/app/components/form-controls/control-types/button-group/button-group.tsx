import { ButtonGroup } from "@components/elements/button-group/button-group";
import { Control } from "@components/form-controls/control";
import type { ControlType } from "@components/form-controls/types";
import type { ButtonGroupProperty } from "@ff-client/types/properties";
import { builderOptionIcons } from "@ff-client/utils/builder-option-icons";
import type React from "react";
import { createElement } from "react";

const processingDisplayIcons: Record<string, string> = {
  button: "rectangle",
  overlay: "layer-group",
  both: "clone",
  none: "circle-minus",
};

const DateTimeIcon = ({ value }: { value: string }) => (
  <svg
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.75"
    strokeLinecap="round"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    {(builderOptionIcons[value] ?? builderOptionIcons.both).map(({ d }) => (
      <path key={d} d={d} />
    ))}
  </svg>
);

const BannerStyleIcon = ({ value }: { value: string }) => (
  <svg
    aria-hidden="true"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.6"
    strokeLinecap="round"
    strokeLinejoin="round"
  >
    {value === "bold" ? (
      <path
        fill="currentColor"
        fillRule="evenodd"
        stroke="none"
        d="M6 4h12a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3Zm1 5v2h10V9H7Zm0 4v2h7v-2H7Z"
      />
    ) : (
      <>
        <rect x="3" y="4" width="18" height="16" rx="3" strokeDasharray="2 2" />
        <path d="M7 10h10M7 14h7" />
      </>
    )}
  </svg>
);

const ButtonGroupField: React.FC<ControlType<ButtonGroupProperty>> = ({
  value,
  property,
  errors,
  context,
  updateValue,
}) => {
  const { options } = property;
  const dateTimeType = property.handle === "dateTimeType";
  let renderIcon: ((option: string) => React.ReactNode) | undefined;
  if (dateTimeType) {
    renderIcon = (option) => <DateTimeIcon value={option} />;
  } else if (property.handle === "bannerStyle") {
    renderIcon = (option) => <BannerStyleIcon value={option} />;
  } else if (property.handle === "processingDisplay") {
    renderIcon = (option) =>
      createElement("craft-icon", { name: processingDisplayIcons[option] });
  }

  return (
    <Control property={property} errors={errors} context={context}>
      <ButtonGroup
        label={property.label}
        flush
        value={value}
        options={options}
        stacked={dateTimeType}
        compact={
          property.handle === "submissionLimitPeriod" ? false : undefined
        }
        renderIcon={renderIcon}
        onClick={(value) => updateValue(value)}
      />
    </Control>
  );
};

export default ButtonGroupField;
