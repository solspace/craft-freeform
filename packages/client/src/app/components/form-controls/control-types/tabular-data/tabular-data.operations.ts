import type {
  ColumnConfiguration,
  ColumnValue,
} from "@components/form-controls/control-types/tabular-data/tabular-data.types";
import update from "immutability-helper";

export const addRow = (
  rows: ColumnValue[],
  configuration: ColumnConfiguration[],
  atIndex: number,
): ColumnValue[] => [
  ...rows.slice(0, atIndex + 1),
  [...configuration.map(() => "")],
  ...rows.slice(atIndex + 1),
];

export const updateRow = (
  index: number,
  value: ColumnValue,
  rows: ColumnValue[],
): ColumnValue[] => {
  const updated = [...rows];
  updated[index] = value;

  return updated;
};

export const deleteRow = (
  index: number,
  rows: ColumnValue[],
): ColumnValue[] => {
  return rows.filter((_, columnIndex) => columnIndex !== index);
};

export const moveRow = (
  fromIndex: number,
  toIndex: number,
  rows: ColumnValue[],
): ColumnValue[] => {
  const prevRows = [...rows];

  return update(prevRows, {
    $splice: [
      [fromIndex, 1],
      [toIndex, 0, prevRows[fromIndex] as ColumnValue],
    ],
  });
};

export const cleanRows = (rows: ColumnValue[]): ColumnValue[] => {
  return rows.filter((row) => row.filter(Boolean).length !== 0);
};

export const appendSampleRows = (
  rows: ColumnValue[],
  samples: ColumnValue[],
): ColumnValue[] => {
  const normalize = (value: string) => value.trim().toLowerCase();
  const existing = new Set(rows.map(([prompt = ""]) => normalize(prompt)));
  const byPrompt = new Map(
    samples.map((sample) => [normalize(sample[0] ?? ""), sample]),
  );
  const updated = rows.map((row) => {
    const [prompt = "", answers = "", ...rest] = row;
    const sample = byPrompt.get(normalize(prompt));
    if (!sample?.[1]) return row;

    const sampleAnswers = sample[1].split(",").map((answer) => answer.trim());
    const numericAnswer = sampleAnswers[0] ?? "";
    const accepted = new Set(answers.split(",").map(normalize));
    if (!/^\d+$/.test(numericAnswer) || !accepted.has(numericAnswer))
      return row;

    const missing = sampleAnswers.filter(
      (answer) => answer && !accepted.has(normalize(answer)),
    );
    return missing.length
      ? [
          prompt,
          [answers.trimEnd().replace(/,+$/, ""), ...missing].join(", "),
          ...rest,
        ]
      : row;
  });
  const additions = samples.filter(
    ([prompt = ""]) => !existing.has(normalize(prompt)),
  );
  return additions.length || updated.some((row, index) => row !== rows[index])
    ? [...updated, ...additions]
    : rows;
};
