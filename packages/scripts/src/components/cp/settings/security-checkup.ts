import { whenCpReady } from "@lib/cp/ready";

const selector = "[data-version-check-url]";

async function loadVersionCards() {
  const region = document.querySelector<HTMLElement>(selector);
  const endpoint = region?.dataset.versionCheckUrl;
  if (!region || !endpoint || region.dataset.versionCheckStarted) return;

  region.dataset.versionCheckStarted = "true";
  const fallback = region.querySelector<HTMLElement>(
    "[data-version-check-fallback]",
  );
  try {
    const response = await fetch(endpoint, { redirect: "error" });
    if (!response.ok) throw new Error("Could not load version checks");

    const content = new DOMParser().parseFromString(
      await response.text(),
      "text/html",
    );
    const cards = content.querySelector("[data-version-cards]");
    if (!cards) throw new Error("Version checks are missing");

    if (region.isConnected) region.replaceChildren(cards);
  } catch {
    if (fallback) fallback.hidden = false;
    region.removeAttribute("data-version-check-url");
    region
      .querySelectorAll<HTMLElement>("[data-version-status-pending]")
      .forEach((badge) => {
        badge.remove();
      });
  }
}

whenCpReady(loadVersionCards, selector);
document.addEventListener("inertia:navigate", loadVersionCards);

document.addEventListener("submit", (event) => {
  if (!(event.target instanceof HTMLFormElement)) return;
  if (!event.target.matches("[data-twig-scan-form]")) return;

  const running = event.target
    .closest(".ff-checkup-scan")
    ?.querySelector<HTMLElement>("[data-twig-scan-running]");
  if (running) running.hidden = false;
});

window.addEventListener("pageshow", () => {
  const running = document.querySelector<HTMLElement>(
    "[data-twig-scan-running]",
  );
  if (running) running.hidden = true;
});
