import { type SVGPropsWithTitle, SvgTag } from "@ff-client/utils/svg";

const file =
  "M14 2.75H6.75a2 2 0 0 0-2 2v14.5a2 2 0 0 0 2 2h10.5a2 2 0 0 0 2-2V8.25a2 2 0 0 0-.59-1.41l-3.25-3.5A2 2 0 0 0 14 2.75ZM14 3v4a1 1 0 0 0 1 1h4";
const clipboard =
  "M8.5 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-1.5m-5-2.5h3a2 2 0 0 1 0 4h-3a2 2 0 0 1 0-4Z";
const folder =
  "M4.5 5.5h4.8c.5 0 .9.2 1.2.5l1.2 1.2c.3.3.7.5 1.2.5h6.6a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2Z";
const inbox =
  "M6.5 5h11c.9 0 1.6.5 1.9 1.3l2.1 6.2V17a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2v-4.5l2.1-6.2C4.9 5.5 5.6 5 6.5 5ZM2.5 13h5.1l1.7 2h5.4l1.7-2h5.1";
const gear =
  "M10 2.75h4l.8 2.65 2 .95 2.65-.8 2 3.45-1.9 2.05v1.9l1.9 2.05-2 3.45-2.65-.8-2 .95-.8 2.65h-4l-.8-2.65-2-.95-2.65.8-2-3.45 1.9-2.05v-1.9l-1.9-2.05 2-3.45 2.65.8 2-.95zM15.2 12a3.2 3.2 0 1 1-6.4 0 3.2 3.2 0 0 1 6.4 0Z";
const shield =
  "M11.3 2.85a2 2 0 0 1 1.4 0l6.35 2.5A1.5 1.5 0 0 1 20 6.75V11c0 4.6-2.75 8-7.3 10.1a1.7 1.7 0 0 1-1.4 0C6.75 19 4 15.6 4 11V6.75a1.5 1.5 0 0 1 .95-1.4Z";
const circle = "M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z";
const gearOutline =
  "M10 2.75h4l.8 2.65 2 .95 2.65-.8 2 3.45-1.9 2.05v1.9l1.9 2.05-2 3.45-2.65-.8-2 .95-.8 2.65h-4l-.8-2.65-2-.95-2.65.8-2-3.45 1.9-2.05v-1.9l-1.9-2.05 2-3.45 2.65.8 2-.95z";

