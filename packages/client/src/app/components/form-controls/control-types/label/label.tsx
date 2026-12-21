import { FormErrorList } from "@components/form-controls/error-list";
import type { ControlType } from "@components/form-controls/types";
import type { LabelProperty } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useRef, useState } from "react";

import EditIcon from "./edit-icon";
import { useEditButtonAnimations } from "./label.animations";
import { EditableLabelWrapper, EditButton, LabelElement } from "./label.styles";

const Label: React.FC<ControlType<LabelProperty>> = ({
  value,
  property,
  errors,
  updateValue,
}) => {
  const [hover, setHover] = useState(false);
  const [edit, setEdit] = useState(false);
  const [focused, setFocused] = useState(false);
  const { handle } = property;

  const inputRef = useRef<HTMLInputElement>(null);

  const editButtonAnimation = useEditButtonAnimations(hover || focused);

  return (
    <EditableLabelWrapper className={classes(errors?.length > 0 && "errors")}>
      {edit && (
        <input
          id={handle}
          ref={inputRef}
          type="text"
          className="text fullwidth"
          value={value || ""}
          onChange={(event) => updateValue(event.target.value)}
          onBlur={() => setEdit(false)}
          onKeyDown={(event) => {
            if (event.key === "Enter") {
              setEdit(false);
            }
          }}
        />
      )}

      {!edit && (
        <LabelElement
          onClick={() => {
            setEdit(true);
            setFocused(false);
            setHover(false);
            setTimeout(() => {
              inputRef.current?.focus();
            }, 3);
          }}
          onMouseEnter={() => setHover(true)}
          onMouseLeave={() => setHover(false)}
        >
          <span>
            <span>{value}</span>
            <EditButton
              type="button"
              aria-label={translate("Edit {label}", { label: property.label })}
              onFocus={() => setFocused(true)}
              onBlur={() => setFocused(false)}
              style={editButtonAnimation}
            >
              <EditIcon />
            </EditButton>
          </span>
        </LabelElement>
      )}

      <FormErrorList errors={errors} />
    </EditableLabelWrapper>
  );
};

export default Label;
