import { CalendarInput } from "@components/calendar/calendar.input";
import { Calendar } from "@components/calendar/calendar.styles";
import { useSuspendEscapeStack } from "@ff-client/contexts/escape/escape.context";
import { useQueryFormsWithStats } from "@ff-client/queries/forms";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import { generateUuid } from "@ff-client/utils/uuid";
import { formatISO, isValid, parseISO } from "date-fns";
import type { CSSProperties, ReactNode } from "react";
import { createElement, useLayoutEffect, useRef, useState } from "react";
import DatePicker from "react-datepicker";
import { createPortal } from "react-dom";

import { generateABTestHandle } from "./ab-tests.operations";
import { useAbTestUpsertMutation } from "./ab-tests.queries";
import { DateRow, VariantsTable } from "./ab-tests.styles";
import type { ABTestWithVariants } from "./ab-tests.types";

import "react-datepicker/dist/react-datepicker.css";

type Props = {
  test?: ABTestWithVariants;
  closeModal: () => void;
};

type CraftDialog = HTMLElement & {
  open: boolean;
  dialogElement: HTMLDialogElement | null;
};

const dialogWidth = {
  "--c-dialog-inline-size": "min(90vw, 42rem)",
} as CSSProperties;

const Field = ({
  label,
  required,
  children,
}: {
  label: string;
  required?: boolean;
  children: ReactNode;
}) => createElement("craft-field", { label, required }, children);

const dateValue = (value?: string | null) => {
  const date = value ? parseISO(value) : null;
  return date && isValid(date) ? date : null;
};