const paths = {
  arrowRight: "M3 12h17m-6-6 6 6-6 6",
  braces:
    "M9 4H8a2 2 0 0 0-2 2v3a3 3 0 0 1-3 3 3 3 0 0 1 3 3v3a2 2 0 0 0 2 2h1m6-16h1a2 2 0 0 1 2 2v3a3 3 0 0 0 3 3 3 3 0 0 0-3 3v3a2 2 0 0 1-2 2h-1",
  check: "m4.5 12 5 5L19.5 7",
  chevronDown: "m6 9 6 6 6-6",
  chevronLeft: "m15 5-7 7 7 7",
  chevronRight: "m9 5 7 7-7 7",
  circleCheck: `${circle}M8 12l3 3 5-6`,
  circleWarning: `${circle}M12 7v6m0 3v.1`,
  circleClose: `${circle}M9 9l6 6m0-6-6 6`,
  clock: `${circle}M12 7v5l3 2`,
  clipboard: `${clipboard}M8 11h8m-8 4h8`,
  clipboardCheck:
    "M9.25 5.25a2.75 2.75 0 1 1 5.5 0H17a2.5 2.5 0 0 1 2.5 2.5v12.5a2.5 2.5 0 0 1-2.5 2.5H7a2.5 2.5 0 0 1-2.5-2.5V7.75A2.5 2.5 0 0 1 7 5.25Zm2.75-.85a.85.85 0 1 0 0 1.7.85.85 0 1 0 0-1.7Zm-4.1 7.75a.85.85 0 0 0-1.2 1.2l1.65 1.65a.85.85 0 0 0 1.24-.04l3.25-3.9a.85.85 0 1 0-1.3-1.1l-2.65 3.17Zm6.6.35h2a.8.8 0 1 0 0-1.6h-2a.8.8 0 1 0 0 1.6Zm-6.2 4.7a1.15 1.15 0 1 0 0 2.3 1.15 1.15 0 1 0 0-2.3Zm3.7.35a.8.8 0 1 0 0 1.6h4.5a.8.8 0 1 0 0-1.6Z",
  close: "m6 6 12 12M18 6 6 18",
  code: "m8 7-5 5 5 5m8-10 5 5-5 5m-3-13-2 16",
  branch:
    "M6 7v10m0-2c0-6 12-1 12-8M8 5a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm12 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0zM8 19a2 2 0 1 1-4 0 2 2 0 0 1 4 0z",
  copy: "M9.5 7h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-8a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2ZM15.5 3h-9a2 2 0 0 0-2 2v10",
  envelope:
    "M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM3 7.5l7.6 5.7a2.3 2.3 0 0 0 2.8 0L21 7.5",
  external:
    "M13.5 3.5h7v7m0-7L11 13m7.5 0v5.5a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2v-11a2 2 0 0 1 2-2H11",
  edit: "M12 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-6M10 14l1-3 7-7a1.4 1.4 0 0 1 2 2l-7 7-3 1Z",
  file,
  fileLines: `${file}M8.5 12h7m-7 4h5`,
  fileCheck: `${file}M8.5 14.5l2.5 2.5 4.5-5`,
  fileCode: `${file}M10 11.25 7.5 14 10 16.75m4-5.5 2.5 2.75-2.5 2.75`,
  fileDashed:
    "M5 5a2 2 0 0 1 2-2h7l5 5v4m-5-9v4a1 1 0 0 0 1 1h4M5 8v2m0 3v2m0 3v1a2 2 0 0 0 2 2h1m3 0h2m3 0h1a2 2 0 0 0 2-2v-1m0-3h0",
  fileDoc: `${file}M8 11h8m-8 3h8m-8 3h5`,
  fileHeart: `${file}M12 17c-8-4-3-8 0-5 3-3 8 1 0 5z`,
  fileImage: `${file}M7.5 17.5h9l-3.2-4.4-2.2 2.5-1.25-1.45ZM9.5 11h.2`,
  filePdf: `${file}M11.5 9.5c-1.6-.3-.6 3.8 1.7 6 1.5 1.5 3.3 1.8 3.45.8.2-1.3-4.4-1.6-7.9.55-2.45 1.5-.85 2.4.65 1.1 1.7-1.4 3.35-8.2 2.1-8.45Z`,
  fileSlides: `${file}M8 11h8v5H8zm4 5v2`,
  fileSheet: `${file}M8 11h8v7H8zm4 0v7m-4-3.5h8`,
  folder,
  folderBookmark: `${folder}M14 8v8l2-2 2 2V8`,
  gear,
  gearCode: "m9.5 9-3 3 3 3m5-6 3 3-3 3m-1.35-7.1-2.3 8.2",
  gears:
    "M7 2.75h2l.4 1.8 1.3.75 1.75-.55 1 1.75-1.3 1.25v1.5l1.3 1.25-1 1.75-1.75-.55-1.3.75L9 14.25H7l-.4-1.8-1.3-.75-1.75.55-1-1.75 1.3-1.25v-1.5L2.55 6.5l1-1.75 1.75.55 1.3-.75L7 2.75ZM10 8.5a2 2 0 1 1-4 0 2 2 0 0 1 4 0Zm5.7 2.5h2.1l.4 1.65 1.1.65 1.6-.5 1 1.65-1.2 1.15v1.3l1.2 1.15-1 1.65-1.6-.5-1.1.65-.4 1.65h-2.1l-.4-1.65-1.1-.65-1.6.5-1-1.65 1.2-1.15v-1.3l-1.2-1.15 1-1.65 1.6.5 1.1-.65Zm2.95 5.25a1.9 1.9 0 1 1-3.8 0 1.9 1.9 0 0 1 3.8 0Z",
  globe: `${circle}M9 3.5l-1 3.7 2.3 2.3-.8 2.4 3.8 1.2 1.2 3.4-1.5 4.3m3.8-15.7-1.5 3.1 1.8 2.7 3.8 1`,
  inbox,
  inboxIn: "M6 9 3 14v5h18v-5l-3-5M3 14h5l2 2h4l2-2h5M12 3v9m-3-3 3 3 3-3",
  info: `${circle}M12 8h.1M12 11v5`,
  input:
    "M3.25 6.5h17.5a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H3.25a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Zm1 8 2-4.8 2 4.8m-3.2-1.7h2.4m3.3 1.7V9.7h1.8a1.2 1.2 0 0 1 0 2.4h-1.8m1.8 0h.35a1.2 1.2 0 0 1 0 2.4h-2.15",
  list: "M8 6h12M8 12h12M8 18h12M4 6h.1M4 12h.1M4 18h.1",
  listCheck:
    "M3 6l1.5 1.5 3-3M3 12l1.5 1.5 3-3M3 18l1.5 1.5 3-3M11 6h10m-10 6h10m-10 6h10",
  pencil: "m4 16-1 5 5-1L21 7l-4-4zM14 6l4 4",
  plug: "M8 2.75v5m8-5v5M5 7.75h14m-1 0v3.5a6 6 0 0 1-12 0v-3.5M12 17.25v4",
  plus: "M12 4v16M4 12h16",
  rotate: "M20 8a8 8 0 0 0-14-2L3 9m0-5v5h5m-4 7a8 8 0 0 0 14 2l3-3m0 5v-5h-5",
  refresh: "M20 11a8 8 0 1 0-1.5 6m1.5-6V5m0 6h-6",
  shield,
  star: "m12 3 2.8 5.8 6.4.9-4.6 4.5 1.1 6.4-5.7-3-5.7 3 1.1-6.4-4.6-4.5 6.4-.9Z",
  starWarning: "m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1zM12 8v4m0 3v.1",
  triangleWarning: "M12 3 2 21h20zM12 9v5m0 3v.1",
  userShield:
    "M12 9a3 3 0 1 1-6 0 3 3 0 0 1 6 0zm-9 11v-2a4 4 0 0 1 4-4h4m6-3 4 2v3c0 2-2 4-4 5-2-1-4-3-4-5v-3z",
  terminal:
    "M4.5 4.5h15a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2h-15a2 2 0 0 1-2-2v-11a2 2 0 0 1 2-2ZM6.5 8.5 10 12l-3.5 3.5m7 0h4",
  search: "M16.5 10a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0ZM15 15l5.25 5.25",
  image:
    "M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM3.5 17l4.3-4.4a1 1 0 0 1 1.4 0l2.3 2.3 3.7-4.6a1 1 0 0 1 1.5 0l4.3 5.2M9 8.5a1.25 1.25 0 1 1-2.5 0 1.25 1.25 0 0 1 2.5 0Z",
  gripDots:
    "M5.5 7a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 1 0 0-3.8ZM12 7a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 1 0 0-3.8ZM18.5 7a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 1 0 0-3.8ZM5.5 13.2a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 1 0 0-3.8ZM12 13.2a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 1 0 0-3.8ZM18.5 13.2a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 1 0 0-3.8Z",
  captions:
    "M5 4.75h14a2 2 0 0 1 2 2v10.5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6.75a2 2 0 0 1 2-2Zm5.45 5.15a2.55 2.55 0 1 0 0 4.2m7-4.2a2.55 2.55 0 1 0 0 4.2",
  groups: "M12 3l9 4-9 4-9-4zM3 12l9 4 9-4M3 17l9 4 9-4",
  clipboardForm: `${clipboard}M8 11h8m-8 4h8`,
  send: "M17.35 6.75a.75.75 0 0 1 1.08 1.03L10.5 16.8v.75l3.25 1.45-2.95 2.8a1.05 1.05 0 0 1-1.8-.75v-4.4c0-.4.15-.78.44-1.05Z",
  mailOpen: "M3 10l9-7 9 7v10H3zm0 0 9 6 9-6",
  inboxArrow: "M6 9 3 14v5h18v-5l-3-5M3 14h5l2 2h4l2-2h5M12 3v9m-3-3 3 3 3-3",
  hourglass:
    "M6 3h12M6 21h12M7 3v3c0 3 5 4 5 6s-5 3-5 6v3M17 3v3c0 3-5 4-5 6s5 3 5 6v3",
  heart: "M12 20 4 12a5 5 0 1 1 8-6 5 5 0 1 1 8 6z",
  heartCheck: "M12 20 4 12a5 5 0 1 1 8-6 5 5 0 1 1 8 6zm-4-9 3 3 5-5",
  spinner:
    "M12 2a2.1 2.1 0 1 0 0 4.2 2.1 2.1 0 1 0 0-4.2Zm5.6 2.4a1.95 1.95 0 1 0 0 3.9 1.95 1.95 0 1 0 0-3.9ZM20 10.2a1.8 1.8 0 1 0 0 3.6 1.8 1.8 0 1 0 0-3.6Zm-2.4 5.75a1.65 1.65 0 1 0 0 3.3 1.65 1.65 0 1 0 0-3.3ZM12 18.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 1 0 0-3Zm-5.6-2.25a1.35 1.35 0 1 0 0 2.7 1.35 1.35 0 1 0 0-2.7ZM4 10.8a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 1 0 0-2.4ZM6.4 5.35a1.05 1.05 0 1 0 0 2.1 1.05 1.05 0 1 0 0-2.1Z",
  caretRight: "m8 5 8 7-8 7z",
} satisfies Record<string, string>;

