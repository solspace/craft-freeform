import { SvgTag } from "@ff-client/utils/svg";
import type { ComponentPropsWithoutRef } from "react";
import styled from "styled-components";

const paths = {
  branch:
    "M6 7v10m0-2c0-6 12-1 12-8M8 5a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm12 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0zM8 19a2 2 0 1 1-4 0 2 2 0 0 1 4 0z",
  check: "m4.5 12 5 5L19.5 7",
  chevronDown: "m6 9 6 6 6-6",
  circleCheck: "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zM8 12l3 3 5-6",
  circleWarning: "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zM12 7v6m0 3v.1",
  clipboard:
    "M8.5 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1.5m-5-2.5h3a2 2 0 0 1 0 4h-3a2 2 0 0 1 0-4ZM8 11h8m-8 4h8",
  clipboardCheck:
    "M8.5 5H6.5a2.5 2.5 0 0 0-2.5 2.5v11.25a2.5 2.5 0 0 0 2.5 2.5h11a2.5 2.5 0 0 0 2.5-2.5V7.5A2.5 2.5 0 0 0 17.5 5h-2M10.5 2.75h3a2 2 0 0 1 0 4h-3a2 2 0 0 1 0-4ZM7.25 11.75l1.5 1.5 2.75-3m2.5 1.5h2.75M9.3 16.75h.1m4.6 0h2.75",
  clock: "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zM12 7v5l3 2",
  close: "m6 6 12 12M18 6 6 18",
  code: "m8 7-5 5 5 5m8-10 5 5-5 5m-3-13-2 16",
  copy: "m6.562 1.252c-.421.006-.675.03-.88.134-.234.12-.426.311-.546.547-.104.205-.128.458-.134.879m7.186-1.56c.421.006.675.03.88.134.234.12.426.311.546.547.104.205.129.458.134.879m0 5.626c-.005.421-.03.675-.134.88-.12.234-.312.426-.546.546-.205.104-.459.129-.88.134m1.562-4.998v1.25m-5-5h1.25m-6.75 12.5h4.75c.7 0 1.05 0 1.318-.136.234-.12.426-.312.546-.546.136-.268.136-.618.136-1.318v-4.75c0-.7 0-1.05-.136-1.318-.12-.234-.312-.426-.546-.546-.268-.136-.618-.136-1.318-.136h-4.75c-.7 0-1.05 0-1.317.136-.236.12-.427.312-.547.546-.136.268-.136.618-.136 1.318v4.75c0 .7 0 1.05.136 1.318.12.234.311.426.547.546.267.136.617.136 1.317.136z",
  envelope:
    "M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM3 7.5l7.6 5.7a2.3 2.3 0 0 0 2.8 0L21 7.5",
  external:
    "M13.5 3.5h7v7m0-7L11 13m7.5 0v5.5a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2v-11a2 2 0 0 1 2-2H11",
  file: "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4",
  fileCheck:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M8.5 14.5l2.5 2.5 4.5-5",
  fileCode:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M10 11.25 7.5 14 10 16.75m4-5.5 2.5 2.75-2.5 2.75",
  fileDashed:
    "M5 5a2 2 0 0 1 2-2h7l5 5v4m-5-9v4a1 1 0 0 0 1 1h4M5 8v2m0 3v2m0 3v1a2 2 0 0 0 2 2h1m3 0h2m3 0h1a2 2 0 0 0 2-2v-1m0-3h0",
  fileDoc:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M8 11h8m-8 3h8m-8 3h5",
  fileHeart:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M12 17c-8-4-3-8 0-5 3-3 8 1 0 5z",
  fileImage:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M7.5 17.5h9l-3.2-4.4-2.2 2.5-1.25-1.45ZM9.5 11h.2",
  filePdf:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M11.5 9.5c-1.6-.3-.6 3.8 1.7 6 1.5 1.5 3.3 1.8 3.45.8.2-1.3-4.4-1.6-7.9.55-2.45 1.5-.85 2.4.65 1.1 1.7-1.4 3.35-8.2 2.1-8.45Z",
  fileSheet:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M8 11h8v7H8zm4 0v7m-4-3.5h8",
  fileSlides:
    "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4M8 11h8v5H8zm4 5v2",
  folder:
    "M4.5 5.5h4.8c.5 0 .9.2 1.2.5l1.2 1.2c.3.3.7.5 1.2.5h6.6a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2Z",
  folderBookmark:
    "M4.5 5.5h4.8c.5 0 .9.2 1.2.5l1.2 1.2c.3.3.7.5 1.2.5h6.6a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2ZM14 8v8l2-2 2 2V8",
  gear: "M10 2.75h4l.8 2.65 2 .95 2.65-.8 2 3.45-1.9 2.05v1.9l1.9 2.05-2 3.45-2.65-.8-2 .95-.8 2.65h-4l-.8-2.65-2-.95-2.65.8-2-3.45 1.9-2.05v-1.9l-1.9-2.05 2-3.45 2.65.8 2-.95zM15.2 12a3.2 3.2 0 1 1-6.4 0 3.2 3.2 0 0 1 6.4 0Z",
  gearCode: "m9.5 9-3 3 3 3m5-6 3 3-3 3m-1.35-7.1-2.3 8.2",
  globe:
    "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zM9 3.5l-1 3.7 2.3 2.3-.8 2.4 3.8 1.2 1.2 3.4-1.5 4.3m3.8-15.7-1.5 3.1 1.8 2.7 3.8 1",
  inbox:
    "M6.5 5h11c.9 0 1.6.5 1.9 1.3l2.1 6.2V17a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2v-4.5l2.1-6.2C4.9 5.5 5.6 5 6.5 5ZM2.5 13h5.1l1.7 2h5.4l1.7-2h5.1",
  inboxIn: "M6 9 3 14v5h18v-5l-3-5M3 14h5l2 2h4l2-2h5M12 3v9m-3-3 3 3 3-3",
  info: "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0zM12 8h.1M10.75 11H12v5.25m-1.7 0h3.4",
  input:
    "M3.25 6.5h17.5a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H3.25a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Zm1 8 2-4.8 2 4.8m-3.2-1.7h2.4m3.3 1.7V9.7h1.8a1.2 1.2 0 0 1 0 2.4h-1.8m1.8 0h.35a1.2 1.2 0 0 1 0 2.4h-2.15",
  list: "M8 6h12M8 12h12M8 18h12M4 6h.1M4 12h.1M4 18h.1",
  listCheck:
    "M3 6l1.5 1.5 3-3M3 12l1.5 1.5 3-3M3 18l1.5 1.5 3-3M11 6h10m-10 6h10m-10 6h10",
  pencil: "m4 16-1 5 5-1L21 7l-4-4zM14 6l4 4",
  plug: "M8 2.75v5m8-5v5M5 7.75h14m-1 0v3.5a6 6 0 0 1-12 0v-3.5M12 17.25v4",
  plus: "M12 4v16M4 12h16",
  rotate: "M20 8a8 8 0 0 0-14-2L3 9m0-5v5h5m-4 7a8 8 0 0 0 14 2l3-3m0 5v-5h-5",
  shield:
    "M11.3 2.85a2 2 0 0 1 1.4 0l6.35 2.5A1.5 1.5 0 0 1 20 6.75V11c0 4.6-2.75 8-7.3 10.1a1.7 1.7 0 0 1-1.4 0C6.75 19 4 15.6 4 11V6.75a1.5 1.5 0 0 1 .95-1.4Z",
  starWarning: "m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1zM12 8v4m0 3v.1",
  triangleWarning:
    "M10.3 4.2a2 2 0 0 1 3.4 0l7.8 13.5a2 2 0 0 1-1.7 3H4.2a2 2 0 0 1-1.7-3l7.8-13.5ZM12 9v4m0 4h.01",
  userShield:
    "M12 9a3 3 0 1 1-6 0 3 3 0 0 1 6 0zm-9 11v-2a4 4 0 0 1 4-4h4m6-3 4 2v3c0 2-2 4-4 5-2-1-4-3-4-5v-3z",
};

