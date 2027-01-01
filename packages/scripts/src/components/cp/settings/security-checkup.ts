import { whenCpFragmentAdded } from "@lib/cp/fragment-ready";
import "@lib/cp/security-checkup-filters";

const selector =
  ":is([data-version-check-url], [data-diagnostic-version-url]):not([data-version-check-started])";

async function loadVersionCards() {
  const region = document.querySelector<HTMLElement>(selector);
  const endpoint =
    region?.dataset.versionCheckUrl ?? region?.dataset.diagnosticVersionUrl;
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

    if (!region.isConnected) return;
    if (!region.dataset.diagnosticVersionUrl) {
      region.replaceChildren(cards);
      return;
    }

    for (const target of region.querySelectorAll<HTMLElement>(
      "[data-diagnostic-version]",
    )) {
      const version = Array.from(
        cards.querySelectorAll("[data-checkup-version]"),
      ).find(
        (card) =>
          card.getAttribute("data-checkup-version") ===
          target.dataset.diagnosticVersion,
      );
      const badges = version?.querySelectorAll(
        ".ff-checkup-badge:not(.is-success)",
      );
      if (!badges?.length) continue;

      target.replaceChildren(...badges);
      target.hidden = false;
    }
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

whenCpFragmentAdded(selector, loadVersionCards);

const scanResults = "[data-twig-scan-results]:not([data-scan-groups-ready])";
const scanGroup = "details[data-checkup-scan-group]";

function restoreScanGroups(results: Element, rescan = false) {
  const key = results.closest<HTMLElement>("[data-scan-storage]")?.dataset
    .scanStorage;
  if (!key) return;
  results.setAttribute("data-scan-groups-ready", "");
  try {
    const saved: Record<string, boolean> = JSON.parse(
      sessionStorage.getItem(key) ?? "{}",
    );
    for (const group of results.querySelectorAll<HTMLDetailsElement>(
      scanGroup,
    )) {
      const name = group.dataset.checkupScanGroup;
      if (!name) continue;
      if (rescan && group.hasAttribute("data-reset-on-scan"))
        delete saved[name];
      else if (typeof saved[name] === "boolean") group.open = saved[name];
    }
    if (rescan) sessionStorage.setItem(key, JSON.stringify(saved));
  } catch {
    // Disclosures still work when session storage is unavailable.
  }
}

whenCpFragmentAdded(scanResults, () => {
  for (const results of document.querySelectorAll(scanResults))
    restoreScanGroups(results);
});

document.addEventListener(
  "toggle",
  (event) => {
    const group = event.target;
    if (!(group instanceof HTMLDetailsElement)) return;
    const key = group.closest<HTMLElement>("[data-scan-storage]")?.dataset
      .scanStorage;
    const name = group.dataset.checkupScanGroup;
    if (!key || !name) return;
    try {
      const saved = JSON.parse(sessionStorage.getItem(key) ?? "{}");
      saved[name] = group.open;
      sessionStorage.setItem(key, JSON.stringify(saved));
    } catch {
      // Disclosures still work when session storage is unavailable.
    }
  },
  true,
);

document.addEventListener("submit", runTwigScan, true);

async function runTwigScan(event: SubmitEvent) {
  const form = event.target;
  if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
  if (!form.matches("[data-twig-scan-form]")) return;

  const panel = form.closest<HTMLElement>("[data-twig-scan-panel]");
  const button = form.querySelector("craft-button");
  const feedback = panel?.querySelector<HTMLElement>("#twig-scan-feedback");
  const message = feedback?.querySelector("#twig-scan-status");
  const icon = feedback?.querySelector<HTMLElement>(
    '[data-status-icon="notice"]',
  );
  const error = panel?.querySelector<HTMLElement>("[data-twig-scan-error]");
  const results = panel?.querySelector<HTMLElement>("[data-twig-scan-results]");
  if (!panel || !button || !feedback || !message || !icon || !error) return;

  event.preventDefault();
  if (button.hasAttribute("disabled")) return;

  const restoreFocus = form.contains(document.activeElement);
  const focusButton = (container: Element) => {
    if (!restoreFocus || document.activeElement !== document.body) return;
    requestAnimationFrame(() => {
      if (document.activeElement !== document.body) return;
      container.querySelector<HTMLElement>("craft-button")?.focus({
        preventScroll: true,
      });
    });
  };
  const body = new URLSearchParams();
  for (const [name, value] of new FormData(form)) {
    if (typeof value === "string") body.append(name, value);
  }

  button.setAttribute("disabled", "");
  feedback.dataset.status = "notice";
  feedback.classList.remove("hidden");
  icon.hidden = false;
  message.textContent = panel.dataset.scanRunningMessage ?? "";
  error.hidden = true;
  if (results) results.hidden = true;

  const minimumProgressTime = new Promise((resolve) =>
    setTimeout(resolve, 3000),
  );
  try {
    const response = await fetch(form.action, {
      method: "POST",
      headers: { Accept: "application/json" },
      body,
    });
    if (!response.ok) throw new Error("Twig scan failed");
    const { html } = await response.json();
    const fragment = document.createElement("template");
    fragment.innerHTML = html;
    const completed = fragment.content.querySelector("[data-twig-scan-panel]");
    const completedResults = completed?.querySelector(
      "[data-twig-scan-results]",
    );
    if (!completed || !completedResults) {
      throw new Error("Twig scan results are missing");
    }

    await minimumProgressTime;
    panel.replaceWith(completed);
    restoreScanGroups(completedResults, true);
    focusButton(completed);
  } catch {
    await minimumProgressTime;
    feedback.classList.add("hidden");
    error.hidden = false;
    if (results) results.hidden = false;
    button.removeAttribute("disabled");
    focusButton(form);
  }
}
