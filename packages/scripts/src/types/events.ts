import type Freeform from "@components/front-end/plugin/freeform";

// biome-ignore lint/suspicious/noConfusingVoidType: It is not confusing at all.
export type Callback = () => Promise<undefined | void | boolean>;

export type FreeformEvent = CustomEvent & {
  freeform: Freeform;
  form: HTMLFormElement;
  isBackButtonPressed?: boolean;
  addCallback: (callback: Callback, priority?: number) => void;
};

type AllTypes = string | number | boolean | null | undefined;
type GenericValue =
  | AllTypes
  | AllTypes[]
  | Record<string, AllTypes | AllTypes[]>;

type Action = {
  name: string;
  metadata: Record<string, string>;
};

export type FreeformResponse = {
  repeaterMissingItems?: Record<string, string[]>;
  success: boolean;
  finished: boolean;
  onSuccess: string;
  id: number;
  hash: string;
  values: Record<string, GenericValue>;
  errors: Record<string, string[]>;
  formErrors: string[];
  returnUrl?: string;
  submissionId?: number;
  submissionToken?: string;
  html: string;
  actions: string[];
  multipage: boolean;
  duplicate: boolean;
  freeform_payload: string;
  gtm?: {
    eligible: boolean;
    eventName: string;
    parameters: Record<string, string | number | boolean>;
  };
};

export type FreeformResponseWithToken = FreeformResponse & {
  storageToken: string;
  paymentUpdateRequired?: boolean;
};

export type FreeformResponseEvent = FreeformEvent & {
  response: FreeformResponse;
};

export type FreeformActionsEvent = FreeformResponseEvent & {
  actions: Action[];
};

export type StorageResponse = {
  token: string;
};
