import type { AppDispatch, RootState } from "@editor/store";
import type { APIError } from "@ff-client/types/api";
import type { GenericValue } from "@ff-client/types/properties";
import type { AxiosResponse } from "axios";
import axios from "axios";
import type { Middleware } from "redux";
import { save } from "../actions/form";
import { saveCompleted, saveFailed, saveStarted } from "../history";
import { contextActions, State } from "../slices/context";
import PubSub from "./pubsub";

export const TOPIC_SAVE = Symbol("form.save");
export const TOPIC_ERRORS = Symbol("form.save.errors");
export const TOPIC_CREATED = Symbol("form.save.crated");
export const TOPIC_UPDATED = Symbol("form.save.updated");
export const TOPIC_UPSERTED = Symbol("form.save.upserted");

type WithStateAndDispatch = {
  readonly getState: () => RootState;
  readonly dispatch: AppDispatch;
};

type SaveData = WithStateAndDispatch & {
  persist: Record<string, GenericValue>;
};

type ErrorData = WithStateAndDispatch & { response: APIError };
type CreateData = WithStateAndDispatch & {
  response: AxiosResponse;
};

type SaveResult = ReturnType<typeof saveCompleted>["payload"];

export type SaveSubscriber = (message: string | symbol, data: SaveData) => void;
export type ErrorsSubscriber = (
  message: string | symbol,
  data: ErrorData,
) => void;
export type CreatedSubscriber = (
  message: string | symbol,
  data: CreateData,
) => void;
export type UpdatedSubscriber = CreatedSubscriber;

PubSub.clearAllSubscriptions();

const publishErrors = (
  getState: () => RootState,
  dispatch: AppDispatch,
  response: APIError,
): void => {
  PubSub.publish(TOPIC_ERRORS, {
    getState,
    dispatch,
    response,
  } as ErrorData);

  dispatch(contextActions.setState(State.Idle));
};

const publishSaved = (
  getState: () => RootState,
  dispatch: AppDispatch,
  response: AxiosResponse<{
    returnUrlSettings?: SaveResult["returnUrlSettings"];
  }>,
  submitted: SaveResult["submitted"],
): void => {
  dispatch(
    saveCompleted({
      submitted,
      returnUrlSettings: response.data?.returnUrlSettings,
    }),
  );
  const data: CreateData = { getState, dispatch, response };
  PubSub.publish(submitted.form.id ? TOPIC_UPDATED : TOPIC_CREATED, data);
  PubSub.publish(TOPIC_UPSERTED, data);
  dispatch(contextActions.setState(State.Idle));
};

export const statePersistMiddleware: Middleware = (store) => {
  const dispatch = store.dispatch as AppDispatch;
  const getState = store.getState as () => RootState;
  let pending: SaveResult["submitted"] | undefined;

  return (next) => (action) => {
    if (!action) return;

    const result = next(action);
    const { form, integrations } = getState();
    if (pending && pending.form.uid !== form.uid) {
      pending = undefined;
      dispatch(contextActions.setState(State.Idle));
    }
    if (!save.match(action) || pending) return result;

    const submitted = { form, integrations };
    pending = submitted;
    dispatch(saveStarted());
    dispatch(contextActions.setState(State.Processing));

    const data: SaveData = { getState, dispatch, persist: {} };
    PubSub.publish(TOPIC_SAVE, data);

    const url = form.id ? `/api/forms/${form.id}` : "/api/forms";
    axios.post(url, data.persist).then(
      (response) => {
        if (pending !== submitted) return;
        pending = undefined;
        publishSaved(getState, dispatch, response, submitted);
      },
      (error: APIError) => {
        if (pending !== submitted) return;
        pending = undefined;
        dispatch(saveFailed());
        publishErrors(getState, dispatch, error);
      },
    );

    return result;
  };
};
