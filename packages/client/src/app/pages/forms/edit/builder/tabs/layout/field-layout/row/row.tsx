import type { Row as RowType } from "@editor/builder/types/layout";
import { useAppSelector } from "@editor/store";
import type { Field as FieldType } from "@editor/store/slices/layout/fields";
import { fieldSelectors } from "@editor/store/slices/layout/fields/fields.selectors";
import { useDimensionsObserver } from "@ff-client/hooks/use-height-animation";
import type React from "react";
import type { RefObject } from "react";
import { memo } from "react";
import { shallowEqual } from "react-redux";

import { Field } from "../field/field";
import { FieldDragPlaceholder } from "../field/field.placeholder";

import { usePlaceholderAnimation, useRowAnimation } from "./row.animations";
import { useRowDrop } from "./row.drop";
import { useRowFieldDrop } from "./row.field-drop";
import {
  DropZone,
  DropZoneAnimation,
  RowFieldsContainer,
  RowWrapper,
} from "./row.styles";

type Props = {
  row: RowType;
};

const Row: React.FC<Props> = memo(({ row }) => {
  const fields: FieldType[] = useAppSelector(
    (state) => fieldSelectors.inRow(state, row.uid),
    shallowEqual,
  );

  const { ref: wrapperRef, dimensions } =
    useDimensionsObserver<HTMLDivElement>();

  const width = dimensions.width;

  const { ref: rowDropRef, isOver: isOverRow } = useRowDrop(row);
  const placeholderAnimation = usePlaceholderAnimation(isOverRow);
  const rowAnimation = useRowAnimation(isOverRow);

  const {
    ref: fieldDropRef,
    isOver,
    isCurrentRow,
    isDraggingField,
    dragFieldIndex,
    hoverPosition,
    fieldWidth,
  } = useRowFieldDrop(wrapperRef, row, fields.length, width);

  const ref = fieldDropRef(wrapperRef) as unknown as RefObject<HTMLDivElement>;

  return (
    <RowWrapper ref={ref}>
      <DropZone
        ref={(el) => {
          rowDropRef(el);
        }}
      >
        <DropZoneAnimation style={placeholderAnimation} />
      </DropZone>
      <RowFieldsContainer style={rowAnimation}>
        <FieldDragPlaceholder
          isActive={isOver}
          hoverPosition={hoverPosition}
          fieldWidth={fieldWidth}
        />
        {fields.map((field, idx) => (
          <Field
            field={field}
            row={row}
            isOver={isOver}
            hoverPosition={hoverPosition}
            isCurrentRow={isCurrentRow}
            isDraggingField={isDraggingField}
            dragFieldIndex={dragFieldIndex}
            index={idx}
            key={field.uid}
            width={fieldWidth || Math.floor(width / Math.max(1, fields.length))}
          />
        ))}
      </RowFieldsContainer>
    </RowWrapper>
  );
});

Row.displayName = "Row";

export { Row };
