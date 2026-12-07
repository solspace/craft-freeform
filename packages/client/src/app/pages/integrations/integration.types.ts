import type { IntegrationType } from "@ff-client/types/integrations";
import type { Property } from "@ff-client/types/properties";

export type TypeDefinition = {
  editions: string[];
  class: string;
  shortName: string;
  name: string;
  type: IntegrationType;
  version?: string;
  singleton?: boolean;
  nameWithVersion: string;
  readmeContent?: string;
  iconSvg?: string;
  settingsWarning?: string;
  settingsWarningReplacement?: string;
  settingsWarningInstructions?: string;
};

export type Integration = {
  id?: number;
  name: string;
  handle: string;
  enabled: boolean;
  supported?: boolean;
  type: TypeDefinition;
  implements: string[];
  properties: Property[];
  authorizationMode?: AuthorizationMode | null;
  errors?: Record<string, string[]>;
};

export type AuthorizationMode = "oauth" | "credentials" | "provider";

export type AuthState = "authorized" | "unauthorized" | "pending" | "error";
