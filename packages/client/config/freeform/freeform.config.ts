import type { Site } from "@ff-client/types/sites";
import {
  createSemverCompare,
  type SemverCompare,
} from "@ff-client/utils/comparison";

export enum Edition {
  Pro = "pro",
  Lite = "lite",
  Express = "express",
}

export enum TemplateMethod {
  Global = "global",
  Form = "form",
  All = "all",
}

export type Permission = "access" | "manage" | "none";

type Config = {
  templates: {
    native: boolean;
    canCreate: boolean;
    allowFileTemplateEdit: boolean;
    toolbar: string;
    method: TemplateMethod;
  };
  feed: boolean;
  limits: {
    forms?: number;
    fields?: number;
  };
  metadata: {
    craft: {
      version: string;
      locale: string;
      is: SemverCompare;
    };
    freeform: {
      version: string;
      canCreate: boolean;
      formCreationOptions?: ("wizard" | "ai" | "blank")[];
      defaultAiIntegration?: string;
      canDelete: boolean;
      canOrganizeForms: boolean;
      canChangeAdminSettings: boolean;
      canManageHtmlEmbeds: boolean;
      canManageHeadlessAccess: boolean;
      advancedTwigEditWarning?: string | null;
      advancedSaveRedirectTwigEnabled?: boolean;
      htmlBlockTwigEnabled?: boolean;
      advancedHtmlBlockTwigEnabled?: boolean;
      configuredHeadlessForms: Record<
        string,
        { exposeManifest: boolean; allowSubmit: boolean }
      >;
      canUseSetupGuide?: boolean;
      darkModeTip?: { visible: boolean; userKey: string; dismissUrl: string };
      securityCheckupTip?: {
        userKey: string;
        dismissUrl: string;
        checkupUrl: string;
        scanUrl: string;
      } | null;
      canViewActivity?: boolean;
    };
    tinymce: {
      stylesPath: string;
      language?: string;
      language_url?: string;
    };
  };
  editions: {
    edition: Edition;
    tiers: Edition[];

    is: (edition: Edition) => boolean;
    isAtLeast: (edition: Edition) => boolean;
    isAtMost: (edition: Edition) => boolean;
  };
  sites: {
    enabled: boolean;
    current: number;
    list: Site[];
  };
  permissions: {
    settings: boolean;
    abTests: Permission;
    integrations: Permission;
    notifications: Permission;
  };
  limitations: {
    items: null | Record<string, boolean | string | string[]>;
    can: (key: string) => boolean | undefined;
    get: (key: string) => boolean | string | string[] | undefined;
  };
};

const element = document.getElementById("freeform-config") as HTMLScriptElement;
const baseConfig = JSON.parse(element?.innerHTML || "[]") as Config;

const config: Config = {
  ...baseConfig,
  metadata: {
    ...baseConfig.metadata,
    craft: {
      ...baseConfig.metadata?.craft,
      is: createSemverCompare(baseConfig?.metadata?.craft?.version || "0.0.0"),
    },
  },
  editions: {
    ...baseConfig.editions,

    is: (edition) => config.editions.edition === edition,
    isAtLeast: (edition) => {
      const editions = config.editions.tiers;
      const index = editions.indexOf(edition);

      if (index === -1) {
        throw new Error(`Unknown edition: ${edition}`);
      }

      return editions.indexOf(config.editions.edition) >= index;
    },
    isAtMost: (edition) => {
      const editions = config.editions.tiers;
      const index = editions.indexOf(edition);

      if (index === -1) {
        throw new Error(`Unknown edition: ${edition}`);
      }

      return editions.indexOf(config.editions.edition) <= index;
    },
  },
  limitations: {
    ...baseConfig.limitations,

    can: (key: string): boolean | undefined => {
      const limitations = config.limitations?.items;
      if (!limitations) {
        return true;
      }

      const parts = key.split(".");

      for (let i = 0; i < parts.length; i++) {
        const currentChain = parts.slice(0, i + 1).join(".");

        if (limitations[currentChain] === false) {
          return false;
        }
      }

      return limitations[key] !== undefined ? Boolean(limitations[key]) : true;
    },

    get: (key: string): boolean | string | string[] | undefined => {
      const limitations = config.limitations?.items;
      if (!limitations) {
        return undefined;
      }

      return limitations[key];
    },
  },
};

export default config;
