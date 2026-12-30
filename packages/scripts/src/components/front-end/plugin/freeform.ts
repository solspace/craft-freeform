import events from "@lib/plugin/constants/event-types";
import { SuccessBehavior } from "@lib/plugin/constants/form";
import BackButtonHandler from "@lib/plugin/handlers/fields/back-button";
import CardsHandler from "@lib/plugin/handlers/fields/cards";
import CharacterCountHandler from "@lib/plugin/handlers/fields/character-count";
import DatePickerHandler from "@lib/plugin/handlers/fields/datepicker";
import DragAndDropHandler from "@lib/plugin/handlers/fields/drag-and-drop";
import EmailSuggestionsHandler from "@lib/plugin/handlers/fields/email-suggestions";
import InputMaskHandler from "@lib/plugin/handlers/fields/input-mask";
import NumberHandler from "@lib/plugin/handlers/fields/number";
import PasswordToggleHandler from "@lib/plugin/handlers/fields/password-toggle";
import RangeHandler from "@lib/plugin/handlers/fields/range";
import RatingHandler from "@lib/plugin/handlers/fields/rating";
import RepeaterHandler from "@lib/plugin/handlers/fields/repeater";
import SampleFilesHandler from "@lib/plugin/handlers/fields/sample-files";
import SearchableSelectHandler from "@lib/plugin/handlers/fields/searchable-select";
import SignatureHandler from "@lib/plugin/handlers/fields/signature";
import SummaryHandler from "@lib/plugin/handlers/fields/summary";
import TableHandler from "@lib/plugin/handlers/fields/table";
import TextareaAutoGrowHandler from "@lib/plugin/handlers/fields/textarea-auto-grow";
import WebsiteHandler from "@lib/plugin/handlers/fields/website";
import AbTestHandler from "@lib/plugin/handlers/form/ab-test";
import GoogleTagManager from "@lib/plugin/handlers/form/google-tag-manager";
import IdempotencyHandler from "@lib/plugin/handlers/form/idempotency";
import RuleHandler from "@lib/plugin/handlers/form/rules";
import SaveFormHandler from "@lib/plugin/handlers/form/save-form";
import { ajax } from "@lib/plugin/helpers/ajax";
import type { ResponseObject } from "@lib/plugin/helpers/ajax/ajax.types";
import { isSafari } from "@lib/plugin/helpers/browser-check";
import { fetchCsrf } from "@lib/plugin/helpers/csrf";
import {
  addClass,
  removeClass,
  removeElement,
} from "@lib/plugin/helpers/elements";
import { dispatchCustomEvent } from "@lib/plugin/helpers/event-handling";
import type {
  Callback,
  FreeformEvent,
  FreeformResponseWithToken,
} from "types/events";
import type {
  FreeformEventParameters,
  FreeformHandler,
  FreeformHandlerConstructor,
  FreeformOptions,
} from "types/form";

export default class Freeform {
  static _BACK_BUTTON_NAME = "form_previous_page_button";
  static instances = new WeakMap<HTMLFormElement, Freeform>();
  static instantiatedForms = new WeakMap<HTMLFormElement, boolean>();

  id: string;
  form: HTMLFormElement;
  options: FreeformOptions = {
    ajax: false,
    disableReset: false,
    disableSubmit: false,
    autoScroll: false,
    focusFirstError: false,
    scrollToAnchor: false,
    scrollOffset: 0,
    scrollElement: window,
    showProcessingSpinner: false,
    showProcessingText: false,
    showProcessingOverlay: false,
    processingText: null,
    prevButtonName: "form_previous_page_button",

    skipHtmlReload: false,

    successBannerMessage: "Form has been submitted successfully!",
    errorBannerMessage:
      "Sorry, there was an error submitting the form. Please try again.",

    errorClassBanner: "freeform-form-errors",
    errorClassList: "freeform-errors",
    errorClassField: "freeform-has-errors",
    successClassBanner: "freeform-form-success",

    removeMessages: null,
    renderSuccess: null,
    renderFormErrors: null,
    renderFieldErrors: null,
  };

  _initializedHandlers: FreeformHandler[] = [];
  _handlers: FreeformHandlerConstructor[] = [
    RangeHandler,
    IdempotencyHandler,
    AbTestHandler,
    BackButtonHandler,
    RuleHandler,
    DatePickerHandler,
    InputMaskHandler,
    EmailSuggestionsHandler,
    WebsiteHandler,
    NumberHandler,
    RatingHandler,
    RepeaterHandler,
    PasswordToggleHandler,
    SignatureHandler,
    TableHandler,
    GoogleTagManager,
    DragAndDropHandler,
    SampleFilesHandler,
    SaveFormHandler,
    CardsHandler,
    SearchableSelectHandler,
    TextareaAutoGrowHandler,
    SummaryHandler,
    CharacterCountHandler,
  ];

  _lastButtonPressed?: HTMLButtonElement;
  _processingOverlay?: HTMLElement;
  _processingOverlayObserver?: ResizeObserver;
  _successBannerAttributes: Record<string, unknown> = {};
  _errorBannerAttributes: Record<string, unknown> = {};
  _baseFieldClasses = new WeakMap<HTMLElement, Set<string>>();
  _unmarkedSuccessBanner = false;
  _unmarkedErrorBanner = false;
  _errorClassChanges = new Map<
    HTMLElement,
    { added: string[]; removed: string[] }
  >();
  _lockList: Set<string> = new Set<string>();
  _disableList: Set<string> = new Set<string>();

  static getInstance = (form: HTMLFormElement): Freeform =>
    Freeform.instances.get(form);

