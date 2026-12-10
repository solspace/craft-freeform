type ControlPanelNotices = {
  displaySuccess(message: string): void;
  displayNotice(message: string): void;
  displayError(message: string): void;
};

declare const Craft: { cp?: ControlPanelNotices };
declare const FreeformCpNotices: ControlPanelNotices | undefined;

function getNotices(): ControlPanelNotices | undefined {
  if (typeof FreeformCpNotices !== "undefined") return FreeformCpNotices;
  return typeof Craft === "undefined" ? undefined : Craft.cp;
}

export const notifications = {
  success: (message: string): void => getNotices()?.displaySuccess(message),
  notice: (message: string): void => getNotices()?.displayNotice(message),
  error: (message: string): void => {
    const notices = getNotices();
    if (notices?.displayError) {
      notices.displayError(message);
    } else {
      window.alert(message);
    }
  },
};
