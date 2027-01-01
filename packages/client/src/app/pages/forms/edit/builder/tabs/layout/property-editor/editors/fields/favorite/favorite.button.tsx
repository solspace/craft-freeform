import type { Field } from "@editor/store/slices/layout/fields";
import { useEscapeStack } from "@ff-client/contexts/escape/escape.context";
import { useClickOutside } from "@ff-client/hooks/use-click-outside";
import { useFieldType } from "@ff-client/queries/field-types";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { createElement, useEffect, useId, useRef, useState } from "react";

import { FavoriteForm } from "./favorite.form";
import { useFavoritesMutation } from "./favorite.queries";
import { Button, FavoriteButtonWrapper, PopUpWrapper } from "./favorite.styles";

type Props = {
  field: Field;
};

export const FavoriteButton: React.FC<Props> = ({ field }) => {
  const type = useFieldType(field?.typeClass);

  const mutation = useFavoritesMutation();

  const [active, setActive] = useState(false);
  const [hasOpened, setHasOpened] = useState(false);
  const trigger = useRef<HTMLButtonElement>(null);
  const popupId = useId();

  // biome-ignore lint/correctness/useExhaustiveDependencies: Reset the popup and mutation when the selected field changes.
  useEffect(() => {
    setActive(false);
    mutation.reset();
  }, [field?.uid, mutation.reset]);

  const ref = useClickOutside<HTMLDivElement>({
    callback: () => setActive(false),
    isEnabled: active,
  });

  useEscapeStack(() => {
    setActive(false);
    trigger.current?.focus({ preventScroll: true });
  }, active);

  if (
    !field?.uid ||
    !type ||
    type.type === "group" ||
    type.type === "repeater"
  ) {
    return null;
  }

  return (
    <FavoriteButtonWrapper ref={ref}>
      <Button
        ref={trigger}
        type="button"
        aria-label={translate("Create a favorite")}
        aria-expanded={active}
        aria-haspopup="dialog"
        aria-controls={hasOpened ? popupId : undefined}
        data-saved={mutation.isSuccess}
        onClick={() => {
          setHasOpened(true);
          setActive((open) => !open);
        }}
      >
        {createElement("craft-icon", {
          name: "heart",
          variant: "light",
          "aria-hidden": "true",
        })}
        {createElement("craft-icon", {
          name: "heart",
          variant: "solid",
          "aria-hidden": "true",
        })}
      </Button>
      {hasOpened && (
        <PopUpWrapper
          id={popupId}
          role="dialog"
          aria-label={translate("Create a favorite")}
          hidden={!active}
        >
          <FavoriteForm
            id={`${popupId}-name`}
            active={active}
            field={field}
            type={type}
            mutation={mutation}
          />
        </PopUpWrapper>
      )}
    </FavoriteButtonWrapper>
  );
};
