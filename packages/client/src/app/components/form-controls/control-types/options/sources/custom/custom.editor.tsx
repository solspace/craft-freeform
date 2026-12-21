import { Checkbox } from "@components/elements/checkbox/checkbox";
import { HelpText } from "@components/elements/help-text";
import Bool from "@components/form-controls/control-types/bool/bool";
import {
  Button,
  Cell,
  CenterPoint,
  Input,
  TableContainer,
  TabularOptions,
} from "@components/form-controls/control-types/table/table.editor.styles";
import { DraggableRow } from "@components/form-controls/draggable-row";
import { useCellNavigation } from "@components/form-controls/hooks/use-cell-navigation";
import CrossIcon from "@components/form-controls/icons/cross";
import MoveIcon from "@components/form-controls/icons/move";
import { NativeSlideout } from "@components/slideouts/slideout";
import { Icon } from "@ff-client/assets/icons/icon";
import { useEventCallback } from "@ff-client/hooks/ts-hooks/use-event-callback";
import { useDebounce } from "@ff-client/hooks/use-debounce";
import { PropertyType } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import isEqual from "lodash/isEqual";
import React, { useEffect, useRef, useState } from "react";

import type {
  ConfigurationProps,
  CustomOptionsConfiguration,
  Option,
} from "../../options.types";

import { Bulk } from "./custom.bulk";
import { CopyToClipboardButton } from "./custom.clipboard-button";
import {
  AddOptionButton,
  BulkButton,
  BulkWrapper,
  ChoiceWrapper,
  OptionsEditor,
  TableWithButtonWrapper,
} from "./custom.editor.styles";
import {
  addOption,
  deleteOption,
  moveOption,
  setOptions,
  toggleUseCustomValues,
  updateOption,
} from "./custom.operations";

export const CustomEditor: React.FC<
  ConfigurationProps<CustomOptionsConfiguration> & {
    onBulkOpenChange?: (open: boolean) => void;
  }
