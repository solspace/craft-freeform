import { getTwigSource } from "@ff-client/utils/twig";
import isEqual from "lodash/isEqual";
import type {
  AttributeEntry,
  Attributes,
  EditableAttributeCollection,
} from "./attributes.types";

const twigAttributes = (entries: AttributeEntry[]): Attributes =>
  Object.fromEntries(
    entries.flatMap(([name, value]) => {
      const source = getTwigSource(value);
      return getTwigSource(name) || source ? [[name, source]] : [];
    }),
  );

export const attributeTwigChanges = (
  entries: AttributeEntry[],
  saved: Attributes = {},
) => {
  const before = twigAttributes(Object.entries(saved));
  const after = twigAttributes(entries);

  return {
    changed: !isEqual(before, after),
    cells: entries.map(([name, value]) => ({
      name: Boolean(getTwigSource(name)) && !Object.hasOwn(before, name),
      value: getTwigSource(value) !== getTwigSource(saved[name]),
    })),
  };
};

type ParsedAttribute = [string, string | undefined];

export const attributesToArray = (
  attributes: AttributeEntry[],
): ParsedAttribute[] => {
  const parsed: ParsedAttribute[] = [];

  attributes.forEach(([key, value]) => {
    key = null === key ? "" : key;
    value = null === value ? "" : value;

    if (!key && value) {
      key = value;
      value = "";
    }

    if (!key && !value) {
      return;
    }

    if (value === "") {
      parsed.push([String(key), undefined]);

      return;
    }

    if (Array.isArray(value)) {
      value = value.join(" ");
    }

    parsed.push([String(key), String(value)]);
  });

  return parsed;
};

export const attributesToString = (attributes: AttributeEntry[]): string => {
  return attributesToArray(attributes)
    .map(([key, value]) => `${key}${value !== undefined ? `="${value}"` : ""}`)
    .join(" ");
};

export const addAttribute = (
  category: string,
  attributes: EditableAttributeCollection,
  atIndex: number,
): EditableAttributeCollection => {
  const categoryAttributes = attributes?.[category] || [];

  return {
    ...attributes,
    [category]: [
      ...categoryAttributes.slice(0, atIndex + 1),
      ["", ""],
      ...categoryAttributes.slice(atIndex + 1),
    ],
  };
};

export const updateAttribute = (
  index: number,
  category: string,
  attribute: AttributeEntry,
  attributes: EditableAttributeCollection,
): EditableAttributeCollection => {
  const updated = {
    ...attributes,
    [category]: [...attributes[category]],
  };

  updated[category][index] = attribute;

  return updated;
};

export const deleteAttribute = (
  index: number,
  category: string,
  attributes: EditableAttributeCollection,
): EditableAttributeCollection => {
  return {
    ...attributes,
    [category]: [...attributes[category].filter((_, idx) => idx !== index)],
  };
};

export const cleanAttributes = (
  attributes: EditableAttributeCollection,
): EditableAttributeCollection => {
  const updated: EditableAttributeCollection = {};

  Object.entries(attributes).forEach(([category, attrs]) => {
    updated[category] = attrs.filter(([key, value]) => !!key || !!value);
  });

  return updated;
};
