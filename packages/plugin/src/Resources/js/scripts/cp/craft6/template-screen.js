import * as cp from "@craftcms/cp";
import { router } from "@inertiajs/vue3";
import {
  defineComponent,
  h,
  nextTick,
  onBeforeUnmount,
  ref,
  resolveComponent,
  watch,
} from "vue";

function guardTemplateNavigation(dirty, signal) {
  const dialog = document.createElement("craft-dialog");
  dialog.label = cp.t("Unsaved changes", "freeform");
  const message = document.createElement("p");
  message.textContent = cp.t("You have unsaved changes. Leave this page?");
  const cancel = document.createElement("craft-button");
  cancel.slot = "footer";
  cancel.setAttribute("type", "button");
  cancel.setAttribute("variant", "fill");
  cancel.setAttribute("autofocus", "");
  cancel.textContent = cp.t("Cancel");
  const leave = document.createElement("craft-button");
  leave.slot = "footer";
  leave.setAttribute("type", "button");
  leave.setAttribute("variant", "danger");
  leave.textContent = cp.t("Leave page", "freeform");
  dialog.append(message, cancel, leave);
  document.body.append(dialog);
  signal.addEventListener("abort", () => dialog.remove(), { once: true });

  let pendingVisit;
  let leaving = false;
  cancel.addEventListener("click", () => { dialog.open = false; }, { signal });
  leave.addEventListener("click", () => {
    if (!dialog.open || !pendingVisit) return;
    const { url, ...options } = pendingVisit;
    pendingVisit = null;
    dialog.open = false;
    leaving = true;
    router.visit(url, { ...options, onFinish: () => { leaving = false; } });
  }, { signal });

  return router.on("before", ({ detail: { visit } }) => {
    if (visit.prefetch || leaving || !dirty()) return true;
    if (visit.method !== "get") {
      return window.confirm(message.textContent);
    }
    if (!dialog.open) {
      pendingVisit = visit;
      dialog.open = true;
    }
    return false;
  });
}

