import { AddButtonArea } from "@components/elements/add-button-area/add-button-area";
import { HelpText } from "@components/elements/help-text";
import type { UpdateValue } from "@components/form-controls";
import { FormErrorList } from "@components/form-controls/error-list";
import CrossIcon from "@components/form-controls/icons/cross";
import {
  TwigLock,
  TwigReadOnly,
} from "@components/form-controls/twig-read-only";
import {
  TwigWarningMessages,
  useTwigWarnings,
} from "@components/form-controls/twig-warnings";
import type {
  AttributeProperty,
  AttributeTab,
} from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type React from "react";
import { useEffect, useId, useState } from "react";

import { useCellNavigation } from "../../hooks/use-cell-navigation";
import {
  Button,
  Cell,
  Input,
  Row,
  TabularOptions,
} from "../table/table.editor.styles";

import {
  AttributeContainer,
  AttributeEditorWrapper,
  AttributeTabContent,
  AttributeTypeTabs,
} from "./attributes.editor.styles";
import { InputPreview } from "./attributes.input-preview";
import {
  addAttribute,
  attributeTwigChanges,
  deleteAttribute,
  updateAttribute,
} from "./attributes.operations";
import type {
  AttributeTwigEditing,
  EditableAttributeCollection,
} from "./attributes.types";

type Props = {
  property: AttributeProperty;
  attributes: EditableAttributeCollection;
  updateValue: UpdateValue<EditableAttributeCollection>;
  errors?: string[];
  twigEditing?: AttributeTwigEditing;
};

