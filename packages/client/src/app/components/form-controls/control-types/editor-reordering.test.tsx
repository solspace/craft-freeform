import type { DraggableRow } from "@components/form-controls/draggable-row";
import type { NativeSlideout } from "@components/slideouts/slideout";
import { reducer, useAppDispatch, useAppSelector } from "@editor/store";
import { historyActions } from "@editor/store/history";
import { createHistoryMiddleware } from "@editor/store/middleware/history";
import { fieldActions } from "@editor/store/slices/layout/fields";
import { EscapeStackProvider } from "@ff-client/contexts/escape/escape.context";
import {
  type CardsProperty,
  type GenericValue,
  type OptionsProperty,
  PropertyType,
  type TableProperty,
  type TabularDataProperty,
} from "@ff-client/types/properties";
import { configureStore } from "@reduxjs/toolkit";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act, type ComponentProps, type PropsWithChildren } from "react";
import { createRoot, type Root } from "react-dom/client";
import { Provider } from "react-redux";
import Sortable, { type SortableEvent } from "sortablejs";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import Cards from "./namespaced/cards/cards";
import type { Card } from "./namespaced/cards/cards.types";
import {
  type CustomOptionsConfiguration,
  Source,
} from "./options/options.types";
import Custom from "./options/sources/custom/custom";
import Table from "./table/table";
import type { ColumnDescription } from "./table/table.types";
import Matrix from "./tabular-data/tabular-data";
import type { ColumnValue } from "./tabular-data/tabular-data.types";

vi.mock("@components/form-controls/control", () => ({
  Control: ({ children }: PropsWithChildren) => <div>{children}</div>,
}));
vi.mock("@components/form-controls/control.block", () => ({
  ControlBlock: ({ children }: PropsWithChildren) => <div>{children}</div>,
}));
vi.mock("@components/elements/pop-up-portal", () => ({
  PopUpPortal: ({ children }: PropsWithChildren) => children,
}));
vi.mock("@components/slideouts/slideout", () => ({
  NativeSlideout: ({
    children,
    onClose,
  }: ComponentProps<typeof NativeSlideout>) => (
    <div role="dialog">{children?.(onClose)}</div>
  ),
}));
vi.mock("@components/elements/craft-asset-picker/craft-asset-picker", () => ({
  CraftAssetPicker: (): null => null,
}));
vi.mock("@components/elements/custom-dropdown/dropdown", () => ({
  Dropdown: (): null => null,
}));
vi.mock("@editor/store/slices/translations/translations.hooks", () => ({
  useTranslations: () => ({
    willTranslate: () => false,
    getTranslation: (_handle: string, value: GenericValue) => value,
  }),
}));
vi.mock("@components/form-controls/draggable-row", () => ({
  DraggableRow: ({
    index,
    onDrop,
    children,
  }: ComponentProps<typeof DraggableRow>) => (
    <tr onDragOver={() => onDrop(0, index)} data-drop-row={index}>
      {children}
    </tr>
  ),
}));

const uid = "field-1";
const handle = "editorValue";
const initialLabels = ["First", "Second", "Third"];
const movedLabels = ["Second", "Third", "First"];
const base = { handle, label: "Editor" };
const tableProperty = {
  ...base,
  type: PropertyType.Table,
  options: [
    { value: "text", label: "Text" },
    { value: "select", label: "Dropdown" },
  ],
} as TableProperty;
const cardsProperty = { ...base, type: PropertyType.Cards } as CardsProperty;
const matrixProperty = {
  ...base,
  type: PropertyType.TabularData,
  configuration: [{ key: "label", label: "Label", type: "text" }],
} as TabularDataProperty;
const optionsProperty = {
  ...base,
  type: PropertyType.Options,
} as OptionsProperty;

const cards: Card[] = initialLabels.map((label) => ({
  id: label,
  label,
  value: label.toLowerCase(),
  metadata: { original: label },
}));
const columns: ColumnDescription[] = initialLabels.map((label) => ({
  label,
  type: "text",
  value: label.toLowerCase(),
}));
const dropdown: ColumnDescription[] = [
  { label: "Choices", type: "select", value: "Second", options: initialLabels },
];
const rows: ColumnValue[] = initialLabels.map((label) => [label]);
const choices: CustomOptionsConfiguration = {
  source: Source.Custom,
  useCustomValues: true,
  options: initialLabels.map((label) => ({
    label,
    value: label.toLowerCase(),
  })),
};

