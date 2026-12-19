import { showCpError } from "../../../lib/cp/notices";

export function loadTemplateConversionScript(root: ParentNode): void {
  const utility = root.querySelector<HTMLElement>("#notifications-migrator");
  const button = utility?.querySelector<HTMLElement>("#migrate");
  const remove = utility?.querySelector<HTMLElement & { checked: boolean }>(
    "#remove-files",
  );
  const { endpoint, tokenName, token, confirm, error } = utility?.dataset ?? {};
  if (
    !button ||
    !remove ||
    !endpoint ||
    !tokenName ||
    !token ||
    !confirm ||
    !error
  )
    return;

  let pending = false;
  button.addEventListener("click", async () => {
    if (pending || !window.confirm(confirm)) return;
    pending = true;
    button.setAttribute("loading", "");
    try {
      const response = await fetch(endpoint, {
        method: "POST",
        body: new URLSearchParams({
          removeDbNotifications: remove.checked ? "1" : "0",
          [tokenName]: token,
        }),
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
      });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(error);
      window.location.reload();
    } catch {
      showCpError(error);
    } finally {
      pending = false;
      button.removeAttribute("loading");
    }
  });
}