  constructor(form: HTMLFormElement) {
    if (Freeform.instances.get(form)) {
      // biome-ignore lint/correctness/noConstructorReturn: Too late to fix this
      return Freeform.instances.get(form);
    }

    this.id = form.dataset.id;
    this.form = form;
    this._successBannerAttributes = this._readBannerAttributes("success");
    this._errorBannerAttributes = this._readBannerAttributes("error");

    this._setInstances();

    const options: FreeformOptions = {
      ajax: form.getAttribute("data-ajax") !== null,
      disableReset: form.getAttribute("data-disable-reset") !== null,
      scrollToAnchor: form.getAttribute("data-scroll-to-anchor") !== null,
      autoScroll: form.getAttribute("data-auto-scroll") !== null,
      focusFirstError: form.getAttribute("data-focus-first-error") !== null,
      disableSubmit: form.getAttribute("data-disable-submit") !== null,
      showProcessingSpinner:
        form.getAttribute("data-show-processing-spinner") !== null,
      showProcessingText:
        form.getAttribute("data-show-processing-text") !== null,
      showProcessingOverlay:
        form.getAttribute("data-show-processing-overlay") !== null,
      processingText: form.getAttribute("data-processing-text"),
      successBannerMessage: form.getAttribute("data-success-message"),
      errorBannerMessage: form.getAttribute("data-error-message"),
      skipHtmlReload: form.getAttribute("data-skip-html-reload") !== null,
    };

    // The class from the formatting template becomes the AJAX default. JS
    // overrides made in freeform-ready still take precedence over it.
    if (typeof this._successBannerAttributes.class === "string") {
      options.successClassBanner = this._successBannerAttributes.class;
    }
    if (typeof this._errorBannerAttributes.class === "string") {
      options.errorClassBanner = this._errorBannerAttributes.class;
    }

    this.options = {
      ...this.options,
      ...options,
    };

    this.disableSubmit("init");

    const stateCheck = setInterval(async () => {
      if (document.readyState === "complete") {
        clearInterval(stateCheck);

        const readyEvent = this._dispatchEvent(events.form.ready, {
          options: {},
        });

        this.options = {
          ...this.options,
          ...readyEvent.options,
        };

        this._setUp();
        this._initHandlers();

        this.enableSubmit("init");

        const { scrollToAnchor } = this.options;
        const focusedError =
          !this.options.ajax &&
          this.options.focusFirstError &&
          form.querySelector("[data-freeform-error-banner]") &&
          this._focusFirstError();
        if (scrollToAnchor && !focusedError) {
          this._scrollToForm();
        }
      }
    }, 50);
  }

  _scrollToForm = (): void => {
    const { scrollOffset, scrollElement } = this.options;
    const y =
      this.form.getBoundingClientRect().top + window.scrollY + scrollOffset;
    scrollElement.scrollTo({
      top: y,
      behavior: this._isReducedMotion() ? "instant" : "smooth",
    });
  };

  _focusFirstError = (errors?: Record<string, string[]>): boolean => {
    const isVisible = (element: HTMLElement): boolean => {
      if (
        (element instanceof HTMLInputElement && element.type === "hidden") ||
        element.matches(":disabled")
      ) {
        return false;
      }

      for (
        let current: HTMLElement | null = element;
        current;
        current = current.parentElement
      ) {
        if (
          current.hasAttribute("hidden") ||
          current.hasAttribute("inert") ||
          current.getAttribute("aria-hidden") === "true"
        ) {
          return false;
        }

        const style = window.getComputedStyle(current);
        if (style.display === "none" || style.visibility === "hidden") {
          return false;
        }

        if (current === this.form) break;
      }

      return true;
    };

    for (const container of Array.from(
      this.form.querySelectorAll<HTMLElement>("[data-field-container]"),
    )) {
      const renderedError = container.querySelector(
        '[aria-invalid="true"], [data-field-errors]',
      );
      if (
        !renderedError &&
        !errors?.[container.dataset.fieldContainer]?.length
      ) {
        continue;
      }

      const fields = Array.from(
        container.querySelectorAll<HTMLElement>(
          "input, select, textarea, [data-freeform-file-upload]",
        ),
      );
      const invalidFields = fields.filter(
        (field) =>
          field.getAttribute("aria-invalid") === "true" ||
          field.closest("[data-repeater-item-missing]"),
      );
      for (const field of invalidFields.length ? invalidFields : fields) {
        const target = field.hasAttribute("data-freeform-file-upload")
          ? field.matches("button, [tabindex]")
            ? field
            : field.querySelector<HTMLElement>(
                "button, [tabindex], input:not([type=hidden])",
              )
          : field;
        if (!target || !isVisible(target)) continue;

        target.focus();
        if (document.activeElement === target) return true;
      }
    }

    const banner = this.form.querySelector<HTMLElement>(
      '[data-freeform-ajax-banner="error"], [data-freeform-error-banner]',
    );
    if (!banner || !isVisible(banner)) return false;

    const needsTabIndex = !banner.hasAttribute("tabindex");
    if (needsTabIndex) banner.tabIndex = -1;
    banner.focus();
    if (document.activeElement !== banner) {
      if (needsTabIndex) banner.removeAttribute("tabindex");
      return false;
    }

    if (needsTabIndex) {
      banner.addEventListener(
        "blur",
        () => banner.removeAttribute("tabindex"),
        { once: true },
      );
    }

    return true;
  };

  _isReducedMotion = (): boolean => {
    const mediaQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

    return !mediaQuery || mediaQuery.matches;
  };

  _setUp = (): void => {
    this._attachListeners();

    this.form
      .querySelectorAll<HTMLElement>(
        "[data-field-container], input, select, textarea, label, legend, [data-freeform-file-upload]",
      )
      .forEach((element) => {
        if (!this._baseFieldClasses.has(element)) {
          this._baseFieldClasses.set(element, new Set(element.classList));
        }
      });

    const submitButtons = this._getSubmitButtons();
    submitButtons.forEach((button) => {
      button.dataset.originalText = button.innerHTML;
      button.dataset.processingText = this.options.processingText;
    });
  };

  _initHandlers = () => {
    this._handlers.forEach((handler) => {
      this._initializedHandlers.push(new handler(this));
    });
  };

  _resetHandlers = (): void => {
    this._initializedHandlers.forEach((handler) => {
      handler.reload ? handler.reload() : null;
    });
  };

