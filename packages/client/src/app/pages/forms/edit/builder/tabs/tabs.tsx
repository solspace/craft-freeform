import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import SpinnerIcon from "@components/loaders/spinner";
import { useHasOpenModals } from "@components/modals/modal.context";
import config, { Edition } from "@config/freeform/freeform.config";
import { useAppDispatch, useAppSelector } from "@editor/store";
import { save } from "@editor/store/actions/form";
import { historyActions } from "@editor/store/history";
import { State } from "@editor/store/slices/context";
import { contextSelectors } from "@editor/store/slices/context/context.selectors";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { integrationSelectors } from "@editor/store/slices/integrations/integrations.selectors";
import { fieldSelectors } from "@editor/store/slices/layout/fields/fields.selectors";
import { notificationSelectors } from "@editor/store/slices/notifications/notifications.selectors";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import { useSaveShortcut } from "@ff-client/hooks/use-save-shortcut";
import { useQueryFormSettings } from "@ff-client/queries/forms";
import { hasErrors } from "@ff-client/utils/errors";
import translate from "@ff-client/utils/translations";
import { generateUrl } from "@ff-client/utils/urls";
import type React from "react";
import {
  createElement,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
} from "react";
import { useSelector } from "react-redux";
import { useConfirmLeaveBuilder } from "./modals/confirm-submissions.modal";
import { type BuilderTab, TabsNavigation } from "./tabs.navigation";
import {
  AnimatedEditHistory,
  FormColorDot,
  FormHeading,
  HeaderRow,
  SaveButton,
  SaveButtonWrapper,
  SubmissionsShortcut,
  TabWrapper,
} from "./tabs.styles";
import { useSaveFeedback } from "./use-save-feedback";
import { WizardTour } from "./wizard-tour";

