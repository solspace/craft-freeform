import { useCellNavigation } from "@components/form-controls/hooks/use-cell-navigation";
import { TwigWarning } from "@components/form-controls/twig-warning";
import CrossIcon from "@ff-client/assets/icons/delete";
import type { Recipient } from "@ff-client/types/notifications";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import React from "react";

import MailIcon from "./mail-icon";
import {
  addRecipient,
  removeRecipient,
  updateRecipient,
} from "./recipients.operations";
import {
  AddRecipientButton,
  Button,
  EmailInput,
  Icon,
  InlineAddRecipientButton,
  RecipientItem,
  RecipientList,
  RecipientWrapper,
} from "./recipients.styles";

type Props = {
  value: Recipient[];
  onChange: (value: Recipient[]) => void;
  inlineAdd?: boolean;
};

const RecipientsController: React.FC<Props> = React.memo(
  ({ value, onChange, inlineAdd = false }) => {
    const { activeCell, setActiveCell, setCellRef, keyPressHandler } =
      useCellNavigation(value.length, 1);

    const addCell = (): void => {
      setActiveCell(value.length, 0);
      onChange(addRecipient(value));
    };

    const addButton = inlineAdd && (
      <InlineAddRecipientButton
        type="button"
        onClick={addCell}
        aria-label={translate("Add a recipient")}
      >
        {React.createElement("craft-icon", {
          name: "plus",
          "aria-hidden": true,
        })}
        {translate("Add")}
      </InlineAddRecipientButton>
    );

    return (
      <RecipientList>
        <RecipientWrapper>
          {!value.length && (
            <RecipientItem>
              <Icon>
                <MailIcon />
              </Icon>
              <EmailInput
                type="text"
                className={classes("fullwidth", "code")}
                placeholder="john.doe@example.com"
                onFocus={addCell}
              />
              {addButton}
            </RecipientItem>
          )}
          {value?.map((recipient, index) => (
            <RecipientItem key={index}>
              <Icon>
                <MailIcon />
              </Icon>
              <EmailInput
                type="text"
                data-1p-ignore
                className={classes("fullwidth", "code")}
                autoFocus={activeCell === `${index}:0`}
                ref={(element) => setCellRef(element, index, 0)}
                onFocus={() => setActiveCell(index, 0)}
                placeholder="john.doe@example.com"
                value={recipient.email.replaceAll("{#freeform:basic#}", "")}
                onKeyDown={keyPressHandler({
                  onEnter: ({ shiftKey }) => {
                    const next = shiftKey ? index + 1 : value.length;
                    setActiveCell(next, 0);
                    onChange(addRecipient(value, shiftKey ? index : undefined));
                  },
                  onDelete: () => {
                    onChange(removeRecipient(value, index));
                    setActiveCell(index - 1, 0);
                  },
                })}
                onChange={(event) =>
                  onChange(
                    updateRecipient(
                      index,
                      { ...recipient, email: event.target.value },
                      value,
                    ),
                  )
                }
              />

              <Button
                type="button"
                aria-label={translate("Remove")}
                onClick={() => {
                  onChange(removeRecipient(value, index));
                  setActiveCell(Math.max(index - 1, 0), 0);
                }}
              >
                <CrossIcon />
              </Button>
              {index === value.length - 1 && addButton}
            </RecipientItem>
          ))}
        </RecipientWrapper>
        {!inlineAdd && value.length > 0 && (
          <AddRecipientButton label="Add a recipient" onClick={addCell} />
        )}
        {value.map((recipient, index) => (
          <TwigWarning
            key={index}
            source={recipient.email}
            context="sandbox"
            field="recipients"
          />
        ))}
      </RecipientList>
    );
  },
);

RecipientsController.displayName = "RecipientsController";

export { RecipientsController };
