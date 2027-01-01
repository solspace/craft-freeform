import StringInput from "@components/form-controls/control-types/string/string";
import type { RootState } from "@editor/store";
import type { Field } from "@editor/store/slices/layout/fields";
import { useSiteContext } from "@ff-client/contexts/site/site.context";
import type { FieldType } from "@ff-client/types/fields";
import { PropertyType } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { createElement, useEffect, useState } from "react";
import { useSelector } from "react-redux";

import { ButtonContainer, FavoriteFormWrapper } from "./favorite.form.styles";
import type { FavoriteMutationResult } from "./favorite.queries";

type Props = {
  id: string;
  active: boolean;
  field: Field;
  type: FieldType;
  mutation: FavoriteMutationResult;
};

export const FavoriteForm: React.FC<Props> = ({
  id,
  active,
  field,
  type,
  mutation,
}) => {
  const [label, setLabel] = useState("");

  const { current: currentSite } = useSiteContext();
  const fieldTranslations = useSelector(
    (state: RootState) => state.translations?.[currentSite?.id]?.fields,
  );
  const translatedLabel =
    (fieldTranslations?.[field.uid]?.label as string | undefined) ??
    field.properties.label;

  // biome-ignore lint/correctness/useExhaustiveDependencies: We only want to reset the label when the field changes, not when the type changes
  useEffect(() => {
    setLabel(translatedLabel || type?.name || "");
  }, [field.uid, type?.name]);
  const messages = mutation.error?.errors?.favorites?.name;
  const errors = mutation.isError
    ? Array.isArray(messages) && messages.length
      ? (messages as string[])
      : [translate("Could not save the favorite. Try again.")]
    : undefined;
  const canSave = !!label.trim() && !mutation.isPending && !mutation.isSuccess;
  const save = (): void => {
    if (canSave) mutation.mutate({ label, field, type });
  };

  return (
    <FavoriteFormWrapper
      onKeyDown={(event) => {
        if (
          event.key === "Enter" &&
          event.target instanceof HTMLInputElement &&
          !event.nativeEvent.isComposing
        ) {
          event.preventDefault();
          event.stopPropagation();
          save();
        }
      }}
    >
      <div aria-live="polite">
        <StringInput
          property={{
            label: translate("Create a favorite"),
            handle: id,
            flags: mutation.isPending ? ["readonly"] : [],
            placeholder: translatedLabel,
            type: PropertyType.String,
          }}
          autoFocus={active && !mutation.isPending && !mutation.isSuccess}
          value={label}
          errors={errors}
          updateValue={(value) => {
            if (mutation.isSuccess || mutation.isError) mutation.reset();
            setLabel(value);
          }}
        />
      </div>

      <ButtonContainer>
        {createElement(
          "craft-button",
          {
            type: "button",
            variant: mutation.isSuccess ? "fill" : "primary",
            icon: mutation.isSuccess ? "check" : undefined,
            "aria-live": "polite",
            disabled: !canSave,
            loading: mutation.isPending,
            onClick: save,
          },
          translate(
            mutation.isSuccess
              ? "Saved!"
              : mutation.isPending
                ? "Saving"
                : "Favorite",
          ),
        )}
      </ButtonContainer>
    </FavoriteFormWrapper>
  );
};