export const Tabs: React.FC = () => {
  const limitations = config.limitations;
  const dispatch = useAppDispatch();
  const form = useSelector(formSelectors.current);
  const state = useSelector(contextSelectors.state);
  const hasOpenModals = useHasOpenModals();
  const confirmLeaveBuilder = useConfirmLeaveBuilder();
  const { undoCount, redoCount } = useAppSelector((state) => state.history);

  const formErrors = useSelector(formSelectors.errors);
  const fieldsHaveErrors = useSelector(fieldSelectors.hasErrors);
  const notificationsHaveErrors = useSelector(notificationSelectors.errors.any);
  const hasIntegrationErrors = useSelector(integrationSelectors.errors.any);

  const { getTranslation } = useTranslations({
    ...form.settings.general,
    namespaceType: "settings",
    namespace: "general",
  });

  const formName = getTranslation("name", form.settings.general?.name);
  const color = form.settings.general?.color;
  const formColor =
    typeof color === "string" && /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(color)
      ? color
      : undefined;

  const { data: formSettingsData } = useQueryFormSettings();
  const saveFeedback = useSaveFeedback(form.uid);
  const saving = state === State.Processing || saveFeedback === "saving";
  const saveButtonState = saving ? "saving" : saveFeedback;
  const saveLabel =
    saveButtonState === "saving"
      ? translate("Saving")
      : saveButtonState === "saved"
        ? translate("Saved")
        : translate("Save");
  const saveButton = useRef<HTMLButtonElement>(null);
  const saveButtonLabel = useRef<HTMLSpanElement>(null);
  const edited = undoCount > 0;
  const showHistory = edited || redoCount > 0;
  const historyDisabled = state === State.Processing || hasOpenModals;

  const triggerSave = (): void => {
    if (!saving) dispatch(save());
  };
  useSaveShortcut(triggerSave);

  // biome-ignore lint/correctness/useExhaustiveDependencies: Measure the new label before its save state is painted.
  useLayoutEffect(() => {
    const button = saveButton.current;
    const label = saveButtonLabel.current;
    if (!button || !label) return;

    const measureLabel = () => {
      button.style.setProperty(
        "--freeform-save-label-width",
        `${label.getBoundingClientRect().width}px`,
      );
    };

    measureLabel();
    const observer = new ResizeObserver(measureLabel);
    observer.observe(label);
    return () => observer.disconnect();
  }, [saveButtonState]);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent): void => {
      if (
        hasOpenModals ||
        state === State.Processing ||
        !(event.metaKey || event.ctrlKey) ||
        event.altKey
      )
        return;
      const target = event.target as HTMLElement | null;
      if (
        target?.closest(
          "input, textarea, select, [contenteditable], [role='textbox']",
        )
      )
        return;

      const key = event.key.toLowerCase();
      const redo =
        (key === "z" && event.shiftKey) || (key === "y" && !event.shiftKey);
      const undo = key === "z" && !event.shiftKey;
      if (!(redo || undo)) return;
      if (redo ? !redoCount : !undoCount) return;

      event.preventDefault();
      dispatch(redo ? historyActions.redo() : historyActions.undo());
    };

    document.addEventListener("keydown", onKeyDown);
    return () => document.removeEventListener("keydown", onKeyDown);
  }, [dispatch, hasOpenModals, state, undoCount, redoCount]);

  const storeDataEnabled = form.settings?.general?.storeData !== false;
  const canManageSubmissions = Boolean(form.canManageSubmissions);
  const showSubmissionsShortcut =
    Boolean(form.id) && storeDataEnabled && canManageSubmissions;
  const submissionCount = (form.submissionCount ?? 0).toLocaleString();
  const submissionsLabel = `${submissionCount} ${translate("submissions")}`;
  const submissionsShortcut = useRef<HTMLAnchorElement>(null);
  const [submissionsInMore, setSubmissionsInMore] = useState(false);

  useLayoutEffect(() => {
    const link = submissionsShortcut.current;
    if (!showSubmissionsShortcut || !link) return;

    const measure = (): void => {
      setSubmissionsInMore(link.getClientRects().length === 0);
    };
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(link);
    return () => observer.disconnect();
  }, [showSubmissionsShortcut]);

  const params = new URLSearchParams(window.location.search);
  const siteHandle = params.get("site");
  const submissionsUrl = generateUrl(
    `submissions?${siteHandle ? `site=${siteHandle}&` : ""}source=form:${form.id}`,
  );

  const onSubmissionsClick = (event: React.MouseEvent): void => {
    event.preventDefault();

    if (!form?.id) {
      return;
    }

    confirmLeaveBuilder(submissionsUrl);
  };

  const tabs: BuilderTab[] = [
    {
      to: `/forms/${form.id}`,
      label: translate("Layout"),
      end: true,
      errors: fieldsHaveErrors,
    },
    ...(limitations.can("notifications.tab")
      ? [
          {
            to: `/forms/${form.id}/notifications`,
            label: translate("Notifications"),
            errors: notificationsHaveErrors,
          },
        ]
      : []),
    ...(limitations.can("rules.tab")
      ? [{ to: `/forms/${form.id}/rules`, label: translate("Rules") }]
      : []),
    ...(limitations.can("integrations.tab")
      ? [
          {
            to: `/forms/${form.id}/integrations`,
            label: translate("Integrations"),
            errors: hasIntegrationErrors,
          },
        ]
      : []),
    ...(config.editions.is(Edition.Pro) && form.formMonitor.enabled
      ? [
          {
            to: `/forms/${form.id}/form-monitor`,
            label: translate("Monitoring"),
          },
        ]
      : []),
    ...(formSettingsData && limitations.can("settings.tab")
      ? [
          {
            to: `/forms/${form.id}/settings`,
            label: translate("Settings"),
            errors:
              hasErrors(formErrors?.general) || hasErrors(formErrors?.behavior),
          },
        ]
      : []),
    ...(limitations.can("preview.tab")
      ? [
          {
            to: `/forms/${form.id}/preview`,
            label: translate("Preview"),
            errors:
              hasErrors(formErrors?.general?.previewCssUrls) ||
              hasErrors(formErrors?.general?.previewJsUrls),
          },
        ]
      : []),
  ];

  return (
    <TabWrapper>
      <WizardTour formId={form.id} />
      <Breadcrumb
        id="form-name"
        label={form.name || "Create a new Form"}
        url={`/forms/${form.id}`}
      />

      <HeaderRow>
        <FormHeading title={formName || translate("Create a new Form")}>
          <span>{formName || translate("Create a new Form")}</span>
          <FormColorDot
            aria-hidden="true"
            style={{ backgroundColor: formColor }}
          />
        </FormHeading>

        <TabsNavigation
          tabs={tabs}
          overflowLink={
            showSubmissionsShortcut && submissionsInMore
              ? {
                  href: submissionsUrl,
                  label: submissionsLabel,
                  onClick: onSubmissionsClick,
                }
              : undefined
          }
        />

        <SaveButtonWrapper>
          {showSubmissionsShortcut && (
            <SubmissionsShortcut
              ref={submissionsShortcut}
              href={submissionsUrl}
              onClick={onSubmissionsClick}
              title={translate("View submissions")}
            >
              {submissionsLabel}
            </SubmissionsShortcut>
          )}

          <AnimatedEditHistory data-visible={showHistory} inert={!showHistory}>
            <div>
              {createElement(
                "craft-button-group",
                {
                  role: "group",
                  "aria-label": translate("Edit history"),
                  "data-color": edited ? "violet" : undefined,
                },
                createElement("craft-button", {
                  type: "button",
                  size: "small",
                  variant: "fill",
                  icon: "arrow-rotate-left",
                  inherit: edited,
                  disabled: !undoCount || historyDisabled,
                  title: translate("Undo"),
                  "aria-label": translate("Undo"),
                  onClick: () => dispatch(historyActions.undo()),
                }),
                createElement(
                  "craft-badge",
                  {
                    fill: edited ? "violet" : "gray",
                    className: "relative text-sm font-normal inline-flex",
                    "aria-hidden": true,
                  },
                  createElement("craft-icon", {
                    name: "pen-circle",
                    slot: "prefix",
                  }),
                  translate("Edited"),
                ),
                createElement("craft-button", {
                  type: "button",
                  size: "small",
                  variant: "fill",
                  icon: "arrow-rotate-right",
                  inherit: edited,
                  disabled: !redoCount || historyDisabled,
                  title: translate("Redo"),
                  "aria-label": translate("Redo"),
                  onClick: () => dispatch(historyActions.redo()),
                }),
              )}
            </div>
          </AnimatedEditHistory>
          <span role="status" className="sr-only">
            {edited ? translate("Edited") : ""}
          </span>
          <span role="status" className="sr-only">
            {saveButtonState === "saved" ? translate("Saved") : ""}
          </span>
          <SaveButton
            ref={saveButton}
            type="button"
            onClick={triggerSave}
            disabled={saving}
            aria-busy={saving}
            aria-label={saveLabel}
            data-save-status={saveButtonState}
            className="save-button"
          >
            <span
              ref={saveButtonLabel}
              aria-hidden="true"
              className="save-button-label"
            >
              {saving && (
                <span className="save-spinner">
                  <SpinnerIcon />
                </span>
              )}
              {saveButtonState === "saved" &&
                createElement("craft-icon", { name: "check" })}
              {saveLabel}
            </span>
          </SaveButton>
        </SaveButtonWrapper>
      </HeaderRow>
    </TabWrapper>
  );
};
