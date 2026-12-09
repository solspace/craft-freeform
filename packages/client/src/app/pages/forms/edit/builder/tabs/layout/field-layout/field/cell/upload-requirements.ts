import type {
  FieldType,
  PropertyValueCollection,
} from "@ff-client/types/fields";
import { PropertyType } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";

const kindNames: Record<string, [string, string]> = {
  image: ["image", "images"],
  pdf: ["PDF", "PDFs"],
  audio: ["audio file", "audio files"],
  video: ["video", "videos"],
};

export const getUploadRequirements = (
  type: FieldType | undefined,
  properties: PropertyValueCollection,
): string => {
  if (
    !properties.showUploadRequirements ||
    !type ||
    !["file", "file-dnd"].includes(type.type)
  ) {
    return "";
  }

  const fieldKinds = type.properties.find(
    (property) => property.handle === "fileKinds",
  );
  const options =
    fieldKinds?.type === PropertyType.Checkboxes ? fieldKinds.options : [];
  const kinds: string[] = properties.fileKinds ?? [];
  const count = Math.max(1, Number(properties.fileCount) || 1);
  const single = count === 1;
  const knownKinds = kinds.every((kind) => Object.hasOwn(kindNames, kind));
  const names = kinds.flatMap((kind): string | string[] => {
    const option = options.find(
      (option) => "value" in option && option.value === kind,
    );
    if (option) {
      return Object.hasOwn(kindNames, kind)
        ? translate(kindNames[kind][single ? 0 : 1])
        : option.label;
    }

    return [];
  });
  const types =
    names.length > 1
      ? translate("{first} or {last}", {
          first: names.slice(0, -1).join(", "),
          last: names[names.length - 1],
        })
      : names[0];

  const locale = document.documentElement.lang || undefined;
  const formatNumber = new Intl.NumberFormat(locale, {
    maximumFractionDigits: 2,
  });
  const kilobytes = Number(properties.maxFileSizeKB) || 2048;
  const size =
    kilobytes >= 1024 && kilobytes % 256 === 0
      ? translate("{size} MB", { size: formatNumber.format(kilobytes / 1024) })
      : translate("{size} KB", { size: formatNumber.format(kilobytes) });

  if (types && knownKinds) {
    return single
      ? translate("Upload one {types} up to {size}.", { types, size })
      : translate("Upload up to {count} {types}, {size} each.", {
          count: formatNumber.format(count),
          types,
          size,
        });
  }

  const requirements = single
    ? translate("Upload one file up to {size}.", { size })
    : translate("Upload up to {count} files, {size} each.", {
        count: formatNumber.format(count),
        size,
      });

  return types
    ? `${requirements} ${translate("Accepted formats are {types}.", { types })}`
    : requirements;
};
