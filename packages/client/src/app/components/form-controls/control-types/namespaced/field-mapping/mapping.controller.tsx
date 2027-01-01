import { Dropdown } from "@components/elements/custom-dropdown/dropdown";
import { HelpText } from "@components/elements/help-text";
import { TwigWarning } from "@components/form-controls/twig-warning";
import { useAppSelector } from "@editor/store";
import {
  type FieldMapping,
  TargetFieldType,
} from "@ff-client/types/integrations";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useCallback, useMemo } from "react";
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
  sources: SourceFieldType[];
  mapping?: FieldMapping;
  query?: string;
  updateValue: (value: FieldMapping) => void;
};

export const FieldMappingController: React.FC<Props> = ({
  sources,
  mapping,
  query = "",
  updateValue,
}) => {
  const allowLegacyTwig = useAppSelector(
    (state) =>
      state.form?.settings?.general?.allowLegacyIntegrationMappingTwig === true,
  );
  const update = useCallback(
    (
      sourceId: string | number,
      type: TargetFieldType,
      value?: string,
    ): void => {
      updateValue({
        ...mapping,
        [sourceId]: {
          type,
          value: value || "",
        },
      });
    },
    [mapping, updateValue],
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

        return (
          <MappingWrapper key={source.id}>
            <SourceField className={classes(source.required && "required")}>
              <span>{source.label}</span>
            </SourceField>

            <TypeButtonGroup>
              {source.options && source.options.length > 0 && (
                <TypeButton
                  title={translate("Pre-defined options")}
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
                className={classes(
                  map.type === TargetFieldType.Custom && "active",
                )}
                onClick={() => update(source.id, TargetFieldType.Custom)}
              >
                <CustomIcon />
              </TypeButton>

              <TypeButton
                title={translate("Freeform field")}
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
                  className="text fullwidth code"
                  placeholder="e.g. {{ yourField }} {{ otherField }}"
                  value={(map?.value || "").replaceAll(
                    "{#freeform:basic#}",
                    "",
                  )}
                  onChange={(event) => {
                    update(
                      source.id,
                      TargetFieldType.Custom,
                      event.target.value,
                    );
                  }}
                />
              )}
              {map.type === TargetFieldType.Custom && !allowLegacyTwig && (
                <TwigWarning
                  source={map.value}
                  context="sandbox"
                  field="mapping"
                />
              )}
            </div>
          </MappingWrapper>
        );
      })}
    </MappingContainer>
  );
};
