import { whenCpFragmentAdded } from "./fragment-ready";

const filterSelector = "form[data-checkup-filters]";
const resultsSelector = "[data-checkup-results]";
const searchSelector = "[data-checkup-search]";
const selectSelector = "craft-select-rich[name]";
const freshFilterSelector = `${filterSelector}:not([data-checkup-ready])`;
const groupPlaceholder = "[data-checkup-group-url]";
const pending = new WeakMap<
  HTMLFormElement,
  { controller: AbortController; timer: number }
>();

async function loadGroup(placeholder: HTMLElement) {
  const url = placeholder.dataset.checkupGroupUrl;
  const loading = placeholder.querySelector<HTMLElement>(
    "[data-checkup-group-loading]",
  );
  const error = placeholder.querySelector<HTMLElement>(
    "[data-checkup-group-error]",
  );
  if (!url || !loading?.hidden || !error) return;

  const restoreFocus = error.contains(document.activeElement);
  const summary = placeholder.closest("details")?.querySelector("summary");
  loading.hidden = false;
  error.hidden = true;
  try {
    const response = await fetch(url, { headers: { Accept: "text/html" } });
    if (!response.ok) throw new Error("Could not load Security Checkup group");
    const rows = new DOMParser()
      .parseFromString(await response.text(), "text/html")
      .querySelector("[data-checkup-group-rows]");
    if (!rows) throw new Error("Missing Security Checkup group");
    if (!placeholder.isConnected) return;

    placeholder.replaceWith(rows);
    if (restoreFocus && document.activeElement === document.body)
      summary?.focus();
  } catch {
    error.hidden = false;
    if (restoreFocus && document.activeElement === document.body) {
      error.querySelector<HTMLElement>("[data-checkup-group-retry]")?.focus();
    }
  } finally {
    loading.hidden = true;
  }
}

function updateResults(form: HTMLFormElement, delay = 0) {
  const region = form.parentElement;
  const results = region?.querySelector<HTMLElement>(resultsSelector);
  const error = region?.querySelector<HTMLElement>(
    "[data-checkup-filter-error]",
  );
  const clear = form.querySelector<HTMLElement>("[data-checkup-clear]");
  if (!results || !error || !clear) return;

  const previous = pending.get(form);
  if (previous) {
    window.clearTimeout(previous.timer);
    previous.controller.abort();
  }

  const url = new URL(form.action);
  for (const [name, value] of new FormData(form)) {
    if (typeof value === "string" && value.trim()) {
      url.searchParams.set(name, value.trim());
    }
  }

  const controller = new AbortController();
  const { signal } = controller;
  if (error.contains(document.activeElement)) {
    form.querySelector<HTMLInputElement>(`${searchSelector} input`)?.focus();
  }
  clear.hidden = !["q", "category", "status"].some((name) =>
    url.searchParams.get(name),
  );
  error.hidden = true;
  results.setAttribute("aria-busy", "true");

  async function load() {
    if (!form.isConnected) return;
    try {
      const response = await fetch(url, {
        signal,
        headers: {
          Accept: "text/html",
          "X-Freeform-Security-Checkup-Results": "1",
        },
      });
      if (!response.ok) throw new Error("Could not update Security Checkup");
      const updated = new DOMParser()
        .parseFromString(await response.text(), "text/html")
        .querySelector<HTMLElement>(resultsSelector);
      if (signal.aborted || !form.isConnected) return;
      if (!updated?.dataset.counts) throw new Error("Missing filter results");

      const counts: Record<string, string> = JSON.parse(updated.dataset.counts);
      for (const badge of form.querySelectorAll<HTMLElement>(
        "[data-checkup-count]",
      )) {
        const count = counts[badge.dataset.checkupCount ?? ""];
        if (count !== undefined) badge.textContent = count;
      }
      const openGroups = new Set(
        Array.from(
          results.querySelectorAll<HTMLDetailsElement>(
            "details[open][data-checkup-group]:not([data-keep-open])",
          ),
          (group) => group.dataset.checkupGroup,
        ),
      );
      for (const group of updated.querySelectorAll<HTMLDetailsElement>(
        "details[data-checkup-group]:not([data-keep-open])",
      )) {
        if (openGroups.has(group.dataset.checkupGroup)) group.open = true;
      }
      results.replaceChildren(...updated.childNodes);
      for (const group of results.querySelectorAll<HTMLElement>(
        `details[open] ${groupPlaceholder}`,
      )) {
        void loadGroup(group);
      }
      for (const [attribute, href] of [
        ["data-checkup-overview-tab", updated.dataset.overviewUrl],
        ["data-checkup-scan-tab", updated.dataset.scanUrl],
      ]) {
        if (href)
          region?.querySelector(`[${attribute}]`)?.setAttribute("href", href);
      }
      const announcement = region?.querySelector("[data-checkup-announcement]");
      if (announcement)
        announcement.textContent = updated.dataset.announcement ?? "";
      history.replaceState(history.state, "", url);
    } catch {
      if (!signal.aborted && error) error.hidden = false;
    } finally {
      if (!signal.aborted) {
        results?.removeAttribute("aria-busy");
        pending.delete(form);
      }
    }
  }

  pending.set(form, { controller, timer: window.setTimeout(load, delay) });
}

