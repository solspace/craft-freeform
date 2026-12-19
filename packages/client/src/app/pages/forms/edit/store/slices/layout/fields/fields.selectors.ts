import type { RootState } from "@editor/store";
import { createSelector } from "@reduxjs/toolkit";
import type { Field } from ".";

const emptyRow: Field[] = [];

const byRow = createSelector(
  (state: RootState) => state.layout.fields,
  (fields) => {
    const rows = new Map<string | undefined, Field[]>();
    for (const field of fields) {
      const row = rows.get(field.rowUid);
      if (row) {
        row.push(field);
      } else {
        rows.set(field.rowUid, [field]);
      }
    }
    for (const row of rows.values()) {
      row.sort((a, b) => (a.order ?? 0) - (b.order ?? 0));
    }
    return rows;
  },
);

export const fieldSelectors = {
  all: createSelector(
    (state: RootState) => state.layout.fields,
    (fields) => fields,
  ),

  count: createSelector(
    (state: RootState) => state.layout.fields,
    (fields) => fields.length,
  ),

  one: (uid: string) =>
    createSelector(
      (state: RootState) => state.layout.fields,
      (fields) => fields.find((field) => field.uid === uid),
    ),

  hasErrors: createSelector(
    (state: RootState) => state.layout.fields,
    (fields) => fields.some((field) => field.errors !== undefined),
  ),

  inRow: (state: RootState, rowUid: string) =>
    byRow(state).get(rowUid) ?? emptyRow,
} as const;