  has = (attribute: string): boolean => {
    return this.form.getAttribute(attribute) !== null;
  };

  setOption = <K extends keyof FreeformOptions>(
    name: K,
    value: FreeformOptions[K],
  ) => {
    this.options[name] = value;
  };

  disableForm = (): void => {
    this.form.dataset.freeformDisabled = "";
  };

  enableForm = (): void => {
    delete this.form.dataset.freeformDisabled;
  };

  disableSubmit = (id: string = "freeform") => {
    this._disableList.add(id);

    const submitButtons = Array.from(this._getSubmitButtons());
    for (const submit of submitButtons) {
      submit.disabled = true;
      submit.ariaDisabled = "true";
      submit.dataset.disabled = "true";
    }
  };

  enableSubmit = (id: string = "freeform") => {
    this._disableList.delete(id);

    if (this._disableList.size > 0) {
      return;
    }

    const submitButtons = Array.from(this._getSubmitButtons());
    for (const submit of submitButtons) {
      submit.disabled = false;
      submit.ariaDisabled = undefined;
      delete submit.dataset.disabled;
    }
  };

  lockSubmit = (id: string = "freeform") => {
    this._lockList.add(id);

    // Perform the actual lock only initially
    if (this._lockList.size > 1) {
      return;
    }

    const { disableSubmit, showProcessingSpinner, showProcessingText } =
      this.options;

    if (disableSubmit) {
      this.disableSubmit(id);
    }

    let lastButton: HTMLButtonElement | undefined = this._lastButtonPressed;
    if (!lastButton) {
      lastButton =
        (this._getSubmitButtons()[0] as HTMLButtonElement) || undefined;
    }

    if (lastButton) {
      if (showProcessingSpinner) {
        lastButton.classList.add("freeform-processing");
      }

      if (showProcessingText) {
        lastButton.innerHTML = lastButton.dataset.processingText;
      }
    }
  };

  unlockSubmit = (id: string = "freeform"): void => {
    this._lockList.delete(id);
    if (this._lockList.size > 0) {
      return;
    }

    this._unlockSubmitButtons(id);
  };

  forceUnlockSubmit = (): void => {
    this._lockList.clear();
    this._unlockSubmitButtons();
  };

  _showProcessingOverlay = (): void => {
    if (
      !this.options.showProcessingOverlay ||
      this._processingOverlay?.isConnected
    ) {
      return;
    }

    const overlay = document.createElement("div");
    overlay.className = "freeform-processing-overlay";
    overlay.setAttribute("role", "status");
    overlay.setAttribute("aria-live", "polite");

    const message = document.createElement("div");
    message.className = "freeform-processing-overlay__message";

    const spinner = document.createElement("span");
    spinner.className = "freeform-processing-overlay__spinner";
    spinner.setAttribute("aria-hidden", "true");

    const label = document.createElement("span");
    label.textContent = this.options.processingText || "Processing...";

    message.append(spinner, label);
    overlay.appendChild(message);
    this.form.dataset.freeformOverlayActive = "";
    this.form.appendChild(overlay);
    this._processingOverlay = overlay;
    this._updateProcessingOverlayPosition();

    window.addEventListener("scroll", this._updateProcessingOverlayPosition, {
      passive: true,
    });
    window.addEventListener("resize", this._updateProcessingOverlayPosition);
    window.visualViewport?.addEventListener(
      "scroll",
      this._updateProcessingOverlayPosition,
      { passive: true },
    );
    window.visualViewport?.addEventListener(
      "resize",
      this._updateProcessingOverlayPosition,
    );
    if (typeof ResizeObserver !== "undefined") {
      this._processingOverlayObserver = new ResizeObserver(
        this._updateProcessingOverlayPosition,
      );
      this._processingOverlayObserver.observe(this.form);
    }
  };

  _updateProcessingOverlayPosition = (): void => {
    if (!this._processingOverlay?.isConnected) {
      return;
    }

    const rect = this.form.getBoundingClientRect();
    const viewportTop = window.visualViewport?.offsetTop ?? 0;
    const viewportBottom =
      viewportTop + (window.visualViewport?.height ?? window.innerHeight);
    const visibleTop = Math.max(rect.top, viewportTop);
    const visibleBottom = Math.min(rect.bottom, viewportBottom);
    const center =
      visibleBottom > visibleTop
        ? (visibleTop + visibleBottom) / 2 - rect.top
        : rect.height / 2;

    this._processingOverlay.style.setProperty(
      "--ff-processing-overlay-center-y",
      `${Math.max(0, Math.min(rect.height, center))}px`,
    );
  };

  _hideProcessingOverlay = (): void => {
    window.removeEventListener("scroll", this._updateProcessingOverlayPosition);
    window.removeEventListener("resize", this._updateProcessingOverlayPosition);
    window.visualViewport?.removeEventListener(
      "scroll",
      this._updateProcessingOverlayPosition,
    );
    window.visualViewport?.removeEventListener(
      "resize",
      this._updateProcessingOverlayPosition,
    );
    this._processingOverlayObserver?.disconnect();
    this._processingOverlayObserver = undefined;
    this._processingOverlay?.remove();
    this._processingOverlay = undefined;
    delete this.form.dataset.freeformOverlayActive;
  };

  triggerResubmit = (): void => {
    this.unlockSubmit();

    if (this._lastButtonPressed) {
      this._lastButtonPressed.click();
    } else {
      this.triggerSubmit();
    }
  };

  triggerSubmit = (): void => {
    this.unlockSubmit();

    const submitButton = this._getMainSubmitButton();
    if (submitButton) {
      submitButton.click();
    }
  };

  _unlockSubmitButtons = (id?: string): void => {
    this._hideProcessingOverlay();

    const { disableSubmit, showProcessingSpinner, showProcessingText } =
      this.options;

    if (disableSubmit) {
      this.enableSubmit(id);
    }

    const submitButtons = this._getSubmitButtons();
    for (let i = 0; i < submitButtons.length; i++) {
      const submit = submitButtons[i];

      if (showProcessingSpinner) {
        submit.classList.remove("freeform-processing");
      }

      if (showProcessingText) {
        submit.innerHTML = submit.dataset.originalText;
      }
    }
  };

