import { showCpError } from "../../../lib/cp/notices";

export function loadTemplateConversionScript(root: ParentNode): void {
  const utility = root.querySelector<HTMLElement>("#notifications-migrator");
  const button = utility?.querySelector<HTMLElement & { disabled: boolean }>(
    "#migrate",
  );
  const remove = utility?.querySelector<HTMLElement & { checked: boolean }>(
    "#remove-files",
  );
  const { endpoint, tokenName, token, confirm, error } = utility?.dataset ?? {};
  const choices = utility?.querySelectorAll<HTMLElement & { checked: boolean }>(
    "[data-convert-template]",
  );
  if (
    !button ||
    !remove ||
    !choices?.length ||
    !endpoint ||
    !tokenName ||
    !token ||
    !confirm ||
    !error
  )
    return;

  let pending = false;
  const selected = () => Array.from(choices).filter((choice) => choice.checked);
  for (const choice of choices) {
    choice.addEventListener("change", () => {
      button.disabled = selected().length === 0;
    });
  }
  button.addEventListener("click", async () => {
    const templates = selected();
    if (pending || templates.length === 0 || !window.confirm(confirm)) return;
    pending = true;
    button.setAttribute("loading", "");
    try {
      const body = new URLSearchParams({
        removeDbNotifications: remove.checked ? "1" : "0",
        [tokenName]: token,
      });
      for (const template of templates) {
        body.append("templateIds[]", template.dataset.convertTemplate ?? "");
      }
      const response = await fetch(endpoint, {
        method: "POST",
        body,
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
