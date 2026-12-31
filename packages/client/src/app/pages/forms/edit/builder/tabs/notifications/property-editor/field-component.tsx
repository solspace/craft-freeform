import type * as ControlTypes from "@components/form-controls";
import { FormComponent } from "@components/form-controls";
import { ReviewField } from "@components/form-controls/review-field";
import { useAppDispatch } from "@editor/store";
import { notificationActions } from "@editor/store/slices/notifications";
import type { Notification } from "@ff-client/types/notifications";
import type { GenericValue, Property } from "@ff-client/types/properties";
import type React from "react";

type Props = {
  notification: Notification;
  property: Property;
};

export const FieldComponent: React.FC<Props> = ({ notification, property }) => {
  const dispatch = useAppDispatch();

  const { uid } = notification;
  const { handle: key } = property;

  const updateValue: ControlTypes.UpdateValue<GenericValue> = (value) => {
    dispatch(notificationActions.modify({ uid, key, value }));
  };

  const value = notification?.[property.handle];

  const focus = new URLSearchParams(window.location.search).get("ffFocus");

  return (
    <ReviewField active={focus === property.handle}>
      <FormComponent
        value={value}
        property={property}
        updateValue={updateValue}
        errors={notification.errors?.[property.handle]}
        context={notification}
      />
    </ReviewField>
  );
};
