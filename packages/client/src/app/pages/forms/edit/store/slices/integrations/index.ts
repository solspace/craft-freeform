import { saveCompleted } from "@editor/store/history";
import type { FieldMapping, Integration } from "@ff-client/types/integrations";
import type { GenericValue } from "@ff-client/types/properties";
import type { PayloadAction } from "@reduxjs/toolkit";
import { createSlice } from "@reduxjs/toolkit";
import isEqual from "lodash/isEqual";

import "./integrations.persistence";

export type IntegrationEntry = {
  values: { [key: string]: GenericValue };
  errors?: { [key: string]: string[] };
  dirtyValues: { [key: string]: GenericValue };
} & Integration;

type IntegrationModificationPayload = {
  id: number;
  key: string;
  value: GenericValue;
};

const initialState: IntegrationEntry[] = [];

const findIntegration = (
  state: IntegrationEntry[],
  id: number,
): IntegrationEntry | undefined => {
  return state.find((item) => item.id === id);
};

export const integrationsSlice = createSlice({
  name: "integrations",
  initialState,
  reducers: {
    set: (state, action: PayloadAction<Integration[]>) => {
      state.length = 0;
      action.payload.forEach((integration) => {
        const values: { [key: string]: GenericValue } = {};
        integration.properties.forEach((prop) => {
          values[prop.handle] = prop.value;
        });

        state.push({
          dirtyValues: {},
          values,
          ...integration,
        });
      });
    },
    add: (state, action: PayloadAction<Integration[]>) => {
      action.payload.forEach((integration) => {
        const values: { [key: string]: GenericValue } = {};
        integration.properties.forEach((prop) => {
          values[prop.handle] = prop.value;
        });

        state.push({
          dirtyValues: {},
          values,
          ...integration,
        });
      });
    },
    toggle: (state, action: PayloadAction<number>) => {
      const integration = findIntegration(state, action.payload);
      integration.enabled = !integration.enabled;
    },
    modify: (state, action: PayloadAction<IntegrationModificationPayload>) => {
      const { id, key, value } = action.payload;
      const integration = findIntegration(state, id);

      const prefix = `${key}.`;
      const previous = integration.values[key] as FieldMapping | undefined;
      const next = value as FieldMapping | undefined;
      for (const errorKey of Object.keys(integration.errors ?? {})) {
        if (!errorKey.startsWith(prefix)) continue;
        const row = errorKey.slice(prefix.length);
        if (!isEqual(previous?.[row], next?.[row])) {
          delete integration.errors?.[errorKey];
        }
      }

      integration.values[key] = value;
      integration.dirtyValues = {
        ...integration.dirtyValues,
        [key]: value,
      };
    },
    emptyIntegrations: (state) => {
      state.length = 0;
    },
    clearErrors: (state) => {
      state.forEach((integration) => {
        integration.errors = undefined;
      });
    },
    setErrors: (
      state,
      action: PayloadAction<{ [uid: string]: Record<string, string[]> }>,
    ) => {
      state.forEach((integration) => {
        const errors = action.payload?.[integration.id];
        if (errors) {
          integration.errors = errors;
        }
      });
    },
  },
  extraReducers: (builder) => {
    builder.addCase(saveCompleted, (state, { payload }) => {
      for (const submitted of payload.submitted.integrations) {
        const current = findIntegration(state, submitted.id);
        if (!current || current.instanceUid !== submitted.instanceUid) continue;

        for (const [key, value] of Object.entries(submitted.dirtyValues)) {
          if (isEqual(current.dirtyValues[key], value)) {
            delete current.dirtyValues[key];
          }
        }
      }
    });
  },
});

const { actions } = integrationsSlice;

export { actions as integrationActions };

export default integrationsSlice.reducer;
