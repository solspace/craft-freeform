import type * as ControlTypes from "@components/form-controls";
import { FormComponent } from "@components/form-controls";
import config from "@config/freeform/freeform.config";
import type { Page } from "@editor/builder/types/layout";
import { useAppDispatch, useAppSelector } from "@editor/store";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { pageActions } from "@editor/store/slices/layout/pages";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import type { GenericValue, Property } from "@ff-client/types/properties";
import type React from "react";

type Props = {
  property: Property;
  page: Page;
};

export const PageComponent: React.FC<Props> = ({ property, page }) => {
  const dispatch = useAppDispatch();
  const errors = useAppSelector(formSelectors.errors);
  const { getTranslation, updateTranslation } = useTranslations(page);

  const handle = property.handle;

  const updateValue: ControlTypes.UpdateValue<GenericValue> = (value) => {
    if (!updateTranslation(handle, value)) {
      dispatch(pageActions.editButtons({ uid: page.uid, key: handle, value }));
    }
  };

  const value = page.buttons?.[handle as keyof typeof page.buttons];
  const translatedValue =
    typeof value === "string" ? getTranslation(handle, value) : value;
  const isSaveRedirect = handle === "saveRedirectUrl";
  const reviewParams = new URLSearchParams(window.location.search);
  const focusReview =
    isSaveRedirect &&
    reviewParams.get("ffPage") === page.uid &&
    reviewParams.get("ffFocus") === handle;
  const displayedValue =
    isSaveRedirect && typeof translatedValue === "string"
      ? translatedValue.replaceAll("{#freeform:basic#}", "")
      : translatedValue;
  const readOnly =
    isSaveRedirect &&
    !config.metadata.freeform.canEditAdvancedRedirectTwig &&
    typeof translatedValue === "string" &&
    !translatedValue.includes("{#freeform:basic#}") &&
    /\{[{%#]|\{\s*\w+[^{}]*\}/.test(
      translatedValue.replace(
        /\{\{\s*(?:object\.)?(?:token|key|form\.handle)\s*\}\}|\{\s*(?:object\.)?(?:token|key|form\.handle)\s*\}/g,
        "",
      ),
    );

  return (
    <FormComponent
      autoFocus={focusReview}
      value={displayedValue}
      property={
        readOnly
          ? {
              ...property,
              flags: [...(property.flags ?? []), "as-readonly-in-instance"],
            }
          : property
      }
      updateValue={updateValue}
      context={page}
      errors={
        isSaveRedirect ? errors?.[`page:${page.uid}`]?.[handle] : undefined
      }
    />
  );
};
