import PubSub from "@editor/store/middleware/pubsub";
import type {
  CreatedSubscriber,
  ErrorsSubscriber,
  SaveSubscriber,
  UpdatedSubscriber,
} from "@editor/store/middleware/state-persist";
import {
  TOPIC_CREATED,
  TOPIC_ERRORS,
  TOPIC_SAVE,
  TOPIC_UPSERTED,
} from "@editor/store/middleware/state-persist";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import { formActions } from ".";
import type { FormErrors } from "./form.types";

const persist: SaveSubscriber = (_, data) => {
  const { persist, getState } = data;

  const { id, uid, type, settings } = getState().form;

  persist.form = {
    id,
    uid,
    type,
    settings,
  };
};

const handleErrors: ErrorsSubscriber = (_, { dispatch, response }) => {
  const errors = response.errors?.form as FormErrors;
  const pageErrors = Object.fromEntries(
    Object.entries(response.errors?.pages ?? {}).map(([uid, fields]) => [
      `page:${uid}`,
      fields,
    ]),
  ) as FormErrors;
  dispatch(formActions.clearErrors());
  dispatch(formActions.setErrors({ ...errors, ...pageErrors }));

  const permissions = response.errors?.permissions as
    | { allowHeadlessAccess?: string[] }
    | undefined;
  const handleError =
    response.status === 403 ? errors?.general?.handle?.[0] : undefined;
  const headlessError = handleError ?? permissions?.allowHeadlessAccess?.[0];
  notifications.error(
    headlessError ?? translate("There were problems saving the form."),
  );
};

const handleUpsert: UpdatedSubscriber = (_, { dispatch }) => {
  dispatch(formActions.clearErrors());
  notifications.success(translate("Form saved successfully."));
};

const handleCreate: CreatedSubscriber = (_, { dispatch, response }) => {
  dispatch(formActions.update({ id: response.data.form.id }));
};

PubSub.subscribe(TOPIC_SAVE, persist);
PubSub.subscribe(TOPIC_ERRORS, handleErrors);
PubSub.subscribe(TOPIC_CREATED, handleCreate);
PubSub.subscribe(TOPIC_UPSERTED, handleUpsert);