export const ABTestModal = ({ closeModal, test }: Props) => {
  const dialog = useRef<CraftDialog>(null);
  useSuspendEscapeStack();

  useLayoutEffect(() => {
    const element = dialog.current;
    if (!element) return;
    let active = true;
    const keepDialogOpen = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || !(event.target instanceof Element)) return;
      if (
        event.target
          .closest("[data-ab-test-date-picker]")
          ?.querySelector(".react-datepicker-popper")
      ) {
        // Craft receives Escape before React's calendar handler closes the popup.
        event.preventDefault();
      }
    };
    element.addEventListener("keydown", keepDialogOpen, true);
    element.addEventListener("craft-before-hide", closeModal);
    void customElements.whenDefined("craft-dialog").then(() => {
      if (!active) return;
      element.open = true;
    });
    return () => {
      active = false;
      element.removeEventListener("keydown", keepDialogOpen, true);
      element.removeEventListener("craft-before-hide", closeModal);
      element.open = false;
      element.dialogElement?.close();
    };
  }, [closeModal]);

  const [state, setState] = useState<ABTestWithVariants>(() => ({
    id: test?.id,
    name: test?.name ?? "",
    handle: test?.handle ?? "",
    description: test?.description ?? "",
    startDate: test?.startDate ?? null,
    endDate: test?.endDate ?? null,
    variants: test?.variants ?? [],
  }));
  const [handleManuallyEdited, setHandleManuallyEdited] = useState(
    !!test?.handle && test.handle !== generateABTestHandle(test.name),
  );
  const { data: forms, isPending: formsPending } = useQueryFormsWithStats();
  const mutation = useAbTestUpsertMutation(test?.id);
  const canSave =
    state.name.trim() &&
    state.handle?.trim() &&
    state.variants.length > 0 &&
    state.variants.every((variant) => !!variant.formId);

  const save = () => {
    if (!canSave || mutation.isPending) return;
    mutation.mutate(state, {
      onSuccess: () => {
        notifications.success(translate("A/B Test Group saved successfully."));
        closeModal();
      },
    });
  };

  return createPortal(
    createElement(
      "craft-dialog",
      {
        ref: dialog,
        className: "ff-modal-dialog",
        label: test?.id
          ? translate("Edit A/B Test")
          : translate("Create A/B Test"),
        style: dialogWidth,
      },
      createElement(
        "craft-field-group",
        null,
        <Field label={translate("Name")} required>
          {createElement(
            "craft-input",
            { slot: "input", width: "full" },
            <input
              slot="input"
              id="ab-test-name"
              aria-label={translate("Name")}
              autoFocus
              required
              value={state.name}
              onChange={({ currentTarget: { value } }) =>
                setState((prev) => ({
                  ...prev,
                  name: value,
                  handle: handleManuallyEdited
                    ? prev.handle
                    : generateABTestHandle(value),
                }))
              }
            />,
          )}
        </Field>,
        <Field label={translate("Handle")} required>
          {createElement(
            "craft-input",
            { slot: "input", width: "full", monospace: true },
            <input
              slot="input"
              id="ab-test-handle"
              aria-label={translate("Handle")}
              required
              value={state.handle ?? ""}
              onChange={({ currentTarget: { value } }) => {
                setHandleManuallyEdited(true);
                setState((prev) => ({
                  ...prev,
                  handle: generateABTestHandle(value),
                }));
              }}
            />,
          )}
        </Field>,
        <Field label={translate("Description")}>
          {createElement(
            "craft-textarea",
            { slot: "input" },
            <textarea
              slot="input"
              id="ab-test-description"
              aria-label={translate("Description")}
              rows={3}
              value={state.description ?? ""}
              onChange={({ currentTarget: { value } }) =>
                setState((prev) => ({ ...prev, description: value }))
              }
            />,
          )}
        </Field>,
        <DateRow>
          {(
            [
              ["startDate", translate("Start Date")],
              ["endDate", translate("End Date")],
            ] as const
          ).map(([field, label]) => (
            <Field key={field} label={label}>
              <Calendar slot="input" data-ab-test-date-picker>
                <DatePicker
                  id={`ab-test-${field}`}
                  customInput={<CalendarInput aria-label={label} />}
                  selected={dateValue(state[field])}
                  dateFormat="yyyy-MM-dd"
                  placeholderText="yyyy-mm-dd"
                  showIcon
                  icon={createElement("craft-icon", { name: "calendar" })}
                  toggleCalendarOnIconClick
                  showPopperArrow={false}
                  isClearable
                  ariaLabelClose={translate("Clear")}
                  onChange={(date: Date | null) =>
                    setState((prev) => ({
                      ...prev,
                      [field]: date ? formatISO(date) : null,
                    }))
                  }
                />
              </Calendar>
            </Field>
          ))}
        </DateRow>,
        <Field label={translate("Variants")}>
          <div slot="input" className="grid gap-md">
            {!!state.variants.length && (
              <VariantsTable className="cp-table cp-table--editable cp-table--ruled w-full">
                <colgroup>
                  <col style={{ width: "72%" }} />
                  <col style={{ width: "20%" }} />
                  <col style={{ width: "8%" }} />
                </colgroup>
                <thead>
                  <tr>
                    <th scope="col">{translate("Form")}</th>
                    <th scope="col">{translate("Weight")}</th>
                    <th scope="col" className="thin">
                      <span className="sr-only">{translate("Actions")}</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {state.variants.map((variant, index) => (
                    <tr key={variant.id ?? index}>
                      <td>
                        {createElement(
                          "craft-select-rich",
                          {
                            label: translate("Form"),
                            "label-sr-only": true,
                            value: variant.formId?.toString() ?? "",
                            disabled: formsPending,
                            onchange: (event: Event) => {
                              const { value } =
                                event.currentTarget as HTMLElement & {
                                  value: string;
                                };
                              setState((prev) => ({
                                ...prev,
                                variants: prev.variants.map((item, i) =>
                                  i === index
                                    ? {
                                        ...item,
                                        formId: value
                                          ? Number(value)
                                          : undefined,
                                      }
                                    : item,
                                ),
                              }));
                            },
                          },
                          createElement(
                            "craft-option",
                            { value: "" },
                            formsPending
                              ? translate("Loading forms…")
                              : translate("Select form…"),
                          ),
                          forms?.map(({ id, name, settings }) =>
                            createElement(
                              "craft-option",
                              { key: id, value: id.toString() },
                              <span
                                style={{
                                  display: "inline-flex",
                                  alignItems: "center",
                                  gap: "var(--c-spacing-md)",
                                }}
                              >
                                <span
                                  aria-hidden="true"
                                  style={{
                                    inlineSize: 8,
                                    blockSize: 8,
                                    borderRadius: "50%",
                                    flex: "none",
                                    backgroundColor:
                                      settings.general?.color ||
                                      "var(--c-color-neutral-fill-loud)",
                                  }}
                                />
                                {name}
                              </span>,
                            ),
                          ),
                        )}
                      </td>
                      <td>
                        {createElement(
                          "craft-input",
                          { type: "number", width: "full" },
                          <input
                            slot="input"
                            type="number"
                            min={0}
                            aria-label={translate("Weight")}
                            value={variant.weight}
                            onChange={({ currentTarget: { value } }) =>
                              setState((prev) => ({
                                ...prev,
                                variants: prev.variants.map((item, i) =>
                                  i === index
                                    ? { ...item, weight: Number(value) }
                                    : item,
                                ),
                              }))
                            }
                          />,
                        )}
                      </td>
                      <td className="thin">
                        {createElement("craft-button", {
                          type: "button",
                          variant: "plain",
                          icon: "xmark",
                          size: "small",
                          "aria-label": translate("Remove variant"),
                          onClick: () =>
                            setState((prev) => ({
                              ...prev,
                              variants: prev.variants.filter(
                                (_, i) => i !== index,
                              ),
                            })),
                        })}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </VariantsTable>
            )}
            {createElement(
              "craft-button",
              {
                className: "w-full",
                variant: "dashed",
                type: "button",
                icon: "plus",
                onClick: () =>
                  setState((prev) => ({
                    ...prev,
                    variants: [
                      ...prev.variants,
                      { id: generateUuid(), formId: undefined, weight: 50 },
                    ],
                  })),
              },
              translate("Add Variant"),
            )}
          </div>
        </Field>,
      ),
      createElement(
        "craft-button",
        { slot: "footer", type: "button", onClick: closeModal },
        translate("Cancel"),
      ),
      createElement(
        "craft-button",
        {
          slot: "footer",
          type: "button",
          variant: "primary",
          disabled: !canSave || mutation.isPending,
          onClick: save,
        },
        mutation.isPending ? translate("Saving") : translate("Save"),
      ),
    ),
    document.body,
  );
};