let root: Root;
let container: HTMLDivElement;
let sortEnd: (event: Pick<SortableEvent, "oldIndex" | "newIndex">) => void;
beforeEach(() => {
  vi.useFakeTimers();
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  vi.stubGlobal("Craft", { t: (_category: string, value: string) => value });
  vi.stubGlobal(
    "ResizeObserver",
    class {
      observe() {}
      disconnect() {}
    },
  );
  Element.prototype.scrollIntoView = vi.fn();
  vi.spyOn(Sortable, "create").mockImplementation((_element, options) => {
    sortEnd = (event) => options?.onEnd?.(event as SortableEvent);
    return { destroy: vi.fn() } as unknown as Sortable;
  });
  container = document.createElement("div");
  document.body.append(container);
  root = createRoot(container);
});
afterEach(() => {
  act(() => root?.unmount());
  container?.remove();
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

type Editor = "cards" | "table" | "rows" | "custom";
function setup(editor: Editor, initial: GenericValue) {
  const store = configureStore({
    reducer,
    middleware: (defaults) => defaults().concat(createHistoryMiddleware()),
  });
  store.dispatch(
    fieldActions.set([
      {
        uid,
        rowUid: "row-1",
        typeClass: "Test",
        properties: { [handle]: initial },
      },
    ]),
  );
  function Fixture() {
    const field = useAppSelector((state) => state.layout.fields[0]);
    const dispatch = useAppDispatch();
    const value = field.properties[handle];
    const updateValue = (next: GenericValue) =>
      dispatch(fieldActions.edit({ uid, handle, value: next }));
    switch (editor) {
      case "cards":
        return (
          <Cards
            property={cardsProperty}
            context={field}
            value={value as Card[]}
            updateValue={updateValue}
          />
        );
      case "table":
        return (
          <Table
            property={tableProperty}
            context={field}
            value={value as ColumnDescription[]}
            updateValue={updateValue}
          />
        );
      case "rows":
        return (
          <Matrix
            property={matrixProperty}
            context={field}
            value={value as ColumnValue[]}
            updateValue={updateValue}
          />
        );
      case "custom":
        return (
          <Custom
            property={optionsProperty}
            value={value as CustomOptionsConfiguration}
            updateValue={updateValue}
            defaultValue="second"
            updateDefaultValue={vi.fn()}
            isMultiple={false}
          />
        );
    }
  }
  const queryClient = new QueryClient();
  act(() =>
    root.render(
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <EscapeStackProvider>
            <Fixture />
          </EscapeStackProvider>
        </Provider>
      </QueryClientProvider>,
    ),
  );
  return {
    read: () => store.getState().layout.fields[0].properties[handle],
    undo: () => act(() => store.dispatch(historyActions.undo())),
    redo: () => act(() => store.dispatch(historyActions.redo())),
  };
}

function openEditor() {
  act(() =>
    container
      .querySelector<HTMLElement>('[aria-label="Click to edit data"]')!
      .click(),
  );
}
function closeSlideout(label: "Finish & Close" | "Cancel") {
  const button = Array.from(
    container.querySelectorAll<HTMLButtonElement>("footer button"),
  ).find((item) => item.textContent === label);
  expect(button).toBeDefined();
  act(() => button!.click());
}
function reorderCardsOrColumns() {
  act(() => sortEnd({ oldIndex: 0, newIndex: 2 }));
}
function reorderRows() {
  const row = container.querySelector('[data-drop-row="2"]');
  expect(row).not.toBeNull();
  act(() => row!.dispatchEvent(new Event("dragover", { bubbles: true })));
  act(() => vi.advanceTimersByTime(500));
}
async function waitPastHistoryGrouping() {
  await act(async () => {});
  act(() => vi.advanceTimersByTime(800));
}

function closePopover() {
  act(() =>
    document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" })),
  );
}
const moveFirstToEnd = <T,>([first, ...remaining]: T[]) => [
  ...remaining,
  first,
];

const slideoutCases = [
  {
    name: "cards",
    editor: "cards",
    original: cards,
    reordered: moveFirstToEnd(cards),
    reorder: reorderCardsOrColumns,
  },
  {
    name: "table columns",
    editor: "table",
    original: columns,
    reordered: moveFirstToEnd(columns),
    reorder: reorderCardsOrColumns,
  },
  {
    name: "table dropdown choices",
    editor: "table",
    original: dropdown,
    reordered: [{ ...dropdown[0], options: movedLabels }],
    reorder: reorderRows,
  },
] as const;

it.each(slideoutCases)(
  "keeps the new order through Finish, Undo, and Redo for $name",
  async ({ editor, original, reordered, reorder }) => {
    const builder = setup(editor, original);
    openEditor();
    reorder();
    expect(builder.read()).toEqual(reordered);
    await waitPastHistoryGrouping();
    closeSlideout("Finish & Close");
    builder.undo();
    expect(builder.read()).toEqual(original);
    builder.redo();
    expect(builder.read()).toEqual(reordered);
  },
);

it.each(slideoutCases)(
  "restores the original order on Cancel for $name",
  ({ editor, original, reordered, reorder }) => {
    const builder = setup(editor, original);
    openEditor();
    reorder();
    expect(builder.read()).toEqual(reordered);
    closeSlideout("Cancel");
    expect(builder.read()).toEqual(original);
    expect(container.querySelector("[role=dialog]")).toBeNull();
  },
);

it("reorders tabular rows and reflects Undo and Redo in the editor", async () => {
  const builder = setup("rows", rows);
  openEditor();
  const labels = () =>
    [
      ...container.querySelectorAll<HTMLInputElement>("[data-drop-row] input"),
    ].map((input) => input.value);
  reorderRows();
  expect(builder.read()).toEqual(moveFirstToEnd(rows));
  expect(labels()).toEqual(movedLabels);
  await waitPastHistoryGrouping();
  closePopover();
  builder.undo();
  expect(labels()).toEqual(initialLabels);
  act(() => vi.advanceTimersByTime(500));
  builder.redo();
  expect(labels()).toEqual(movedLabels);
});

it("reorders custom choices and reflects Undo and Redo in the editor", async () => {
  const builder = setup("custom", choices);
  openEditor();
  const labels = () =>
    [
      ...container.querySelectorAll<HTMLInputElement>(
        '[data-drop-row] input[placeholder="Label"]',
      ),
    ].map((input) => input.value);
  reorderRows();
  expect(builder.read()).toEqual({
    ...choices,
    options: moveFirstToEnd(choices.options),
  });
  expect(labels()).toEqual(movedLabels);
  await waitPastHistoryGrouping();
  closePopover();
  builder.undo();
  expect(labels()).toEqual(initialLabels);
  act(() => vi.advanceTimersByTime(500));
  builder.redo();
  expect(labels()).toEqual(movedLabels);
});
