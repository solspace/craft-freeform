const filterSelector = "[data-form-template-filters]";
const resultsSelector = "[data-form-template-results]";
const searchSelector = "#form-template-search";
const pending = new WeakMap();

function updateResults(form, delay = 0) {
  const results = form.parentElement.querySelector(resultsSelector);
  if (!results) return;

  const previous = pending.get(form);
  if (previous) {
    clearTimeout(previous.timer);
    previous.controller.abort();
  }

  const url = new URL(form.action, location.href);
  const search = form.querySelector(searchSelector).value.trim();
  if (search) url.searchParams.set("search", search);
  for (const select of form.querySelectorAll("craft-select-rich[name]")) {
    if (select.value)
      url.searchParams.set(select.getAttribute("name"), select.value);
  }

  const controller = new AbortController();
  const error = form.parentElement.querySelector(
    "[data-form-template-filter-error]",
  );
  const clear = form.querySelector("[data-form-template-clear]");
  clear.hidden = !url.search;
  error.hidden = true;

  async function load() {
    if (!form.isConnected) return;
    results.setAttribute("aria-busy", "true");
    try {
      const response = await fetch(url.href, {
        signal: controller.signal,
        headers: {
          Accept: "text/html",
          "X-Freeform-Form-Template-Results": "1",
        },
      });
      if (!response.ok) throw new Error("Could not load form templates");
      const next = new DOMParser()
        .parseFromString(await response.text(), "text/html")
        .querySelector(resultsSelector);
      if (controller.signal.aborted || !form.isConnected) return;
      if (!next) throw new Error("Form template results were missing");

      results.replaceChildren(...next.childNodes);
      history.replaceState(history.state, "", url);
    } catch {
      if (!controller.signal.aborted) error.hidden = false;
    } finally {
      if (!controller.signal.aborted) {
        results.removeAttribute("aria-busy");
        pending.delete(form);
      }
    }
  }

  pending.set(form, { controller, timer: setTimeout(load, delay) });
}

document.addEventListener("input", (event) => {
  const input = event.target.closest?.(searchSelector);
  const form = input?.closest(filterSelector);
  if (form) updateResults(form, 250);
});

document.addEventListener("change", (event) => {
  const select = event.target.closest?.("craft-select-rich[name]");
  const form = select?.closest(filterSelector);
  if (form) updateResults(form);
});

document.addEventListener("submit", (event) => {
  if (!event.target.matches?.(filterSelector)) return;
  event.preventDefault();
  updateResults(event.target);
});

document.addEventListener("click", (event) => {
  const clear = event.target.closest?.("[data-form-template-clear]");
  const form = clear?.closest(filterSelector);
  if (!form || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)
    return;
  event.preventDefault();
  const search = form.querySelector(searchSelector);
  search.value = "";
  for (const select of form.querySelectorAll("craft-select-rich[name]")) {
    select.value = "";
  }
  search.focus();
  updateResults(form);
});