  _setInstances = (): void => {
    const { form } = this;

    Freeform.instances.set(form, this);
    form.freeform = this;
  };

  /**
   * Attaches event listeners
   */
  _attachListeners = (): void => {
    const form = this.form;

    const actionInput = this.form.querySelector<HTMLInputElement>(
      "input[name=freeform-action]",
    );
    if (actionInput) {
      const actionButtons = form.querySelectorAll<HTMLButtonElement>(
        "[data-freeform-action]",
      );
      actionButtons.forEach((button) => {
        button.addEventListener("click", () => {
          this._lastButtonPressed = button;
          actionInput.value = button.getAttribute("data-freeform-action");
        });
      });
    }

    const inputs = form.querySelectorAll<HTMLInputElement>(
      "input, select, textarea",
    );
    inputs.forEach((input) => {
      input.addEventListener("change", (event) => {
        this._removeMessageFrom(event.target as HTMLInputElement);
      });
    });

    if (!Freeform.instantiatedForms.has(form)) {
      Freeform.instantiatedForms.set(form, true);

      form.addEventListener(
        events.form.ajaxAfterSubmit,
        (event: FreeformEvent) => {
          const actionInput = event.form.querySelector<HTMLInputElement>(
            "input[name=freeform-action]",
          );
          if (actionInput) {
            actionInput.value = "submit";
          }
        },
      );

      form.addEventListener("submit", this._onSubmit);
      form.addEventListener("keydown", (event: KeyboardEvent) => {
        const isEnter =
          event.key === "Enter" &&
          !event.shiftKey &&
          !event.ctrlKey &&
          !event.metaKey;
        const isInput = event.target instanceof HTMLInputElement;
        if (isEnter && isInput) {
          event.preventDefault();
          event.stopPropagation();

          const submitButton = this._getMainSubmitButton();
          if (submitButton) {
            this.triggerSubmit();
          }
        }
      });
    }
  };

  /**
   * Perform form submit
   */
  _onSubmit = async (event: SubmitEvent) => {
    this.lockSubmit();

    event.preventDefault();
    event.stopPropagation();

    const {
      options: { ajax },
    } = this;

    const pressedButton = event.submitter as HTMLButtonElement;
    let isBackButtonPressed = false;
    if (pressedButton?.name === Freeform._BACK_BUTTON_NAME) {
      isBackButtonPressed = true;
    }

    if (
      !isBackButtonPressed &&
      (!pressedButton?.dataset.freeformAction ||
        pressedButton.dataset.freeformAction === "submit")
    ) {
      this._showProcessingOverlay();
    }

    const submitCallbacks: Record<number, Callback[]> = {};

    const onSubmitEvent = this._dispatchEvent(events.form.submit, {
      isBackButtonPressed,
      cancelable: true,
      addCallback: (callback: Callback, priority: number = 0): void => {
        if (submitCallbacks[priority] === undefined) {
          submitCallbacks[priority] = [];
        }

        submitCallbacks[priority].push(callback);
      },
    });

    if (onSubmitEvent.defaultPrevented) {
      this.forceUnlockSubmit();
      this._dispatchEvent(events.form.afterFailedSubmit, { cancelable: false });

      return false;
    }

    const sortedCallbacks = Object.entries(submitCallbacks)
      .sort(([priorityA], [priorityB]) => Number(priorityA) - Number(priorityB))
      .flatMap(([, callbackList]) => callbackList);

    try {
      for (const callback of sortedCallbacks) {
        const callbackResult = await callback();
        if (callbackResult === false) {
          this.forceUnlockSubmit();
          this._dispatchEvent(events.form.afterFailedSubmit, {
            cancelable: false,
          });
          return false;
        }
      }

      if (ajax) {
        this._onSubmitAjax(event);

        return false;
      }

      const csrf = await fetchCsrf();
      if (csrf) {
        let csrfInput = this.form.querySelector<HTMLInputElement>(
          `input[name="${csrf.name}"]`,
        );
        if (!csrfInput) {
          csrfInput = document.createElement("input");
          csrfInput.type = "hidden";
          csrfInput.name = csrf.name;
          this.form.appendChild(csrfInput);
        }

        csrfInput.value = csrf.value;
      }

      this.form.submit();
    } catch (error) {
      this.forceUnlockSubmit();
      throw error;
    }
  };

  /**
   * Removes all success and error messages
   */
  _removeMessages = (): void => {
    const event = this._dispatchEvent(events.form.removeMessages);
    if (event.defaultPrevented) {
      return;
    }

    if (typeof this.options.removeMessages === "function") {
      this.options.removeMessages = this.options.removeMessages.bind(this);
      this.options.removeMessages();
      return;
    }

    const { form, options } = this;
    const {
      successClassBanner,
      errorClassBanner,
      errorClassList,
      errorClassField,
    } = options;

    // Remove any existing errors that are being shown
    if (errorClassList) {
      removeElement(form.getElementsByClassName(errorClassList));
    }
    removeElement(form.querySelectorAll("[data-field-errors]"));
    for (const item of form.querySelectorAll("[data-repeater-item-missing]")) {
      item.removeAttribute("data-repeater-item-missing");
      item.removeAttribute("aria-invalid");
      item.removeAttribute("aria-describedby");
    }

    if (errorClassField) {
      Array.from(form.getElementsByClassName(errorClassField)).forEach(
        (field) => {
          this._removeMessageFrom(field as HTMLInputElement, true);
        },
      );
    }
    this._restoreErrorClasses();

    // Remove success messages
    // Template classes may be shared by unrelated elements (for example,
    // Bootstrap's "alert"). Built-in AJAX banners have their own marker;
    // retain class-based cleanup for explicit JS overrides and callbacks.
    if (
      successClassBanner &&
      (successClassBanner !== this._successBannerAttributes.class ||
        typeof options.renderSuccess === "function" ||
        this._unmarkedSuccessBanner)
    ) {
      removeElement(form.getElementsByClassName(successClassBanner));
    }
    if (
      errorClassBanner &&
      (errorClassBanner !== this._errorBannerAttributes.class ||
        typeof options.renderFormErrors === "function" ||
        this._unmarkedErrorBanner)
    ) {
      removeElement(form.getElementsByClassName(errorClassBanner));
    }
    removeElement(form.querySelectorAll("[data-freeform-ajax-banner]"));
    this._unmarkedSuccessBanner = false;
    this._unmarkedErrorBanner = false;
  };

