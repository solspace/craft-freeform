import { describe, expect, it } from "vitest";
import { appendSampleRows } from "./tabular-data.operations";

describe("sample rows", () => {
  it("appends the sample prompts after custom rows", () => {
    const custom = [["A custom question?", "custom answer"]];
    const samples = [
      ["How many sides does a triangle have?", "3, three"],
      ["How many minutes are in an hour?", "60, sixty"],
    ];
    expect(appendSampleRows(custom, samples)).toEqual([...custom, ...samples]);
  });

  it("adds missing words to matching numeric answers without adding a row", () => {
    const prompt = "  How many days are in a WEEK?  ";
    const samples = [
      ["How many days are in a week?", "7, seven, sieben, sept, sette, zeven"],
    ];
    const first = appendSampleRows([[prompt, "7"]], samples);
    expect(first).toEqual([[prompt, "7, seven, sieben, sept, sette, zeven"]]);
    expect(appendSampleRows(first, samples)).toBe(first);
    expect(appendSampleRows([[prompt, "7, SEVEN"]], samples)).toEqual([
      [prompt, "7, SEVEN, sieben, sept, sette, zeven"],
    ]);
  });

  it("keeps custom answers when the sample's numeric answer is absent", () => {
    const existing = [["How many days are in a week?", "seven days"]];
    const samples = [["How many days are in a week?", "7, seven"]];
    expect(appendSampleRows(existing, samples)).toBe(existing);
  });
});