export type IconName = keyof typeof paths;

// Match the widths of the previous glyphs in text, buttons, and flex layouts.
const widths: Partial<Record<IconName, number>> = {
  branch: 0.875,
  check: 0.875,
  clipboard: 0.75,
  clipboardCheck: 0.75,
  close: 0.75,
  code: 1.25,
  copy: 0.875,
  file: 0.75,
  fileCheck: 0.75,
  fileCode: 0.75,
  fileDashed: 0.75,
  fileHeart: 0.75,
  fileImage: 0.75,
  fileSheet: 0.75,
  input: 1.25,
  plug: 0.75,
  plus: 0.875,
  starWarning: 1.125,
  userShield: 1.25,
};

// Fit the artwork within its existing slot without resizing the control.
const viewBoxes: Partial<Record<IconName, string>> = {
  check: "3.5 4 17 16",
  close: "5 5 14 14",
  code: "2 3 20 18",
  copy: "0 0 15 15",
  plug: "3 1 18 22",
  plus: "3 3 18 18",
};

type Props = ComponentPropsWithoutRef<"i"> & { name: IconName };

const IconFrame = styled.i`
  display: inline-block;
  font-style: normal;
  line-height: 1;

  vertical-align: -0.125em;

  > svg {
    vertical-align: top;
  }
`;

export const InlineIcon = ({ name, ...props }: Props) => (
  <IconFrame {...props}>
    <SvgTag
      width={`${widths[name] ?? 1}em`}
      height="1em"
      viewBox={viewBoxes[name] ?? "0 0 24 24"}
      fill="none"
      stroke="currentColor"
      strokeWidth={name === "copy" ? 1.25 : 1.5}
      strokeLinecap="round"
      strokeLinejoin="round"
      focusable="false"
      data-freeform-icon={name}
    >
      <path d={paths[name]} />
    </SvgTag>
  </IconFrame>
);
