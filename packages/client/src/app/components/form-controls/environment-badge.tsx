import translate from "@ff-client/utils/translations";
import { createElement, useId } from "react";

export const EnvironmentBadge = ({
  boolean = false,
}: {
  boolean?: boolean;
}) => {
  const helpId = useId();
  const help = translate(
    boolean
      ? "Choose an environment variable with a boolean value: yes/no, true/false, on/off, or 0/1."
      : "Type $ to choose an environment variable.",
  );

  return (
    <>
      {createElement(
        "craft-tooltip",
        {
          class: "freeform-env-tooltip",
          text: help,
          placement: "top",
          "max-width": "260px",
        },
        <button
          type="button"
          className="freeform-env-badge"
          aria-label={translate("Environment variable support")}
          aria-describedby={helpId}
        >
          .ENV
        </button>,
      )}
      <span id={helpId} className="visually-hidden">
        {help}
      </span>
    </>
  );
};
