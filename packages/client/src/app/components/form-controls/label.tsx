import { useModal } from "@components/modals/modal.context";
import { InlineIcon } from "@ff-client/assets/icons/inline-icon";
import { colors } from "@ff-client/styles/variables";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import TranslateIcon from "@ff-icons/translate.icon";
import type React from "react";
import {
  Label,
  LabelText,
  ReadOnlyBadge,
  RequiredStar,
  TranslateIconWrapper,
} from "./label.styles";
import { TwigLock } from "./twig-read-only";

type Props = {
  label: string;
  handle: string;
  required?: boolean;
  translatable?: boolean;
  hasTranslation?: boolean;
  isEncrypted?: boolean;
  adminSensitive?: boolean;
  showReadOnlyBadge?: boolean;
  removeTranslation?: () => void;
};

const FormLabel: React.FC<Props> = ({
  label,
  handle,
  required,
  translatable,
  hasTranslation,
  isEncrypted,
  adminSensitive,
  showReadOnlyBadge,
  removeTranslation,
}) => {
  const { confirmDelete } = useModal();
  if (!label) {
    return null;
  }

  return (
    <Label className={classes(required && "is-required")} htmlFor={handle}>
      <LabelText>{translate(label)}</LabelText>
      {adminSensitive && (
        <span className="ff-admin-toggle-label">{translate("Admin only")}</span>
      )}
      {required && <RequiredStar />}
      {showReadOnlyBadge && (
        <ReadOnlyBadge>
          <TwigLock />
          {translate("Read Only")}
        </ReadOnlyBadge>
      )}
      {isEncrypted && (
        <InlineIcon
          name="shield"
          style={{ color: colors.blue500 }}
          title={translate("This field is encrypted.")}
        />
      )}
      {translatable && (
        <TranslateIconWrapper
          className={classes(hasTranslation && "active")}
          title={
            hasTranslation && removeTranslation
              ? translate("Remove translation")
              : undefined
          }
          onClick={(event) => {
            if (!hasTranslation || !removeTranslation) return;
            event.preventDefault();
            event.stopPropagation();
            confirmDelete({
              title: translate("Remove translation?"),
              message: translate(
                "Are you sure you want to remove the translation?",
              ),
              confirmLabel: translate("Remove translation"),
              onConfirm: removeTranslation,
            });
          }}
        >
          <TranslateIcon />
        </TranslateIconWrapper>
      )}
    </Label>
  );
};

export default FormLabel;