  _readBannerAttributes = (
    banner: "success" | "error",
  ): Record<string, unknown> => {
    const json = this.form.getAttribute(`data-${banner}-banner-attributes`);
    if (!json) {
      return {};
    }

    try {
      const attributes: unknown = JSON.parse(json);
      return attributes &&
        typeof attributes === "object" &&
        !Array.isArray(attributes)
        ? (attributes as Record<string, unknown>)
        : {};
    } catch {
      return {};
    }
  };

  _applyBannerAttributes = (
    element: HTMLElement,
    attributes: Record<string, unknown>,
  ): void => {
    for (const [name, value] of Object.entries(attributes)) {
      if (
        name === "class" ||
        name === "tag" ||
        name === "data-freeform-ajax-banner" ||
        !/^[a-zA-Z_:][a-zA-Z\d_:.-]*$/.test(name) ||
        value === false
      ) {
        continue;
      }

      if (value === true || value === null) {
        element.setAttribute(name, "");
      } else if (typeof value === "string" || typeof value === "number") {
        element.setAttribute(name, String(value));
      }
    }
  };

  _applyErrorClasses = (element: HTMLElement, source: HTMLElement): void => {
    const base =
      this._baseFieldClasses.get(element) ?? new Set(element.classList);
    const error = new Set(source.classList);
    const added = [...error].filter(
      (name) => !base.has(name) && !element.classList.contains(name),
    );
    const removed = [...base].filter(
      (name) => !error.has(name) && element.classList.contains(name),
    );

    element.classList.remove(...removed);
    element.classList.add(...added);
    if (added.length || removed.length) {
      this._errorClassChanges.set(element, { added, removed });
    }
  };

  _restoreErrorClasses = (container?: HTMLElement): void => {
    for (const [element, { added, removed }] of this._errorClassChanges) {
      if (container && element !== container && !container.contains(element)) {
        continue;
      }

      element.classList.remove(...added);
      element.classList.add(...removed);
      this._errorClassChanges.delete(element);
    }
  };

  _removeMessageFrom = (field: HTMLInputElement, force = false): void => {
    const event = this._dispatchEvent(events.form.fieldRemoveMessages, {
      field,
    });
    if (event.defaultPrevented) {
      return;
    }

    const { options } = this;
    const { errorClassList, errorClassField } = options;
    const fieldContainer = field.closest<HTMLElement>("[data-field-container]");
    const errorId = fieldContainer?.dataset.fieldErrorId;

    let errorContainerNode = field.parentNode;
    if (field.type) {
      if (
        field.type === "radio" ||
        (field.type === "checkbox" && /\[]$/.test(field.name))
      ) {
        errorContainerNode = field.parentNode.parentNode;
      }
    }
    const locationRoot = field.closest<HTMLElement>("[data-freeform-location]");
    if (locationRoot) {
      const required = Array.from(
        locationRoot.querySelectorAll<HTMLInputElement>(
          "[data-location-required]",
        ),
      );
      if (!force && required.some((input) => !input.value.trim())) {
        if (
          field.hasAttribute("data-freeform-location-search") &&
          locationRoot.querySelector<HTMLElement>(
            "[data-freeform-location-components]",
          )?.hidden
        )
          return;
        if (field.value.trim()) {
          if (options.errorClassField)
            removeClass(field, options.errorClassField);
          field.removeAttribute("aria-invalid");
          if (errorId) this._removeAriaDescribedBy(field, errorId);
          this._restoreErrorClasses(field);
        }
        return;
      }
      errorContainerNode = locationRoot;
    }

    const fieldError = errorId
      ? Array.from(
          fieldContainer?.querySelectorAll<HTMLElement>(
            "[data-field-errors]",
          ) ?? [],
        ).find((element) => element.id === errorId)
      : null;
    if (fieldError) {
      removeElement(fieldError);
    } else {
      removeElement(
        errorContainerNode.querySelector<HTMLElement>("[data-field-errors]"),
      );
    }
    if (errorClassList && !fieldError) {
      removeElement(errorContainerNode.getElementsByClassName(errorClassList));
    }

    const fields = errorContainerNode.querySelectorAll<HTMLInputElement>(
      "input, select, textarea",
    );
    for (let i = 0; i < fields.length; i++) {
      if (errorClassField) {
        removeClass(fields[i], errorClassField);
      }
      fields[i].removeAttribute("aria-invalid");

      if (errorId) {
        this._removeAriaDescribedBy(fields[i], errorId);
      }
    }
    if (fieldContainer) {
      this._restoreErrorClasses(fieldContainer);
    }
  };

  _addAriaDescribedBy = (element: HTMLElement, id: string): void => {
    const describedBy = new Set(
      (element.getAttribute("aria-describedby") || "")
        .split(/\s+/)
        .filter(Boolean),
    );

    describedBy.add(id);
    element.setAttribute("aria-describedby", Array.from(describedBy).join(" "));
  };

  _removeAriaDescribedBy = (element: HTMLElement, id: string): void => {
    const describedBy = (element.getAttribute("aria-describedby") || "")
      .split(/\s+/)
      .filter((describedById) => describedById && describedById !== id);

    if (describedBy.length) {
      element.setAttribute("aria-describedby", describedBy.join(" "));
    } else {
      element.removeAttribute("aria-describedby");
    }
  };