> = ({
  value,
  updateValue,
  defaultValue,
  updateDefaultValue,
  isMultiple,
  allowOptgroup,
  autoUpdateHandle,
  onBulkOpenChange,
}) => {
  const [localValue, setLocalValue] = useState(value);
  const [previousValue, setPreviousValue] = useState(value);
  const [bulkOpen, setBulkOpen] = useState(false);
  const bulkTrigger = useRef<HTMLButtonElement>(null);
  const debouncedValue = useDebounce(localValue, 500);
  const publishValue = useEventCallback(updateValue);

  if (value !== previousValue) {
    setPreviousValue(value);
    if (!isEqual(value, previousValue)) {
      setLocalValue(value);
    }
  }

  useEffect(() => {
    if (debouncedValue === localValue && !isEqual(debouncedValue, value)) {
      publishValue(debouncedValue);
    }
  }, [debouncedValue, localValue, value, publishValue]);

  useEffect(() => {
    if (!localValue.options.length) {
      setLocalValue(addOption(localValue, 0));
    }
  }, [localValue]);

  const { options = [], useCustomValues = false } = localValue;

  const refs = useRef([]);
  refs.current = options.map(
    (_option, index) =>
      refs.current[index] || React.createRef<HTMLButtonElement>(),
  );

  const { activeCell, setActiveCell, setCellRef, keyPressHandler } =
    useCellNavigation(options.length, useCustomValues ? 2 : 1);

  const addCell = (cellIndex: number, atIndex?: number): void => {
    setActiveCell(
      atIndex !== undefined ? atIndex + 1 : options.length,
      cellIndex,
    );
    setLocalValue(
      addOption(
        localValue,
        atIndex === undefined ? options.length : atIndex + 1,
      ),
    );
  };

  const bulkImport = (
    values: string,
    separator: string,
    append: boolean,
  ): void => {
    let currentOptions: Option[] = [];
    if (append) {
      if (options[0] && options[0].label === "" && options[0].value === "") {
        currentOptions = [];
      } else {
        currentOptions = [...options];
      }
    }

    values.split("\n").forEach((line) => {
      let [label, value] = line.split(separator);
      label = label.trim();
      value = value?.trim();
      let optgroup = false;

      if (label.startsWith("@@")) {
        optgroup = true;
        label = label.replace(/^@@/, "").trim();
      }

      if (!label && !value) {
        return;
      }

      currentOptions.push({
        label: label,
        value: useCustomValues && value ? value : label,
        optgroup,
      });
    });

    const updated = setOptions(localValue, currentOptions);
    setLocalValue(updated);
    publishValue(updated);
  };

  return (
    <OptionsEditor>
      <ChoiceWrapper>
        <Bool
          property={{
            label: translate("Use custom values"),
            handle: "useCustomValues",
            type: PropertyType.Boolean,
          }}
          value={useCustomValues}
          updateValue={() =>
            setLocalValue(toggleUseCustomValues(localValue, !useCustomValues))
          }
        />

        <BulkWrapper>
          <BulkButton
            type="button"
            ref={bulkTrigger}
            aria-haspopup="dialog"
            onClick={() => {
              setBulkOpen(true);
              onBulkOpenChange?.(true);
            }}
          >
            <Icon name="list" />
            <span>{translate("Add options in bulk")}</span>
          </BulkButton>
          {bulkOpen && (
            <NativeSlideout
              title={translate("Bulk Editor")}
              onClose={() => {
                setBulkOpen(false);
                onBulkOpenChange?.(false);
                requestAnimationFrame(() => bulkTrigger.current?.focus());
              }}
            >
              {(close) => <Bulk open close={close} bulkImport={bulkImport} />}
            </NativeSlideout>
          )}

          <CopyToClipboardButton
            options={localValue.options}
            copyValues={useCustomValues}
          />
        </BulkWrapper>
      </ChoiceWrapper>

      {!!options.length && (
        <TableWithButtonWrapper>
          <TableContainer>
            <TabularOptions>
              <thead>
                <tr>
                  {allowOptgroup && <th>{translate("Optgroup")}</th>}
                  <th>{translate("Label")}</th>
                  {useCustomValues && <th>{translate("Value")}</th>}
                  {options.length > 1 && (
                    <>
                      <th>{translate("Default")}</th>
                      <th colSpan={2}>{translate("Actions")}</th>
                    </>
                  )}
                </tr>
              </thead>
              <tbody>
                {options.map((option, index) => (
                  <DraggableRow
                    key={index}
                    index={index}
                    dragRef={refs.current[index]}
                    onDrop={(fromIndex, toIndex) =>
                      setLocalValue(moveOption(localValue, fromIndex, toIndex))
                    }
                  >
                    {allowOptgroup && (
                      <Cell $tiny>
                        <CenterPoint>
                          <Checkbox
                            aria-label={translate("Option Group")}
                            checked={!!option.optgroup}
                            onChange={() =>
                              setLocalValue(
                                updateOption(
                                  index,
                                  {
                                    ...option,
                                    optgroup: !option.optgroup,
                                  },
                                  localValue,
                                ),
                              )
                            }
                          />
                        </CenterPoint>
                      </Cell>
                    )}
                    <Cell>
                      <Input
                        type="text"
                        value={option.label}
                        placeholder={translate("Label")}
                        autoFocus={activeCell === `${index}:0`}
                        ref={(element) => setCellRef(element, index, 0)}
                        onFocus={() => setActiveCell(index, 0)}
                        onKeyDown={keyPressHandler({
                          onEnter: ({ shiftKey }) => {
                            addCell(0, shiftKey ? index : undefined);
                          },
                        })}
                        onChange={(event) =>
                          setLocalValue(
                            updateOption(
                              index,
                              {
                                ...option,
                                label: event.target.value,
                                value:
                                  autoUpdateHandle || !useCustomValues
                                    ? event.target.value
                                    : option.value,
                              },
                              localValue,
                            ),
                          )
                        }
                      />
                    </Cell>

                    {useCustomValues && (
                      <Cell>
                        <Input
                          type="text"
                          className="code"
                          value={option.value}
                          placeholder={translate("Value")}
                          autoFocus={activeCell === `${index}:1`}
                          ref={(element) => setCellRef(element, index, 1)}
                          onFocus={() => setActiveCell(index, 1)}
                          onKeyDown={keyPressHandler({
                            onEnter: ({ shiftKey }) => {
                              addCell(1, shiftKey ? index : undefined);
                            },
                          })}
                          onChange={(event) =>
                            setLocalValue(
                              updateOption(
                                index,
                                {
                                  ...option,
                                  value: event.target.value,
                                },
                                localValue,
                              ),
                            )
                          }
                        />
                      </Cell>
                    )}

                    {options.length > 1 && (
                      <>
                        <Cell $tiny>
                          <CenterPoint>
                            <Checkbox
                              aria-label={translate("Default")}
                              checked={
                                isMultiple
                                  ? defaultValue.includes(option.value)
                                  : option.value === defaultValue
                              }
                              onChange={() => {
                                if (isMultiple) {
                                  const val = defaultValue as string[];

                                  updateDefaultValue(
                                    val.includes(option.value)
                                      ? val.filter(
                                          (value) => value !== option.value,
                                        )
                                      : [...val, option.value],
                                  );
                                } else {
                                  updateDefaultValue(
                                    option.value === defaultValue
                                      ? ""
                                      : option.value,
                                  );
                                }
                              }}
                            />
                          </CenterPoint>
                        </Cell>
                        <Cell $tiny>
                          <CenterPoint>
                            <Button
                              type="button"
                              aria-label={translate("Reorder option")}
                              ref={refs.current[index]}
                              className="handle"
                            >
                              <MoveIcon />
                            </Button>
                          </CenterPoint>
                        </Cell>
                        <Cell $tiny>
                          <CenterPoint>
                            <Button
                              type="button"
                              className="delete"
                              aria-label={translate("Delete")}
                              onClick={() => {
                                setLocalValue(deleteOption(index, localValue));
                                setActiveCell(Math.max(index - 1, 0), 0);
                              }}
                            >
                              <CrossIcon />
                            </Button>
                          </CenterPoint>
                        </Cell>
                      </>
                    )}
                  </DraggableRow>
                ))}
              </tbody>
            </TabularOptions>
          </TableContainer>
          <AddOptionButton
            type="button"
            className="btn"
            onClick={() => addCell(0)}
          >
            {translate("Add an option")}
          </AddOptionButton>
        </TableWithButtonWrapper>
      )}

      <HelpText>
        <span
          dangerouslySetInnerHTML={{
            __html: DOMPurify.sanitize(
              translate(
                "Press <b>enter</b> while editing a cell to add a new row.",
              ),
            ),
          }}
        />
      </HelpText>
    </OptionsEditor>
  );
};
