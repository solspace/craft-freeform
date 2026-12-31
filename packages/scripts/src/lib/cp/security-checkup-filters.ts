import { whenCpFragmentAdded } from "./fragment-ready";

const filterSelector = "form[data-checkup-filters]";
const resultsSelector = "[data-checkup-results]";
const searchSelector = "[data-checkup-search]";
const selectSelector = "craft-select-rich[name]";
const freshFilterSelector = `${filterSelector}:not([data-checkup-ready])`;
const pending = new WeakMap<
  HTMLFormElement,
  { controller: AbortController; timer: number }
>();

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
  clear.hidden = !url.search;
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
      results.replaceChildren(...updated.childNodes);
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