  /**
   * Renders the successful form submit message
   *
   * @returns {*}
   * @private
   */
  _renderSuccessBanner = (): void => {
    const event = this._dispatchEvent(events.form.renderSuccess);
    if (event.defaultPrevented) {
      this._unmarkedSuccessBanner = !this.form.querySelector(
        '[data-freeform-ajax-banner="success"]',
      );
      return;
    }

    if (typeof this.options.renderSuccess === "function") {
      this.options.renderSuccess = this.options.renderSuccess.bind(this);
      this.options.renderSuccess();
      return;
    }

    const { form, options } = this;
    const { successBannerMessage, successClassBanner } = options;

    const successMessage = document.createElement("div");
    this._applyBannerAttributes(successMessage, this._successBannerAttributes);
    if (successClassBanner) {
      addClass(successMessage, successClassBanner);
    }
    successMessage.setAttribute("data-freeform-ajax-banner", "success");

    const paragraph = document.createElement("p");
    paragraph.appendChild(document.createTextNode(successBannerMessage));

    successMessage.appendChild(paragraph);

    form.insertBefore(successMessage, form.childNodes[0]);
  };

  _renderFieldErrors = (
    errors: Record<string, string[]>,
    html?: string,
    repeaterMissingItems?: Record<string, string[]>,
  ) => {
    const event = this._dispatchEvent(events.form.renderFieldErrors, {
      errors,
    });
    if (event.defaultPrevented) {
      return false;
    }

    if (typeof this.options.renderFieldErrors === "function") {
      this.options.renderFieldErrors =
        this.options.renderFieldErrors.bind(this);
      return this.options.renderFieldErrors(errors);
    }

    const { form, options } = this;
    const { errorClassList, errorClassField } = options;
    const responseForm = html
      ? new DOMParser().parseFromString(html, "text/html").querySelector("form")
      : null;
    const responseContainers = Array.from(
      responseForm?.querySelectorAll<HTMLElement>("[data-field-container]") ??
        [],
    );

    for (const key in errors) {
      const messages = errors[key];
      const container = Array.from(
        form.querySelectorAll<HTMLElement>("[data-field-container]"),
      ).find((element) => element.dataset.fieldContainer === key);

      if (!container) {
        continue;
      }

      const responseContainer = responseContainers.find(
        (element) => element.dataset.fieldContainer === key,
      );
      const errorId = container.dataset.fieldErrorId;
      const responseErrorId =
        responseContainer?.dataset.fieldErrorId ?? errorId;
      const responseError = responseErrorId
        ? Array.from(
            responseContainer?.querySelectorAll<HTMLElement>("[id]") ?? [],
          ).find((element) => element.id === responseErrorId)
        : null;
      const sourceTag = responseError?.tagName.toLowerCase();
      const errorsList = document.createElement(
        sourceTag && ["ul", "ol", "div"].includes(sourceTag) ? sourceTag : "ul",
      );
      if (responseError) {
        this._applyBannerAttributes(
          errorsList,
          Object.fromEntries(
            Array.from(responseError.attributes, (attribute) => [
              attribute.name,
              attribute.value,
            ]),
          ),
        );
      }
      errorsList.setAttribute("data-field-errors", "");
      const listClass =
        responseError && errorClassList === "freeform-errors"
          ? responseError.getAttribute("class")
          : errorClassList;
      if (listClass) {
        addClass(errorsList, listClass);
      }

      for (const message of messages) {
        const listItem = document.createElement("li");
        listItem.appendChild(document.createTextNode(message));
        errorsList.appendChild(listItem);
      }

      if (errorId) {
        errorsList.id = errorId;
      }

      if (repeaterMissingItems?.[key]?.length) {
        const missingItems = new Set(repeaterMissingItems[key]);
        for (const item of container.querySelectorAll<HTMLElement>(
          "[data-repeater-item]",
        )) {
          if (!missingItems.has(item.dataset.repeaterItem ?? "")) continue;
          item.setAttribute("data-repeater-item-missing", "");
          item.setAttribute("aria-invalid", "true");
          if (errorId) this._addAriaDescribedBy(item, errorId);
        }
      }

      if (responseContainer) {
        this._applyErrorClasses(container, responseContainer);
        const label = container.querySelector<HTMLElement>("legend, label");
        const responseLabel =
          responseContainer.querySelector<HTMLElement>("legend, label");
        if (label && responseLabel && label.tagName === responseLabel.tagName) {
          this._applyErrorClasses(label, responseLabel);
        }
      }

      const fieldInputs = (root: HTMLElement): HTMLElement[] =>
        Array.from(
          root.querySelectorAll<HTMLElement>(
            "input, select, textarea, [data-freeform-file-upload]",
          ),
        ).filter(
          (element) =>
            element.getAttribute("name") === key ||
            element.getAttribute("name") === `${key}[]` ||
            element.getAttribute("data-freeform-file-upload") === key ||
            (element.closest("[data-freeform-location]") &&
              element.getAttribute("type") !== "hidden" &&
              element.getAttribute("name")?.startsWith(`${key}[`)),
        );
      const inputList = fieldInputs(container);
      const responseInputs = responseContainer
        ? fieldInputs(responseContainer)
        : [];

      for (let inputIndex = 0; inputIndex < inputList.length; inputIndex++) {
        const input = inputList[inputIndex];
        const isLocation = Boolean(input.closest("[data-freeform-location]"));
        const responseInput = isLocation
          ? responseInputs.find(
              (element) =>
                element.getAttribute("name") === input.getAttribute("name"),
            )
          : responseInputs[inputIndex];
        const locationRoot = input.closest("[data-freeform-location]");
        const hiddenComponents = locationRoot?.querySelector<HTMLElement>(
          "[data-freeform-location-components]",
        )?.hidden;
        if (
          hiddenComponents &&
          !input.hasAttribute("data-freeform-location-search")
        )
          continue;
        if (
          !hiddenComponents &&
          locationRoot?.querySelector("[data-location-required]")
        ) {
          if (
            !input.hasAttribute("data-location-required") ||
            (input as HTMLInputElement).value.trim()
          )
            continue;
        }
        if (
          responseInput &&
          input.tagName === responseInput.tagName &&
          input.getAttribute("name") === responseInput.getAttribute("name")
        ) {
          this._applyErrorClasses(input, responseInput);
        }
        if (errorClassField) {
          addClass(input, errorClassField);
        }
        input.setAttribute("aria-invalid", "true");

        if (errorId) {
          this._addAriaDescribedBy(input, errorId);
        }
      }

      const errorAppendTarget = Array.from(
        container.querySelectorAll<HTMLElement>("[data-error-append-target]"),
      ).find((element) => element.dataset.errorAppendTarget === key);
      if (errorAppendTarget) {
        errorAppendTarget.appendChild(errorsList);
      } else {
        container.appendChild(errorsList);
      }
    }
  };

