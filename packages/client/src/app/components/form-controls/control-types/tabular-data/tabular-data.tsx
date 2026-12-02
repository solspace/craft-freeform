import { Control } from "@components/form-controls/control";
import { PreviewableComponent } from "@components/form-controls/preview/previewable-component";
import {
  StarterListActions,
  StarterListAddIcon,
} from "@components/form-controls/starter-list-actions";
import type { ControlType } from "@components/form-controls/types";
import type { TabularDataProperty } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import type React from "react";

import { TabularDataEditor } from "./tabular-data.editor";
import { addRow, appendSampleRows, cleanRows } from "./tabular-data.operations";
import { TabularDataPreview } from "./tabular-data.preview";

const Matrix: React.FC<ControlType<TabularDataProperty>> = ({
  value,
  property,
  errors,
  updateValue,
  context,
}) => {
  const { configuration, sampleRows, sampleLabel } = property;
  const withSamples = sampleRows && appendSampleRows(value, sampleRows);

  return (
    <Control
      property={property}
      errors={errors}
      context={context}
      extraContent={
        sampleLabel && withSamples ? (
          <StarterListActions>
            <button
              type="button"
              className="btn small"
              disabled={property.disabled || withSamples === value}
              onClick={() => updateValue(withSamples)}
            >
              <StarterListAddIcon />
              <span>{translate(sampleLabel)}</span>
            </button>
          </StarterListActions>
        ) : undefined
      }
    >
      <PreviewableComponent
        preview={
          <TabularDataPreview configuration={configuration} values={value} />
        }
        onAfterEdit={() => updateValue(cleanRows(value))}
        onEdit={() => {
          if (!value.length) {
            updateValue(addRow(value, configuration, 0));
          }
        }}
      >
        <TabularDataEditor
          configuration={configuration}
          values={value}
          updateValue={updateValue}
          property={property}
          context={context}
        />
      </PreviewableComponent>
    </Control>
  );
};

export default Matrix;