export const AttributesEditor: React.FC<Props> = ({
  property,
  attributes,
  updateValue,
  errors,
  twigEditing,
}) => {
  const tabs = property.tabs || [];
  const [tab, setTab] = useState<AttributeTab>(tabs.at(0));

  const entries = Object.entries(attributes);
  const [currentTab, currentAttributes] = entries.find(
    ([key]) => key === tab.handle,
  ) || [tab.handle, []];
  const warningId = useId();
  const lockNoticeId = useId();
  const lockedNames = twigEditing?.locked?.[currentTab];
  const twigChanges =
    twigEditing &&
    attributeTwigChanges(currentAttributes, twigEditing.saved?.[currentTab]);

  const { activeCell, setActiveCell, setCellRef, keyPressHandler } =
    useCellNavigation(currentAttributes.length, 2);
  const [activeRow, activeColumn] = (activeCell ?? "").split(":").map(Number);
  const changedCells = twigChanges?.cells[activeRow];
  const sourceChanged =
    activeColumn === 0 ? changedCells?.name : changedCells?.value;
  const warnings = useTwigWarnings(
    currentAttributes[activeRow]?.[activeColumn],
    sourceChanged ? "sandbox" : undefined,
  );

  // Focus first cell when switching tabs
  // biome-ignore lint/correctness/useExhaustiveDependencies: We only want to trigger this when the tab changes, not when the attributes change
  useEffect(() => {
    setActiveCell(0, 0);
  }, [tab?.handle]);

  if (!currentTab || !currentAttributes) {
    return null;
  }

  const appendAndFocus = (
    rowIndex: number,
    cellIndex: number,
    atIndex?: number,
  ): void => {
    setActiveCell(atIndex !== undefined ? atIndex + 1 : rowIndex, cellIndex);
    updateValue(
      addAttribute(
        currentTab,
        attributes,
        atIndex !== undefined ? atIndex : currentAttributes.length - 1,
      ),
    );
  };

  return (
    <AttributeEditorWrapper>
      <AttributeTypeTabs>
        {property.tabs?.map((tabEntry) => (
          <a
            key={tabEntry.handle}
            className={classes(tabEntry === tab && "active")}
            onClick={() => setTab(tabEntry)}
          >
            {translate(tabEntry.label)}
          </a>
        ))}
      </AttributeTypeTabs>
      <AttributeTabContent>
        <InputPreview tab={tab} attributes={currentAttributes} />
        <AttributeContainer>
          <TabularOptions>
            <tbody>
              {!currentAttributes.length && (
                <Row>
                  <Cell>
                    <Input
                      type="text"
                      placeholder={translate("Attribute")}
                      onFocus={() => {
                        appendAndFocus(0, 0);
                      }}
                    />
                  </Cell>
                  <Cell>
                    <Input
                      type="text"
                      placeholder={translate("Value")}
                      onFocus={() => {
                        appendAndFocus(0, 1);
                      }}
                    />
                  </Cell>
                </Row>
              )}

              {currentAttributes.map(([tag, value], index) => {
                const readOnly = lockedNames?.includes(tag);
                return (
                  <Row key={index}>
                    <Cell>
                      <Input
                        type="text"
                        value={String(tag)}
                        placeholder={translate("Attribute")}
                        readOnly={readOnly}
                        className={
                          readOnly ? "ff-twig-read-only-input" : undefined
                        }
                        aria-describedby={
                          readOnly
                            ? lockNoticeId
                            : warnings.length && activeCell === `${index}:0`
                              ? warningId
                              : undefined
                        }
                        data-ff-attribute-warning={
                          warnings.length && activeCell === `${index}:0`
                            ? ""
                            : undefined
                        }
                        autoFocus={activeCell === `${index}:0`}
                        ref={(element) => setCellRef(element, index, 0)}
                        onFocus={() => setActiveCell(index, 0)}
                        onKeyDown={keyPressHandler({
                          onEnter: (event) => {
                            appendAndFocus(
                              event.shiftKey ? index : currentAttributes.length,
                              0,
                              event.shiftKey ? index : undefined,
                            );
                          },
                        })}
                        onChange={(event) => {
                          if (
                            readOnly ||
                            lockedNames?.includes(event.target.value)
                          )
                            return;
                          updateValue(
                            updateAttribute(
                              index,
                              currentTab,
                              [event.target.value, value],
                              attributes,
                            ),
                          );
                        }}
                      />
                    </Cell>
                    <Cell>
                      <Input
                        type="text"
                        value={String(value)}
                        placeholder={translate("Value")}
                        readOnly={readOnly}
                        className={
                          readOnly ? "ff-twig-read-only-input" : undefined
                        }
                        aria-describedby={
                          readOnly
                            ? lockNoticeId
                            : warnings.length && activeCell === `${index}:1`
                              ? warningId
                              : undefined
                        }
                        data-ff-attribute-warning={
                          warnings.length && activeCell === `${index}:1`
                            ? ""
                            : undefined
                        }
                        autoFocus={activeCell === `${index}:1`}
                        ref={(element) => setCellRef(element, index, 1)}
                        onFocus={() => setActiveCell(index, 1)}
                        onKeyDown={keyPressHandler({
                          onEnter: (event) => {
                            appendAndFocus(
                              event.shiftKey ? index : currentAttributes.length,
                              1,
                              event.shiftKey ? index : undefined,
                            );
                          },
                        })}
                        onChange={(event) => {
                          if (readOnly) return;
                          updateValue(
                            updateAttribute(
                              index,
                              currentTab,
                              [tag, event.target.value],
                              attributes,
                            ),
                          );
                        }}
                      />
                    </Cell>

                    <Cell $tiny>
                      <Button
                        tabIndex={-1}
                        type="button"
                        disabled={readOnly}
                        aria-label={translate(
                          readOnly ? "Read only" : "Remove attribute",
                        )}
                        className={
                          readOnly ? "ff-twig-read-only-row-lock" : undefined
                        }
                        onClick={() => {
                          updateValue(
                            deleteAttribute(index, currentTab, attributes),
                          );
                          setActiveCell(Math.max(index - 1, 0), 0);
                        }}
                      >
                        {readOnly ? <TwigLock /> : <CrossIcon />}
                      </Button>
                    </Cell>
                  </Row>
                );
              })}
            </tbody>
          </TabularOptions>
        </AttributeContainer>
        {currentAttributes.length > 0 && (
          <AddButtonArea
            label="Add an attribute"
            onClick={() =>
              appendAndFocus(
                currentAttributes.length,
                0,
                currentAttributes.length - 1,
              )
            }
          />
        )}
        {lockedNames?.length > 0 && (
          <TwigReadOnly
            id={lockNoticeId}
            message="Attributes with advanced Twig are read only. Ask an admin to make changes."
          />
        )}
        <div id={warningId}>
          {errors?.length ? (
            <FormErrorList errors={errors} />
          ) : (
            <TwigWarningMessages warnings={warnings} />
          )}
        </div>
        <br />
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
      </AttributeTabContent>
    </AttributeEditorWrapper>
  );
};