  _renderFormErrors = (errors: string[]) => {
    const event = this._dispatchEvent(events.form.renderFormErrors, { errors });
    if (event.defaultPrevented) {
      this._unmarkedErrorBanner = !this.form.querySelector(
        '[data-freeform-ajax-banner="error"]',
      );
      return false;
    }

    if (typeof this.options.renderFormErrors === "function") {
      this.options.renderFormErrors = this.options.renderFormErrors.bind(this);
      return this.options.renderFormErrors(errors);
    }

    const { form, options } = this;
    const { errorClassBanner, errorBannerMessage } = options;

    const errorBlock = document.createElement("div");
    this._applyBannerAttributes(errorBlock, this._errorBannerAttributes);
    if (errorClassBanner) {
      addClass(errorBlock, errorClassBanner);
    }
    errorBlock.setAttribute("data-freeform-ajax-banner", "error");

    const paragraph = document.createElement("p");
    paragraph.appendChild(document.createTextNode(errorBannerMessage));
    errorBlock.appendChild(paragraph);

    if (errors.length) {
      const errorsList = document.createElement("ul");
      for (let messageIndex = 0; messageIndex < errors.length; messageIndex++) {
        const message = errors[messageIndex];
        const listItem = document.createElement("li");

        listItem.appendChild(document.createTextNode(message));
        errorsList.appendChild(listItem);
      }

      errorBlock.appendChild(errorsList);
    }

    form.insertBefore(errorBlock, form.childNodes[0]);
  };

  _prepareFormData = () => {
    const { form } = this;

    const data = new FormData(form);

    // Safari hack - remove empty file upload inputs
    // Otherwise an ajax call with empty file uploads causes immense lag
    if (isSafari()) {
      for (let i = 0; i < form.elements.length; i++) {
        const element = form.elements[i] as HTMLInputElement;

        if (element.type === "file") {
          if (element.value === "") {
            data.delete(element.name);
          }
        }
      }
    }

    return data;
  };

  quickSave = async (
    secret: string,
    token?: string,
    refreshPayment?: () => Promise<void>,
  ): Promise<string | false | undefined> => {
    const { form } = this;
    const data = this._prepareFormData();
    data.set("action", "freeform/submit/quick-save");
    data.set("storage-secret", secret);
    if (token) {
      data.set("token", token);
    }

    let response: ResponseObject<FreeformResponseWithToken>;
    try {
      response = await ajax<FreeformResponseWithToken>(
        form.getAttribute("action") || window.location.href,
        {
          method: form.getAttribute("method"),
          data,
        },
      );
    } catch (error) {
      // HttpError stores the status directly; spreading an XMLHttpRequest into
      // its response object does not copy the browser's prototype getters.
      if ((error?.status ?? error?.response?.status) === 417) {
        this.unlockSubmit();

        return false;
      }

      this._removeMessages();
      this._dispatchEvent(events.form.ajaxError, {
        request: error?.response,
        response: error?.response?.data ?? error,
      });
      this._renderFormErrors([]);
      this.unlockSubmit();

      if (this.options.autoScroll) {
        this._scrollToForm();
      }

      return;
    }

    this._removeMessages();

    const responseData = response.data;
    let validationErrors: Record<string, string[]> | undefined;

    if (response.status === 200) {
      const {
        success,
        errors,
        formErrors,
        storageToken,
        paymentUpdateRequired,
      } = responseData;

      if (paymentUpdateRequired && refreshPayment) {
        await refreshPayment();
      }

      if (success) {
        return storageToken;
      }

      if (errors || formErrors) {
        validationErrors = errors || {};
        this._dispatchEvent(events.form.ajaxError, {
          request: response,
          response: responseData,
          errors,
          formErrors,
        });
        this._dispatchEvent(events.form.afterFailedSubmit, {
          cancelable: false,
        });
        this._renderFieldErrors(
          errors,
          responseData.html,
          responseData.repeaterMissingItems,
        );
        this._renderFormErrors(formErrors);
      }
    } else {
      this._dispatchEvent(events.form.ajaxError, {
        request: response,
        response: responseData,
      });
      this._dispatchEvent(events.form.afterFailedSubmit, { cancelable: false });
    }

    this.unlockSubmit();

    if (
      validationErrors &&
      this.options.focusFirstError &&
      this._focusFirstError(validationErrors)
    ) {
      return;
    }
    if (response.status === 200 && this.options.autoScroll) {
      this._scrollToForm();
    }

    return;
  };

