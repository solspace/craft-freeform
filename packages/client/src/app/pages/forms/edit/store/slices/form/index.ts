import { saveCompleted } from "@editor/store/history";
import type { FormSettingNamespace } from "@ff-client/types/forms";
import { generateUuid } from "@ff-client/utils/uuid";
import type { PayloadAction } from "@reduxjs/toolkit";
import { createSlice } from "@reduxjs/toolkit";

import "./form.persistence";
import "./form-monitor.persistence";

import type {
  FormErrors,
  FormState,
  ModifyProps,
  UpdateProps,
} from "./form.types";

const initialState: FormState = {
  id: null,
  uid: generateUuid(),
  type: "Solspace\\Freeform\\Form\\Types\\Regular",
  name: "Create a new Form",
  handle: "newForm",
  isNew: true,
  settings: {},
  errors: {},
  dateArchived: null,
  formMonitor: {
    enabled: false,
  },
};

export const formSlice = createSlice({
  name: "form",
  initialState,
  reducers: {
    update: (state, { payload }: PayloadAction<UpdateProps>) => {
      Object.assign(state, payload);
    },
    setInitialSettings: (
      state,
      action: PayloadAction<FormSettingNamespace[]>,
    ) => {
      if (Object.entries(state.settings).length > 0) return;

      for (const namespace of action.payload) {
        state.settings[namespace.handle] = {
          namespaceType: "settings",
          namespace: namespace.handle,
        };
        for (const property of namespace.properties) {
          state.settings[namespace.handle][property.handle] = property.value;
        }
      }

      state.settings.general.name = state.name;
      state.settings.general.handle = state.handle;
    },
    modifySettings: (state, { payload }: PayloadAction<ModifyProps>) => {
      const { namespace, key, value } = payload;

      if (!state.settings[namespace]) {
        state.settings[namespace] = {
          namespaceType: "settings",
          namespace: namespace,
        };
      }

      state.settings[namespace][key] = value;
    },
    removeError: (state, { payload }: PayloadAction<string>) => {
      delete state.errors[payload];
    },
    setErrors: (state, { payload }: PayloadAction<FormErrors>) => {
      state.errors = payload;
    },
    clearErrors: (state) => {
      state.errors = undefined;
    },
  },
  extraReducers: (builder) => {
    builder.addCase(saveCompleted, (state, { payload }) => {
      const { submitted, returnUrlSettings } = payload;
      const currentBehavior = state.settings.behavior;
      const submittedBehavior = submitted.form.settings.behavior;
      if (
        !returnUrlSettings ||
        !currentBehavior ||
        !submittedBehavior ||
        state.uid !== submitted.form.uid ||
        currentBehavior.successBehavior !== submittedBehavior.successBehavior
      ) {
        return;
      }

      for (const key of [
        "returnUrl",
        "returnUrlAllowedOrigins",
        "allowAdvancedReturnUrlTwig",
      ] as const) {
        if (currentBehavior[key] === submittedBehavior[key]) {
          currentBehavior[key] = returnUrlSettings[key];
        }
      }
    });
  },
});

const { actions } = formSlice;

export { actions as formActions };

export default formSlice.reducer;
