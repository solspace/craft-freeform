import type { ExtendedFormType } from "@ff-client/types/forms";
import { getTwigSource } from "@ff-client/utils/twig";

export const savedFieldValue = (
  savedForm: ExtendedFormType,
  fieldUid: string,
  property: string,
  translationSiteId?: number,
) => {
  const savedTranslation = translationSiteId
    ? savedForm.translations?.[translationSiteId]?.fields?.[fieldUid]
    : undefined;

  return savedTranslation && property in savedTranslation
    ? savedTranslation[property]
    : savedForm.layout.fields.find(({ uid }) => uid === fieldUid)?.properties?.[
        property
      ];
};

export const placeholderTwigChanged = (
  savedForm: ExtendedFormType | undefined,
  fieldUid: string,
  value: unknown,
  translationSiteId?: number,
): boolean => {
  if (!savedForm?.settings.general?.allowLegacyFieldAttributeTwig) {
    return false;
  }

  return (
    getTwigSource(
      savedFieldValue(savedForm, fieldUid, "placeholder", translationSiteId),
    ) !== getTwigSource(value)
  );
};

export const htmlTwigChangedLine = (
  savedForm: ExtendedFormType | undefined,
  fieldUid: string,
  value: unknown,
  twigEnabled: boolean,
  translationSiteId?: number,
): number | undefined => {
  if (!savedForm?.settings.general?.allowLegacyHtmlBlockTwig) {
    return undefined;
  }
  const savedField = savedForm.layout.fields.find(
    ({ uid }) => uid === fieldUid,
  );
  const original = savedFieldValue(
    savedForm,
    fieldUid,
    "content",
    translationSiteId,
  );
  const before = savedField?.properties?.twig ? getTwigSource(original) : "";
  const after = twigEnabled ? getTwigSource(value) : "";
  if (before === after) {
    return undefined;
  }

  const originalLines = String(original ?? "").split(/\r\n?|\n/);
  const lines = String(value ?? "").split(/\r\n?|\n/);
  const changed = lines.findIndex(
    (line, index) => line !== originalLines[index],
  );
  return changed === -1 ? lines.length : changed + 1;
};