  _onSubmitAjax = (event: SubmitEvent) => {
    const { form } = this;

    const data = this._prepareFormData();
    const request = new XMLHttpRequest();

    const submitter = event.submitter as HTMLButtonElement | undefined;
    if (submitter?.name) {
      data.append(submitter.name, "1");
    }

    const method = form.getAttribute("method") || "POST";
    const url = form.getAttribute("action") || window.location.href;

    const submitEvent = this._dispatchEvent(events.form.ajaxBeforeSubmit, {
      data,
      request,
    });
    if (submitEvent.defaultPrevented) {
      this.forceUnlockSubmit();
      return;
    }

    ajax(url, {
      data,
      method,
      request,
    })
      .then((serverResponse) => {
        this._removeMessages();
        let validationErrors: Record<string, string[]> | undefined;

        if (serverResponse.status === 200) {
          const response = serverResponse.data as FreeformResponseWithToken;
          const {
            success,
            finished,
            actions = [],
            errors,
            formErrors,
            returnUrl,
          } = response;

          const onBeforeSuccess = this._dispatchEvent(
            events.form.ajaxBeforeSuccess,
            { request, response },
          );
          if (onBeforeSuccess.defaultPrevented) {
            this.forceUnlockSubmit();
            return;
          }

          if (!actions.length) {
            if (success) {
              const shouldRedirect = [
                SuccessBehavior.RedirectReturnUrl,
                SuccessBehavior.RedirectEntry,
              ].includes(response.onSuccess as SuccessBehavior);

              if (finished && shouldRedirect && returnUrl) {
                const redirectEvent = this._dispatchEvent(
                  events.form.ajaxSuccess,
                  { request, response },
                );

                if (redirectEvent.defaultPrevented) {
                  this.forceUnlockSubmit();
                  return;
                }

                window.location.href = returnUrl;
                return;
              }

              if (response.html !== null && !this.options.skipHtmlReload) {
                form.innerHTML = response.html
                  .replace(/<form[^>]*>/, "")
                  .replace("</form>", "");
              }

              if (!this.options.skipHtmlReload) {
                this._resetHandlers();
                this._setUp();
              }

              if (finished) {
                if (!this.options.disableReset) {
                  // Reset the form so that the user may enter fresh information
                  // if a submission is not being edited
                  form.reset();
                  this._dispatchEvent(events.form.reset);
                }

                if (response.onSuccess === SuccessBehavior.Reload) {
                  this._renderSuccessBanner();
                }
              }

              this._dispatchEvent(events.form.ajaxSuccess, {
                request,
                response,
              });
            } else if (errors || formErrors) {
              validationErrors = errors || {};
              this._dispatchEvent(events.form.ajaxError, {
                request,
                response,
                errors,
                formErrors,
              });
              this._dispatchEvent(events.form.afterFailedSubmit, {
                cancelable: false,
              });
              this._renderFieldErrors(
                errors,
                response.html,
                response.repeaterMissingItems,
              );
              this._renderFormErrors(formErrors);
            }
          } else {
            this._dispatchEvent(events.form.handleActions, {
              response,
              actions,
              cancelable: false,
            });
          }

          const payload = response?.freeform_payload;
          if (payload) {
            const payloadInput = form.querySelector<HTMLInputElement>(
              "input[name^=freeform_payload]",
            );
            if (payloadInput) {
              payloadInput.value = payload;
            }
          }

          this._dispatchEvent(events.form.ajaxAfterSubmit, {
            data,
            request,
            response,
            cancelable: false,
          });
        } else {
          const response = request.response;

          this._dispatchEvent(events.form.ajaxError, { request, response });
        }

        this.unlockSubmit();
        if (
          validationErrors &&
          this.options.focusFirstError &&
          this._focusFirstError(validationErrors)
        ) {
          return;
        }
        if (serverResponse.status === 200 && this.options.autoScroll) {
          this._scrollToForm();
        }
      })
      .catch((error) => {
        console.error("Error submitting form:", error);
        this.unlockSubmit();

        this._dispatchEvent(events.form.ajaxError, {
          request,
          response: error,
        });
      });
  };

  _getMainSubmitButton = (): HTMLButtonElement | HTMLInputElement | undefined =>
    this.form.querySelector<HTMLButtonElement | HTMLInputElement>(
      `*[type=submit][data-freeform-action="submit"]`,
    );

  _getSubmitButtons = (): NodeListOf<HTMLButtonElement | HTMLInputElement> => {
    const buttons = this.form.querySelectorAll<
      HTMLButtonElement | HTMLInputElement
    >(`*[type=submit][data-freeform-action]`);

    if (buttons.length) {
      return buttons;
    }

    // Fallback to any submit buttons if none have the `data-freeform-action` attribute
    return this.form.querySelectorAll(`*[type=submit]`);
  };

  _getBackButtons = (): NodeListOf<HTMLButtonElement | HTMLInputElement> => {
    return this.form.querySelectorAll<HTMLButtonElement | HTMLInputElement>(
      `*[type=submit][data-freeform-action="back"]`,
    );
  };

  _dispatchEvent = <T extends object = Record<string, never>>(
    name: string,
    parameters?: FreeformEventParameters<T>,
    element?: HTMLElement,
  ): Event & T => {
    const event = dispatchCustomEvent(
      name,
      {
        ...parameters,
        form: this.form,
        freeform: this,
      },
      element,
    );

    document.dispatchEvent(event);
    this.form.dispatchEvent(event);

    return event;
  };
}

// Attach to all forms
const forms = document.querySelectorAll<HTMLFormElement>("form[data-freeform]");
forms.forEach((form) => {
  new Freeform(form);
});

const recursiveFreeformAttachment = (node: HTMLFormElement) => {
  if (node.nodeName === "FORM" && node.dataset?.freeform !== undefined) {
    new Freeform(node);
  }

  node?.childNodes.forEach(recursiveFreeformAttachment);
};

// Add an observer which listens for new forms
const observer = new MutationObserver((mutations) => {
  mutations.forEach((mutation) => {
    if (mutation.type !== "childList") {
      return;
    }

    mutation.addedNodes.forEach((node) => {
      recursiveFreeformAttachment(node as HTMLFormElement);
    });
  });
});

let retries = 0;
let timeout: ReturnType<typeof setTimeout>;

const runObserver = () => {
  if (retries > 25) {
    console.warn("Freeform observer timed out");
    return clearTimeout(timeout);
  }

  // Start the observer
  if (document.body) {
    observer.observe(document.body, { childList: true, subtree: true });
  } else {
    retries++;
    if (timeout) {
      clearTimeout(timeout);
    }

    timeout = setTimeout(runObserver, 50);
  }
};

runObserver();