function filterForControl(event: Event, selector: string) {
  if (!(event.target instanceof Element)) return null;
  return event.target
    .closest(selector)
    ?.closest<HTMLFormElement>(filterSelector);
}

function restoreFilters(form: HTMLFormElement) {
  const url = new URL(location.href);
  if (
    url.pathname !== new URL(form.action).pathname ||
    pending.has(form) ||
    !form.dataset.checkupValues
  )
    return;
  const rendered: Record<string, string> = JSON.parse(
    form.dataset.checkupValues,
  );
  let changed = false;
  for (const control of form.querySelectorAll<HTMLElement & { value: string }>(
    `${searchSelector}, ${selectSelector}`,
  )) {
    const name = control.getAttribute("name") ?? "";
    const value = url.searchParams.get(name) ?? "";
    if ((rendered[name] ?? "") === value) continue;
    control.value = value;
    changed = true;
  }
  if (changed) updateResults(form);
}

whenCpFragmentAdded(freshFilterSelector, () => {
  for (const form of document.querySelectorAll<HTMLFormElement>(
    freshFilterSelector,
  )) {
    form.dataset.checkupReady = "true";
    Promise.all([
      customElements.whenDefined("craft-input-search"),
      customElements.whenDefined("craft-select-rich"),
    ]).then(() => {
      if (form.isConnected) restoreFilters(form);
    });
  }
});

document.addEventListener("input", (event) => {
  if (event instanceof InputEvent && event.isComposing) return;
  const form = filterForControl(event, searchSelector);
  if (form) updateResults(form, 250);
});

document.addEventListener("compositionend", (event) => {
  const form = filterForControl(event, searchSelector);
  if (form) updateResults(form, 250);
});

document.addEventListener("change", (event) => {
  const form = filterForControl(event, selectSelector);
  if (form) updateResults(form);
});

document.addEventListener(
  "toggle",
  (event) => {
    const group = event.target;
    if (
      !(group instanceof HTMLDetailsElement) ||
      !group.open ||
      !group.closest(resultsSelector)
    )
      return;
    const placeholder = group.querySelector<HTMLElement>(groupPlaceholder);
    if (placeholder) void loadGroup(placeholder);
  },
  true,
);

document.addEventListener(
  "submit",
  (event) => {
    if (
      !(event.target instanceof HTMLFormElement) ||
      !event.target.matches(filterSelector)
    )
      return;
    event.preventDefault();
    updateResults(event.target);
  },
  true,
);

document.addEventListener(
  "click",
  (event) => {
    if (!(event.target instanceof Element)) return;
    const group = event.target
      .closest("[data-checkup-group-retry]")
      ?.closest<HTMLElement>(groupPlaceholder);
    if (group) {
      void loadGroup(group);
      return;
    }
    const clear = event.target.closest("[data-checkup-clear]");
    const form = clear?.closest<HTMLFormElement>(filterSelector);
    if (
      form &&
      !event.metaKey &&
      !event.ctrlKey &&
      !event.shiftKey &&
      !event.altKey
    ) {
      event.preventDefault();
      for (const control of form.querySelectorAll<
        HTMLElement & { value: string }
      >(`${searchSelector}, ${selectSelector}`)) {
        control.value = "";
      }
      form.querySelector<HTMLInputElement>(`${searchSelector} input`)?.focus();
      updateResults(form);
    }

    const error = event.target
      .closest("[data-checkup-retry]")
      ?.closest("[data-checkup-filter-error]");
    const retryForm =
      error?.parentElement?.querySelector<HTMLFormElement>(filterSelector);
    if (retryForm) updateResults(retryForm);
  },
  true,
);
