import { Dropdown } from "@components/elements/custom-dropdown/dropdown";
import { HelpText } from "@components/elements/help-text";
import { FormErrorList } from "@components/form-controls/error-list";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import { TwigWarnings } from "@components/form-controls/twig-warnings";
import { useAppSelector } from "@editor/store";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import {
  type FieldMapping,
  TargetFieldType,
} from "@ff-client/types/integrations";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import { getTwigSource } from "@ff-client/utils/twig";
import type React from "react";
import { useCallback, useId, useMemo } from "react";
import { FieldSelect } from "./field-select";
import CustomIcon from "./icons/custom";
import ListIcon from "./icons/list";
import RelationIcon from "./icons/relation";
import {
  MappingContainer,
  MappingWrapper,
  SourceField,
  TwigInput,
  TypeButton,
  TypeButtonGroup,
} from "./mapping.styles";
import type { SourceField as SourceFieldType } from "./mapping.types";

type Props = {
  handle: string;
  sources: SourceFieldType[];
  mapping?: FieldMapping;
  savedMapping?: FieldMapping;
  checkBasicTwig?: boolean;
  lockedRows?: string[];
  rowErrors?: Record<string, string[]>;
  query?: string;
  updateValue: (value: FieldMapping) => void;
};

export const FieldMappingController: React.FC<Props> = ({
  handle,
  sources,
  mapping,
  savedMapping,
  checkBasicTwig,
  lockedRows,
  rowErrors,
  query = "",
  updateValue,
}) => {
  const errorIdPrefix = useId();
  const allowLegacyIntegrationMappingTwig = useAppSelector(
    formSelectors.settings.namespaces.one(
      "general",
      "allowLegacyIntegrationMappingTwig",
    ),
  );
  const update = useCallback(
    (
      sourceId: string | number,
      type: TargetFieldType,
      value?: string,
    ): void => {
      if (lockedRows?.includes(String(sourceId))) return;
      updateValue({
        ...mapping,
        [sourceId]: {
          type,
          value: value || "",
        },
      });
    },
    [mapping, updateValue, lockedRows],
  );

  const visibleSources = useMemo(() => {
    const searchQuery = query.trim().toLowerCase();
    if (!searchQuery) {
      return sources;
    }

    return sources.filter((source) =>
      source.label.toLowerCase().includes(searchQuery),
    );
  }, [sources, query]);

  if (!mapping) {
    return null;
  }

  return (
    <MappingContainer>
      {visibleSources.length === 0 && (
        <HelpText>{translate("No data present")}</HelpText>
      )}
      {visibleSources.map((source) => {
        const map = mapping[source.id] ?? {
          type: TargetFieldType.Relation,
          value: "",
        };
        const readOnly = lockedRows?.includes(String(source.id));
        const noticeId = readOnly
          ? `${errorIdPrefix}-lock-${source.id}`
          : undefined;
        const saved = savedMapping?.[source.id];
        const savedSource =
          saved?.type === TargetFieldType.Custom
            ? getTwigSource(saved.value)
            : "";
        const currentSource =
          map.type === TargetFieldType.Custom ? getTwigSource(map.value) : "";
        const checkBasicEdit = checkBasicTwig && savedSource !== currentSource;
        const errors = rowErrors?.[`${handle}.${source.id}`];
        const hasErrors = Boolean(errors?.length);
        const errorId = hasErrors ? `${errorIdPrefix}-${source.id}` : undefined;

        return (
          <MappingWrapper
            key={source.id}
            data-mapping-error={hasErrors || undefined}
          >
            <SourceField className={classes(source.required && "required")}>
              <span>{source.label}</span>
            </SourceField>

            <TypeButtonGroup>
              {source.options && source.options.length > 0 && (
                <TypeButton
                  title={translate("Pre-defined options")}
                  disabled={readOnly}
                  className={classes(
                    map.type === TargetFieldType.Preset && "active",
                  )}
                  onClick={() => update(source.id, TargetFieldType.Preset)}
                >
                  <ListIcon />
                </TypeButton>
              )}

              <TypeButton
                title={translate("Twig code")}
                disabled={readOnly}
                className={classes(
                  map.type === TargetFieldType.Custom && "active",
                )}
                onClick={() => update(source.id, TargetFieldType.Custom)}
              >
                <CustomIcon />
              </TypeButton>

              <TypeButton
                title={translate("Freeform field")}
                disabled={readOnly}
                className={classes(
                  map.type === TargetFieldType.Relation && "active",
                )}
                onClick={() => update(source.id, TargetFieldType.Relation)}
              >
                <RelationIcon />
              </TypeButton>
            </TypeButtonGroup>

            <div>
              {map.type === TargetFieldType.Preset && (
                <Dropdown
                  value={map?.value}
                  showValues
                  emptyOption={translate("Select an option")}
                  onChange={(fieldUid) => {
                    update(source.id, TargetFieldType.Preset, fieldUid);
                  }}
                  options={source.options!.map((opt) => ({
                    value: opt.key,
                    label: opt.label,
                  }))}
                />
              )}

              {map.type === TargetFieldType.Relation && (
                <FieldSelect
                  value={map?.value}
                  onChange={(fieldUid) => {
                    update(source.id, TargetFieldType.Relation, fieldUid);
                  }}
                />
              )}

              {map.type === TargetFieldType.Custom && (
                <TwigInput
                  type="text"
                  aria-label={source.label}
                  aria-invalid={hasErrors || undefined}
                  aria-describedby={noticeId ?? errorId}
                  readOnly={readOnly}
                  className={classes(
                    "text",
                    "fullwidth",
                    "code",
                    readOnly && "ff-twig-read-only-input",
                  )}
                  placeholder={translate("e.g. {example}", {
                    example: "{{ yourField }} {{ otherField }}",
                  })}
                  value={map?.value || ""}
                  onChange={(event) => {
                    update(
                      source.id,
                      TargetFieldType.Custom,
                      event.target.value,
                    );
                  }}
                />
              )}
              {readOnly ? (
                <TwigReadOnly id={noticeId} />
              ) : hasErrors ? (
                <FormErrorList id={errorId} errors={errors} />
              ) : (
                <TwigWarnings
                  source={currentSource}
                  context={
                    map.type !== TargetFieldType.Custom
                      ? undefined
                      : allowLegacyIntegrationMappingTwig && !checkBasicEdit
                        ? "isolated"
                        : "sandbox"
                  }
                />
              )}
            </div>
          </MappingWrapper>
        );
      })}
    </MappingContainer>
  );
};
