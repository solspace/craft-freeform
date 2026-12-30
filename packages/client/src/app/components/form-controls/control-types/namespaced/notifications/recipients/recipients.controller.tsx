import { Tooltip } from "@components/elements/tooltip/tooltip";
import { useCellNavigation } from "@components/form-controls/hooks/use-cell-navigation";
import { useTwigWarnings } from "@components/form-controls/twig-warnings";
import CrossIcon from "@ff-client/assets/icons/delete";
import { useCodeblockText } from "@ff-client/hooks/use-codeblock-text";
import type { Recipient } from "@ff-client/types/notifications";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import React, { useId } from "react";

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
  RecipientItem,
  RecipientList,
  RecipientWrapper,
  WarningButton,
} from "./recipients.styles";

const RecipientTwigIndicator = ({ source }: { source: string }) => {
  const warnings = useTwigWarnings(source, "sandbox");
  const message = warnings.map(({ message }) => message).join(" ");
  const content = useCodeblockText(message);
  const descriptionId = useId();

  return (
    <Icon data-ff-twig-warning={message ? "" : undefined}>
      {message ? (
        <>
          <Tooltip title={content} theme="light" arrow>
            <WarningButton
              type="button"
              aria-label={translate("Twig warning")}
              aria-describedby={descriptionId}
            >
              <span aria-hidden="true">alert</span>
            </WarningButton>
          </Tooltip>
          <span id={descriptionId} className="visually-hidden">
            {message.replaceAll("`", "")}
          </span>
        </>
      ) : (
        <MailIcon />
      )}
    </Icon>
  );
};

type Props = {
  value: Recipient[];
  onChange: (value: Recipient[]) => void;
};

const RecipientsController: React.FC<Props> = React.memo(
  ({ value, onChange }) => {
    const { activeCell, setActiveCell, setCellRef, keyPressHandler } =
      useCellNavigation(value.length, 1);

    const addCell = (): void => {
      setActiveCell(value.length, 0);
      onChange(addRecipient(value));
    };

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
                className={classes("text", "fullwidth", "code")}
                placeholder="john.doe@example.com"
                onClick={() => addCell()}
                onFocus={() => addCell()}
              />
            </RecipientItem>
          )}
          {value?.map((recipient, index) => (
            <RecipientItem key={index}>
              <RecipientTwigIndicator source={recipient.email} />
              <EmailInput
                type="text"
                data-1p-ignore
                className={classes("text", "fullwidth", "code")}
                autoFocus={activeCell === `${index}:0`}
                ref={(element) => setCellRef(element, index, 0)}
                onFocus={() => setActiveCell(index, 0)}
                placeholder="john.doe@example.com"
                value={recipient.email}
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
                tabIndex={-1}
                onClick={() => {
                  onChange(removeRecipient(value, index));
                  setActiveCell(Math.max(index - 1, 0), 0);
                }}
              >
                <CrossIcon />
              </Button>
            </RecipientItem>
          ))}
        </RecipientWrapper>
        {value.length > 0 && (
          <AddRecipientButton label="Add a recipient" onClick={addCell} />
        )}
      </RecipientList>
    );
  },
);

RecipientsController.displayName = "RecipientsController";

export { RecipientsController };
