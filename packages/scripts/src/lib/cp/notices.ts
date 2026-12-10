export function getCpNotices(): Window["FreeformCpNotices"] {
  const craft = window.Craft as
    | { cp?: Window["FreeformCpNotices"] }
    | undefined;
  return window.FreeformCpNotices ?? craft?.cp;
}

export function showCpError(message: string): void {
  const notices = getCpNotices();
  if (notices?.displayError) {
    notices.displayError(message);
  } else {
    window.alert(message);
  }
}