export type IconName = keyof typeof paths;

const solidIcons = new Set<IconName>([
  "clipboardCheck",
  "gripDots",
  "send",
  "spinner",
]);
const secondary: Partial<Record<IconName, { path: string; opacity: number }>> =
  {
    gearCode: { path: gearOutline, opacity: 0.23 },
    send: {
      path: "M1.8 9.85 21.9 2a.8.8 0 0 1 1.05.9l-3 18.4a.8.8 0 0 1-1.24.54l-7.5-5.1 6.7-9.83-9.1 8.7-7.04-4.27a.82.82 0 0 1 .03-1.49Z",
      opacity: 0.23,
    },
    shield: {
      path: "M12 3 5 5.8a1.5 1.5 0 0 0-1 1.45V11c0 4.65 2.75 8.1 8 10.4Z",
      opacity: 0.8,
    },
  };

type Props = Omit<SVGPropsWithTitle, "name"> & { name: IconName };

export const Icon = ({ name, style, ...props }: Props) => {
  const accent = secondary[name];
  const solid = solidIcons.has(name);

  return (
    <SvgTag
      width="1em"
      height="1em"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.5"
      strokeLinecap="round"
      strokeLinejoin="round"
      focusable="false"
      style={{ flexShrink: 0, verticalAlign: "-0.125em", ...style }}
      data-freeform-icon=""
      {...props}
    >
      {accent && (
        <path
          d={accent.path}
          fill="currentColor"
          opacity={accent.opacity}
          stroke="none"
        />
      )}
      <path
        d={paths[name]}
        fill={solid ? "currentColor" : "none"}
        fillRule={solid ? "evenodd" : undefined}
        stroke={solid ? "none" : undefined}
      />
    </SvgTag>
  );
};
