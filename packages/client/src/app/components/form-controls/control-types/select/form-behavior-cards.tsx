import { ChoiceCards } from "@components/elements/choice-cards/choice-cards";
import { builderOptionIcons } from "@ff-client/utils/builder-option-icons";
import translate from "@ff-client/utils/translations";
import styled from "styled-components";
import type { Choice } from "./choice-buttons";

const details: Record<string, { label: string; instructions: string }> = {
  reload: {
    label: "Reload form",
    instructions:
      "Show a success banner and reset the form for another submission.",
  },
  "load-success-template": {
    label: "Success template",
    instructions:
      "Replace the form with the selected success template after submission.",
  },
  "redirect-return-url": {
    label: "Redirect to URL",
    instructions:
      "Send the visitor to the return URL after a successful submission.",
  },
  "redirect-entry": {
    label: "Redirect to entry",
    instructions:
      "Send the visitor to the selected Craft entry after submission.",
  },
  no_limit: {
    label: "No restrictions",
    instructions: "Allow anyone to submit as often as they like.",
  },
  no_limit_logged_in_users_only: {
    label: "Login required",
    instructions: "Require a login, with no limit on repeat submissions.",
  },
  limit_once_per_logged_in_user_only: {
    label: "Once per user",
    instructions: "Require a login and allow one submission per user.",
  },
  limit_once_per_email: {
    label: "Once per email",
    instructions: "Allow one submission per email address.",
  },
  limit_once_per_user_or_cookie: {
    label: "User or cookie",
    instructions:
      "Check the user account or browser cookie for repeat submissions.",
  },
  limit_once_per_user_or_ip_or_cookie: {
    label: "User, IP, or cookie",
    instructions:
      "Check the user account, IP address, or browser cookie for repeat submissions.",
  },
};

export function FormBehaviorCards({
  label,
  value,
  options,
  disabled,
  onChange,
}: {
  label: string;
  value: unknown;
  options: Choice[];
  disabled?: boolean;
  onChange: (value: string) => void;
}) {
  return (
    <CardLayout>
      <ChoiceCards
        label={label}
        value={typeof value === "string" ? value : ""}
        disabled={disabled}
        onChange={onChange}
        options={options.map((option) => ({
          ...option,
          label: details[option.value]
            ? translate(details[option.value].label)
            : option.label,
          instructions: details[option.value]
            ? translate(details[option.value].instructions)
            : undefined,
          icon: builderOptionIcons[option.value] ? (
            <svg
              aria-hidden="true"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.75"
              strokeLinecap="round"
              strokeLinejoin="round"
            >
              {builderOptionIcons[option.value].map(({ d, strokeWidth }) => (
                <path key={d} d={d} strokeWidth={strokeWidth} />
              ))}
            </svg>
          ) : undefined,
        }))}
      />
    </CardLayout>
  );
}

const CardLayout = styled.div`
  container-type: inline-size;
  width: 100%;
  max-width: 1100px;

  .ff-choice-cards { display: grid; grid-template-columns: minmax(0, 1fr); }
  .ff-choice-card {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 16px;
    grid-template-rows: auto 1fr;
    align-content: start;
    column-gap: 12px;
    row-gap: 8px;
    width: auto;
    max-width: none;
  }
  .ff-choice-card input {
    position: static;
    grid-column: 2;
    grid-row: 1;
    align-self: center;
  }
  .choice-heading {
    grid-column: 1;
    grid-row: 1;
    flex-wrap: nowrap;
    min-height: 28px;
    padding-inline-end: 0;
  }
  .choice-heading > span:last-child { min-width: 0; }
  .choice-icon { width: 28px; height: 28px; flex: 0 0 28px; border-radius: 6px; background: var(--c-color-neutral-fill-quiet); }
  .ff-choice-card:has(input:checked) .choice-icon { background: transparent; }
  .choice-icon svg { width: 18px; height: 18px; }
  .ff-choice-card > span:last-child { grid-column: 1 / -1; grid-row: 2; }
  .choice-detail-heading:empty { display: none; }
  .choice-instructions { margin-top: 0; }

  @container (min-width: 540px) {
    .ff-choice-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @container (min-width: 850px) {
    .ff-choice-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .ff-choice-cards[data-choice-count="4"] { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @container (min-width: 1000px) {
    .ff-choice-cards[data-choice-count="4"] { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  }
`;
