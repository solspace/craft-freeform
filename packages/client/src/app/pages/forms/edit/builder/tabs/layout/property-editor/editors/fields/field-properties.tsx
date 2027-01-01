import {
  RenderContextProvider,
  useRenderContext,
} from "@components/form-controls/context/render.context";
import { OpinionScaleProperty } from "@components/form-controls/opinion-scale";
import config from "@config/freeform/freeform.config";
import { SampleDataOptions } from "@editor/builder/sample-data/sample-data-options";
import { useAppDispatch } from "@editor/store";
import { contextActions } from "@editor/store/slices/context";
import { fieldSelectors } from "@editor/store/slices/layout/fields/fields.selectors";
import {
  useFetchFieldPropertySections,
  useFieldType,
} from "@ff-client/queries/field-types";
import type { Property } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import CloseIcon from "@ff-icons/actions/delete";
import DOMPurify from "dompurify";
import type React from "react";
import { useMemo } from "react";
import Skeleton from "react-loading-skeleton";
import { useSelector } from "react-redux";

import { SectionBlock } from "../../section-block";
import { SectionWrapper } from "../../section-block.styles";

import { FavoriteButton } from "./favorite/favorite.button";
import { FieldComponent } from "./field-component";
import {
  CloseFieldProperties,
  FieldPropertiesActions,
  FieldPropertiesHeader,
  FieldPropertiesWrapper,
  FieldTypeIcon,
} from "./field-properties.styles";

const sectionFilter = (handle: string) => (property: Property) =>
  property.section === handle;

export const FieldProperties: React.FC<{ uid: string }> = ({ uid }) => {
  const dispatch = useAppDispatch();
  const renderContext = useRenderContext();

  const { data: sections, isFetching } = useFetchFieldPropertySections();

  const field = useSelector(fieldSelectors.one(uid));
  const type = useFieldType(field?.typeClass);

  const sectionBlocks: React.ReactElement[] = useMemo(() => {
    const blocks: React.ReactElement[] = [];
    const sampleProperty = type?.properties.find(
      (property) => property.handle === "sampleData",
    );
    const sampleAction =
      type?.type === "opinion-scale" && sampleProperty ? (
        <FieldComponent
          field={field}
          type={type}
          property={sampleProperty}
          control={SampleDataOptions}
        />
      ) : undefined;
    sections?.forEach(({ handle, label, icon }, sectionIndex) => {
      const properties = type?.properties
        .filter(sectionFilter(handle))
        .filter((property) => property.visible);

      if (!properties?.length) {
        return;
      }

      blocks.push(
        <SectionBlock label={translate(label)} icon={icon} key={handle}>
          {properties.map((property, propertyIndex) => (
            <OpinionScaleProperty
              key={property.handle}
              typeClass={field.typeClass}
              property={property}
              properties={properties}
              labelAction={sampleAction}
              renderProperty={(item, control) => (
                <FieldComponent
                  autoFocus={sectionIndex === 0 && propertyIndex === 0}
                  field={field}
                  type={type}
                  property={item}
                  control={control}
                />
              )}
            />
          ))}
        </SectionBlock>,
      );
    });

    return blocks;
  }, [sections, type, field]);

  if (!field || !type) {
    return <FieldPropertiesWrapper />;
  }

  const loading = !sections && isFetching;

  return (
    <FieldPropertiesWrapper>
      <FieldPropertiesHeader>
        <h3 className="cp-h3">
          <span>{translate(type.name)}</span>
          <FieldTypeIcon
            aria-hidden="true"
            dangerouslySetInnerHTML={{ __html: DOMPurify.sanitize(type.icon) }}
          />
        </h3>
        <FieldPropertiesActions>
          {!loading && (
            <>
              {config.limitations.can("layout.favorite") && (
                <FavoriteButton field={field} />
              )}
              <CloseFieldProperties
                aria-label={translate("Close field properties")}
                onClick={() => dispatch(contextActions.unfocus())}
              >
                <CloseIcon />
              </CloseFieldProperties>
            </>
          )}
        </FieldPropertiesActions>
      </FieldPropertiesHeader>
      <RenderContextProvider
        {...renderContext}
        collapsibleInstructions={
          type.type === "datetime"
            ? type.properties
                .filter((property) => property.instructions)
                .map((property) => property.handle)
            : renderContext.collapsibleInstructions
        }
      >
        <SectionWrapper>
          {loading ? <Skeleton /> : sectionBlocks}
        </SectionWrapper>
      </RenderContextProvider>
    </FieldPropertiesWrapper>
  );
};
