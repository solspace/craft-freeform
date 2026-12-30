import { createTipDismissal } from "./tip-dismissal";

export const {
  dismiss: dismissDarkModeTip,
  isDismissed: isDarkModeTipDismissed,
  subscribe: subscribeDarkModeTip,
} = createTipDismissal("dark-mode-tip");
