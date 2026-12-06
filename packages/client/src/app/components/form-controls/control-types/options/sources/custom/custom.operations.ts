import { moveArrayItem } from "@ff-client/utils/arrays";

import type { CustomOptionsConfiguration, Option } from "../../options.types";

export const addOption = (
  value: CustomOptionsConfiguration,
  atIndex: number,
): CustomOptionsConfiguration => ({
  ...value,
  options: [
    ...value.options.slice(0, atIndex),
    { label: "", value: "" },
    ...value.options.slice(atIndex),
  ],
});

export const setOptions = (
  value: CustomOptionsConfiguration,
  options: Option[],
): CustomOptionsConfiguration => ({
  ...value,
  options,
});

export const updateOption = (
  index: number,
  option: Option,
  value: CustomOptionsConfiguration,
): CustomOptionsConfiguration => {
  const options = [...value.options];
  options[index] = option;

  return {
    ...value,
    options,
  };
};

export const deleteOption = (
  index: number,
  value: CustomOptionsConfiguration,
): CustomOptionsConfiguration => {
  const options = value.options.filter(
    (_, optionIndex) => optionIndex !== index,
  );

  return {
    ...value,
    options,
  };
};

export const updateChecked = (
  index: number,
  option: Option,
  value: CustomOptionsConfiguration,
): CustomOptionsConfiguration => {
  const options = value.options.map((option) => ({ ...option }));
  options[index] = option;

  return {
    ...value,
    options,
  };
};

export const cleanOptions = (
  value: CustomOptionsConfiguration,
): CustomOptionsConfiguration => {
  const options = value.options.filter(
    (option) => !!option.label || !!option.value,
  );
  return options.length === value.options.length
    ? value
    : { ...value, options };
};

export const toggleUseCustomValues = (
  value: CustomOptionsConfiguration,
  useCustomValues: boolean,
): CustomOptionsConfiguration => {
  if (useCustomValues) {
    return {
      ...value,
      useCustomValues,
    };
  }

  return {
    ...value,
    useCustomValues,
    options: value.options.map((option) => ({
      ...option,
      value: option.label,
    })),
  };
};

export const moveOption = (
  value: CustomOptionsConfiguration,
  fromIndex: number,
  toIndex: number,
): CustomOptionsConfiguration => ({
  ...value,
  options: moveArrayItem(value.options, fromIndex, toIndex),
});
