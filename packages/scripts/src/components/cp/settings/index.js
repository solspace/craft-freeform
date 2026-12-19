import { initColorPickers } from "../../../lib/color-picker";
import { whenCpReady } from "../../../lib/cp/ready";
import { initializeSettingsControls } from "./controls";
import { alignDefaultSelectMenus } from "./default-select-position";
import { initDigestSchedules } from "./digest-schedule";
import { initializeFormBuilderSettings } from "./form-builder-settings";
import { initScriptInsertLocation } from "./script.location";
import { loadTemplateConversionScript } from "./templates.conversion";
import { loadFormattingTemplatesScript } from "./templates.formatting";
import {
  loadTemplateStorageScript,
  loadTemplatesModeScript,
} from "./templates.mode";
import { initToolbarEditors } from "./toolbar";

const initializedTemplateManagers = new WeakSet();
const initTemplateManager = () => {
  const manager = document.querySelector(".ff-template-manager");
  if (!manager || initializedTemplateManagers.has(manager)) return;
  initializedTemplateManagers.add(manager);
  loadFormattingTemplatesScript(manager);
  loadTemplateConversionScript(manager);
  loadTemplatesModeScript(manager);
  loadTemplateStorageScript(manager);
};

whenCpReady(initTemplateManager, ".ff-template-manager");
document.addEventListener("freeform:cp-screen-ready", initTemplateManager);

const initScriptPlacement = () => initScriptInsertLocation();
whenCpReady(initScriptPlacement, "#script-insert-location-field");
document.addEventListener("freeform:cp-screen-ready", initScriptPlacement);

const initToolbars = () => initToolbarEditors();
whenCpReady(initToolbars, "[data-toolbar-editor]");
document.addEventListener("freeform:cp-screen-ready", initToolbars);

whenCpReady(alignDefaultSelectMenus, ".ff-defaults-select");
document.addEventListener("freeform:cp-screen-ready", alignDefaultSelectMenus);

const initSchedules = () => initDigestSchedules();
whenCpReady(initSchedules, "[data-digest-schedule]");
document.addEventListener("freeform:cp-screen-ready", initSchedules);

let firstColorPicker;
let colorPickers = [];
const initSettingsColorPickers = () => {
  const first = document.querySelector("[data-ff-color-picker]");
  if (first === firstColorPicker) return;
  colorPickers.forEach((picker) => {
    picker.destroy();
  });
  colorPickers = first ? initColorPickers() : [];
  firstColorPicker = first;
};

whenCpReady(initSettingsColorPickers, "[data-ff-color-picker]");
document.addEventListener("freeform:cp-screen-ready", initSettingsColorPickers);

// eslint-disable no-undef
whenCpReady(() => {
  initializeSettingsControls();
  initializeFormBuilderSettings();

  const templateDefault = document.getElementById("template-default");
  templateDefault?.addEventListener("change", () => {
    const isBoth =
      templateDefault.classList.contains("combined") &&
      templateDefault.classList.contains("builder-templates");
    templateDefault.classList.toggle("hidden", !isBoth);
  });
});
