import type Freeform from "@components/front-end/plugin/freeform";
import events from "@lib/plugin/constants/event-types";
import { addDnDClass, removeDnDClass } from "@lib/plugin/helpers/classes";
import { truncate } from "@lib/plugin/helpers/strings";

import { createErrorContainer } from "./error-handling";
import type { FileMetadata } from "./types";

type PreviewRemoveButtonRenderEvent = Event & { button: HTMLElement };
type PreviewRenderEvent = Event & {
  metadata: FileMetadata;
  container: HTMLElement;
};

const createContainer = ({
  name,
  extension,
  size,
}: FileMetadata): [HTMLElement, HTMLElement, HTMLElement, HTMLElement] => {
  const container = document.createElement("div");
  container.setAttribute("data-file-preview", "");
  addDnDClass(container, "preview-zone", "file-preview");

  const extensionLabel = document.createElement("span");
  extensionLabel.setAttribute("data-extension-label", "");
  extensionLabel.innerText = extension.toUpperCase();
  addDnDClass(
    extensionLabel,
    "preview-zone",
    "file-preview",
    "thumbnail",
    "extension-label",
  );

  const thumbnail = document.createElement("div");
  thumbnail.setAttribute("data-thumbnail", "");
  thumbnail.appendChild(extensionLabel);
  addDnDClass(thumbnail, "preview-zone", "file-preview", "thumbnail");

  const filename = document.createElement("span");
  filename.setAttribute("data-filename", "");
  filename.innerText = truncate(name, 14);
  filename.title = name;
  addDnDClass(filename, "preview-zone", "file-preview", "filename");

  const filesize = document.createElement("span");
  filesize.setAttribute("data-filesize", "");
  filesize.innerText = size;
  addDnDClass(filesize, "preview-zone", "file-preview", "filesize");

  container.appendChild(thumbnail);
  container.appendChild(filename);
  container.appendChild(filesize);

  return [container, thumbnail, filename, filesize];
};

export const createRemoveButton = (freeform: Freeform): HTMLElement => {
  const button = document.createElement("button");
  button.type = "button";
  button.setAttribute("data-remove-button", "");
  button.setAttribute("title", "Remove file?");
  button.setAttribute("aria-label", "Remove file?");
  button.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" focusable="false" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 6 12 12M18 6 6 18"/></svg>`;
  addDnDClass(
    button,
    "preview-zone",
    "file-preview",
    "thumbnail",
    "remove-button",
  );

  const event = freeform._dispatchEvent(
    events.dragAndDrop.renderPreviewRemoveButton,
    {
      button,
    },
  ) as PreviewRemoveButtonRenderEvent;

  return event.button;
};

export const createProgressContainer = (): HTMLElement => {
  const progress = document.createElement("div");
  progress.setAttribute("data-progress", "");
  addDnDClass(
    progress,
    "preview-zone",
    "file-preview",
    "thumbnail",
    "progress",
  );

  return progress;
};

type CreatePreviewContainer = (
  metadata: FileMetadata,
  freeform: Freeform,
) => HTMLElement;

export const createPreviewContainer: CreatePreviewContainer = (
  metadata,
  freeform,
) => {
  const [container, thumbnail] = createContainer(metadata);

  if (metadata.url) {
    thumbnail.style.backgroundImage = `url(${metadata.url})`;
  }

  const removeButton = createRemoveButton(freeform);
  const errorContainer = createErrorContainer(freeform);
  const progress = createProgressContainer();

  thumbnail.appendChild(removeButton);
  thumbnail.appendChild(errorContainer);
  thumbnail.appendChild(progress);

  const event = freeform._dispatchEvent(events.dragAndDrop.renderPreview, {
    metadata,
    container,
  }) as PreviewRenderEvent;

  addDnDClass(container, "preview-zone", "file-preview", "animation-enter");
  setTimeout(() => {
    removeDnDClass(
      container,
      "preview-zone",
      "file-preview",
      "animation-enter",
    );
  }, 10);

  // Prevent click-through for the preview container
  // so that the click-to-upload doesn't get triggered
  event.container.addEventListener("click", (event) => event.stopPropagation());

  return event.container;
};

export const createInput = (
  handle: string,
  { id }: FileMetadata,
): HTMLInputElement => {
  const uploadedFileInput = document.createElement("input");
  uploadedFileInput.type = "hidden";
  uploadedFileInput.value = id;
  uploadedFileInput.name = `${handle}[]`;

  return uploadedFileInput;
};
