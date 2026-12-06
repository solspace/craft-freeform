import type { ColumnDescription } from "@components/form-controls/control-types/table/table.types";
import { moveArrayItem } from "@ff-client/utils/arrays";

export const addColumn = (
  columns: ColumnDescription[],
  atIndex: number,
): ColumnDescription[] => [
  ...columns.slice(0, atIndex + 1),
  { label: "", type: "text", value: "" },
  ...columns.slice(atIndex + 1),
];

export const updateColumn = (
  index: number,
  column: ColumnDescription,
  columns: ColumnDescription[],
): ColumnDescription[] => {
  const updated = [...columns];
  updated[index] = column;

  return updated;
};

export const deleteColumn = (
  index: number,
  columns: ColumnDescription[],
): ColumnDescription[] => {
  return columns.filter((_, columnIndex) => columnIndex !== index);
};

export const moveColumn = (
  fromIndex: number,
  toIndex: number,
  columns: ColumnDescription[],
): ColumnDescription[] => moveArrayItem(columns, fromIndex, toIndex);

export const cleanColumns = (
  columns: ColumnDescription[],
): ColumnDescription[] => {
  const cleaned = columns.filter((column) => !!column.label || !!column.value);
  return cleaned.length === columns.length ? columns : cleaned;
};
