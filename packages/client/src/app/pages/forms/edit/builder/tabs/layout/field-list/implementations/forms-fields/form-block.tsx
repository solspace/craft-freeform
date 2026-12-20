import { Search } from "@editor/store/slices/search";
import { searchSelectors } from "@editor/store/slices/search/search.selectors";
import { useFieldTypeSearch } from "@ff-client/queries/field-types";
import type { FieldForm } from "@ff-client/types/fields";
import classes from "@ff-client/utils/classes";
import type React from "react";
import { useState } from "react";
import { useSelector } from "react-redux";

import { List } from "../../field-group/field-group.styles";

import ChevronIcon from "./chevron";
import { FieldItem } from "./field-item";
import { useFormBlockAnimations } from "./form-block.animations";
import {
  ExpandedState,
  FieldListContainer,
  FormBlockWrapper,
  FormName,
  FormTitle,
} from "./form-block.styles";

type Props = {
  form: FieldForm;
};

export const FormBlock: React.FC<Props> = ({ form }) => {
  const [expanded, setExpanded] = useState(false);
  const searchQuery = useSelector(searchSelectors.query(Search.Fields));
  const findType = useFieldTypeSearch();

  const isOpen = expanded || searchQuery.length > 0;

  const animation = useFormBlockAnimations(isOpen);

  if (!form.fields.length) {
    return null;
  }

  return (
    <FormBlockWrapper className={classes(isOpen && "open")}>
      <FormTitle
        type="button"
        aria-expanded={isOpen}
        onClick={() => setExpanded(!expanded)}
      >
        <FormName>{form.name}</FormName>

        <ExpandedState aria-hidden="true">
          <ChevronIcon />
        </ExpandedState>
      </FormTitle>
      <FieldListContainer style={animation}>
        <List>
          {isOpen &&
            form.fields.map((field) => {
              const fieldType = findType(field.typeClass);
              if (!fieldType) {
                return null;
              }

              if (!fieldType?.visible) {
                return null;
              }

              return <FieldItem key={field.id} field={field} />;
            })}
        </List>
      </FieldListContainer>
    </FormBlockWrapper>
  );
};