const TemplatePage = defineComponent({
  props: {
    regions: { type: Object, required: true },
    assets: { type: Object, required: true },
  },
  setup(props) {
    const LayoutSlot = resolveComponent("craft:layout-slot");
    const root = ref(null);
    const details = ref(null);
    const nativeFormState = { processing: false };

    cp.useAppLayout(() => ({
      contentMaxWidth: false,
      legacyIds: true,
      fullPageForm: props.regions.nativeSaveBar,
    }));

    watch(
      () => [root.value, props.regions, props.assets],
      async ([element, regions, assets], _, onCleanup) => {
        if (!element) return;

        const disposers = [];
        const listeners = new AbortController();
        const { signal } = listeners;
        onCleanup(() => {
          listeners.abort();
          while (disposers.length) disposers.pop()();
        });

        await nextTick();
        if (signal.aborted) return;

        const bodyClasses = regions.bodyClasses
          .filter((name) => !document.body.classList.contains(name));
        document.body.classList.add(...bodyClasses);
        disposers.push(() => document.body.classList.remove(...bodyClasses));

        const form = regions.form ? element.closest("form") : null;
        const submissionSlideout = form?.matches(".slideout-screen") && element.querySelector("[data-freeform-submission]");
        if (form) {
          for (const name of ["action", "enctype", "method"]) {
            const value = regions.formAttributes[name];
            if (!value) continue;

            const previous = form.getAttribute(name);
            form.setAttribute(name, value);
            disposers.push(() => {
              if (previous === null) form.removeAttribute(name);
              else form.setAttribute(name, previous);
            });
          }
        }
        if (submissionSlideout) {
          element.querySelector("[data-freeform-page-tabs]")?.addEventListener(
            "change",
            event => event.stopPropagation(),
            { signal },
          );
        }

        const append = async (html, appendHtml) => {
          if (html && !signal.aborted) {
            const dispose = await appendHtml(html);
            if (signal.aborted) dispose?.();
            else if (dispose) disposers.push(dispose);
          }
        };
        await append(assets.headHtml, cp.appendHeadHtml);
        await append(assets.bodyHtml, cp.appendBodyHtml);
        if (signal.aborted) return;

        document.dispatchEvent(new CustomEvent("freeform:cp-screen-ready", {
          detail: { element },
        }));

        if (form) {
          // The native rail teleports its controls into the form after layout setup.
          if (regions.detailsPanel && !form.contains(details.value)) {
            await new Promise(resolve => {
              const done = () => {
                observer.disconnect();
                signal.removeEventListener("abort", done);
                resolve();
              };
              const observer = new MutationObserver(() => {
                if (form.contains(details.value)) done();
              });
              observer.observe(form, { childList: true, subtree: true });
              signal.addEventListener("abort", done, { once: true });
            });
            if (signal.aborted) return;
          }
          const filterTable = form.querySelector("craft-table-ui#export-filters");
          const snapshot = () => {
            const values = new FormData(form);
            values.delete("redirect");
            // Craft adds an empty marker when the export filter table mounts.
            // Filter rows use indexed names and remain part of the snapshot.
            if (filterTable && values.get("filters") === "") values.delete("filters");
            return JSON.stringify(Array.from(values, ([name, value]) => [
              name,
              value instanceof File ? [value.name, value.size] : value,
            ]));
          };
          const original = snapshot();
          let submitting = false;
          const dirty = () => !submitting && snapshot() !== original;
          const editedIndicator = form.querySelector("[data-freeform-edited-indicator]");
          if (editedIndicator) {
            const startedEdited = !editedIndicator.hidden;
            const updateEdited = () => queueMicrotask(() => {
              if (!signal.aborted) editedIndicator.hidden = !startedEdited && !dirty();
            });
            form.addEventListener("input", updateEdited, { signal });
            form.addEventListener("change", updateEdited, { signal });
            form.addEventListener("reset", updateEdited, { signal });
          }

          if (submissionSlideout) return;

          form.addEventListener("submit", (event) => {
            submitting = true;
            queueMicrotask(() => {
              if (event.defaultPrevented) submitting = false;
            });
          }, { signal });
          window.addEventListener("beforeunload", (event) => {
            if (!dirty()) return;
            event.preventDefault();
            event.returnValue = "";
          }, { signal });
          if (
            regions.bodyClasses.includes("freeform-settings") ||
            element.querySelector("[data-freeform-template-editor]")
          ) {
            disposers.push(guardTemplateNavigation(dirty, signal));
          } else {
            disposers.push(router.on("before", ({ detail: { visit } }) =>
              visit.prefetch || !dirty() || window.confirm(cp.t("You have unsaved changes. Leave this page?")),
            ));
          }
        }
      },
      { flush: "post" },
    );

    let restoreRedirect;
    const submit = (redirect) => {
      const form = root.value?.closest("form");
      if (!form) return;

      restoreRedirect?.();
      if (redirect) {
        const inputs = Array.from(form.querySelectorAll('input[name="redirect"]'));
        const overrides = inputs.map(input => [input, input.disabled]);
        for (const input of inputs) input.disabled = true;
        const override = document.createElement("input");
        override.type = "hidden";
        override.name = "redirect";
        override.value = redirect;
        form.append(override);
        restoreRedirect = () => {
          override.remove();
          for (const [input, disabled] of overrides) input.disabled = disabled;
          restoreRedirect = undefined;
        };
      }
      form.requestSubmit();
    };

    function saveShortcut(event) {
      const { regions } = props;
      if (!regions.form || !regions.saveShortcut || event.defaultPrevented ||
          !(event.metaKey || event.ctrlKey) || event.altKey ||
          event.key.toLowerCase() !== "s" ||
          event.target?.closest?.("dialog[open], [role=dialog]")) return;

      const action = regions.formActions.find(({ shortcut, shift }) =>
        shortcut && Boolean(shift) === event.shiftKey,
      );
      if (!action && (regions.formActions.length || event.shiftKey)) return;
      event.preventDefault();
      submit(action?.redirect ?? regions.saveShortcutRedirect);
    }

    document.addEventListener("keydown", saveShortcut);
    onBeforeUnmount(() => {
      restoreRedirect?.();
      document.removeEventListener("keydown", saveShortcut);
    });

    const slot = (name, html) => html?.trim()
      ? h(LayoutSlot, { name }, () => h("div", { innerHTML: html }))
      : null;

    return () => {
      const { regions } = props;
      return [
        slot("content-toolbar-meta", regions.toolbar),
        slot("content-toolbar-actions", regions.toolbarActions),
        slot("content-notices", regions.notice),
        slot("content-sidebar", regions.sidebar),
        regions.detailsPanel
          ? h(cp.ScreenPanel, regions.detailsPanel, {
              default: () => h("div", { ref: details, innerHTML: regions.details }),
            })
          : slot("content-details", regions.details),
        regions.additionalDetailsPanel && h(
          cp.ScreenPanel,
          {
            id: regions.additionalDetailsPanel.id,
            label: regions.additionalDetailsPanel.label,
            icon: regions.additionalDetailsPanel.icon,
          },
          {
            default: () => h("div", { innerHTML: regions.additionalDetailsPanel.content }),
            "header-actions": () => h("div", { innerHTML: regions.additionalDetailsPanel.actions }),
          },
        ),
        ...(regions.extraDetailsPanels ?? []).map((panel) => h(
          cp.ScreenPanel,
          { key: panel.id, id: panel.id, label: panel.label, icon: panel.icon },
          { default: () => h("div", { innerHTML: panel.content }) },
        )),
        slot("content-actions", regions.form ? null : regions.actions),
        slot("additional-buttons", regions.additionalButtons),
        slot("footer-meta", regions.footerMeta),
        regions.nativeSaveBar && h(LayoutSlot, { name: "primary-action" }, () => {
          if (regions.primaryAction?.trim()) {
            return h("div", { innerHTML: regions.primaryAction });
          }
          return h(cp.FormActions, {
            form: nativeFormState,
            submitLabel: regions.submitButtonLabel || cp.t("Save"),
            actionItems: regions.formActions.map(({ label, redirect, shortcut, shift }) => ({
              label,
              shortcut: shortcut ? (shift ? "Shift+S" : "S") : undefined,
              onClick: () => submit(redirect),
            })),
          });
        }),
        h(cp.CpContainer, null, () => [
          h("div", {
            ref: root,
            "data-freeform-native-screen": "",
            innerHTML: regions.csrf + regions.content,
          }),
          regions.form && !regions.nativeSaveBar && h("div", {
            class: "flex flex-wrap gap-md pt-lg",
          }, [
            h("craft-button", {
              variant: "primary",
              type: "button",
              onClick: () => submit(),
            }, regions.submitButtonLabel || cp.t("Save")),
            ...regions.formActions.map(({ label, redirect }) =>
              h("craft-button", {
                variant: "outline",
                type: "button",
                onClick: () => submit(redirect),
              }, label),
            ),
          ]),
          regions.footer?.trim() && h("div", { innerHTML: regions.footer }),
        ]),
      ];
    };
  },
});

cp.registerPage("freeform::Template", TemplatePage);
