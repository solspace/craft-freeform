import type { Row as RowType } from "@editor/builder/types/layout";
import { useAppSelector } from "@editor/store";
import { fieldSelectors } from "@editor/store/slices/layout/fields/fields.selectors";
import type React from "react";
import { shallowEqual } from "react-redux";

import { Field } from "../field/field";

import { RowWrapper } from "./row.styles";

type Props = {
  row: RowType;
};

export const Row: React.FC<Props> = ({ row }) => {
  const fields = useAppSelector(
    (state) => fieldSelectors.inRow(state, row.uid),
    shallowEqual,
  );

  return (
    <RowWrapper>
      {fields.map((field) => (
        <Field key={field.uid} field={field} />
      ))}
    </RowWrapper>
  );
};
