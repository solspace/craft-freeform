import { AddButtonArea } from "@components/elements/add-button-area/add-button-area";
import { HelpText } from "@components/elements/help-text";
import type { UpdateValue } from "@components/form-controls";
import CrossIcon from "@components/form-controls/icons/cross";
import { TwigWarning } from "@components/form-controls/twig-warning";
import type {
  AttributeProperty,
  AttributeTab,
} from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type React from "react";
import { useEffect, useState } from "react";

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
  deleteAttribute,
  updateAttribute,
} from "./attributes.operations";
import type { EditableAttributeCollection } from "./attributes.types";

type Props = {
  property: AttributeProperty;
  attributes: EditableAttributeCollection;
  updateValue: UpdateValue<EditableAttributeCollection>;
  checkFieldTwig?: boolean;
};

export const AttributesEditor: React.FC<Props> = ({
  property,
  attributes,
  updateValue,
  checkFieldTwig = false,
}) => {
  const tabs = property.tabs || [];
  const [tab, setTab] = useState<AttributeTab>(tabs.at(0));

  const entries = Object.entries(attributes);
  const [currentTab, currentAttributes] = entries.find(
    ([key]) => key === tab.handle,
  ) || [tab.handle, []];

  const { activeCell, setActiveCell, setCellRef, keyPressHandler } =
    useCellNavigation(currentAttributes.length, 2);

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
          <button
            type="button"
            aria-pressed={tabEntry === tab}
            key={tabEntry.handle}
            className={classes(tabEntry === tab && "active")}
            onClick={() => setTab(tabEntry)}
          >
            {translate(tabEntry.label)}
          </button>
        ))}
      </AttributeTypeTabs>
      <AttributeTabContent>
        <AttributeContainer>
          <InputPreview tab={tab} attributes={currentAttributes} />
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
                  <Cell $tiny />
                </Row>
              )}

              {currentAttributes.map(([tag, value], index) => (
                <Row key={index}>
                  <Cell>
                    <Input
                      type="text"
                      value={String(tag)}
                      placeholder={translate("Attribute")}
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
                    {checkFieldTwig && (
                      <TwigWarning
                        source={tag}
                        context="sandbox"
                        field="attributes"
                      />
                    )}
                  </Cell>
                  <Cell>
                    <Input
                      type="text"
                      value={String(value)}
                      placeholder={translate("Value")}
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
                    {checkFieldTwig && (
                      <TwigWarning
                        source={value}
                        context="sandbox"
                        field="attributes"
                      />
                    )}
                  </Cell>

                  <Cell $tiny>
                    <Button
                      aria-label={translate("Remove attribute")}
                      tabIndex={-1}
                      onClick={() => {
                        updateValue(
                          deleteAttribute(index, currentTab, attributes),
                        );
                        setActiveCell(Math.max(index - 1, 0), 0);
                      }}
                    >
                      <CrossIcon />
                    </Button>
                  </Cell>
                </Row>
              ))}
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
