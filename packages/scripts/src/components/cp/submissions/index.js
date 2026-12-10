import { whenCpReady } from "@lib/cp/ready";
import {
  mountSignaturePreviews,
  signatureDownloadFilename,
} from "@lib/cp/signature-preview";
import { mountSubmissionDownload } from "@lib/cp/submission-download";
import { mountSubmissionUploads } from "@lib/cp/submission-uploads";

function showError(message) {
  if (window.Craft?.cp?.displayError) {
    window.Craft.cp.displayError(message);
  } else {
    window.alert(message);
  }
}

async function postSubmissionAction(fields, form, url, params) {
  const body = new FormData();
  body.set("id", form.elements.namedItem("submissionId").value);
  for (const [name, value] of Object.entries(params)) body.set(name, value);

  const csrfInput = form.querySelector('input[type="hidden"][name="_token"]');
  if (csrfInput) body.set(csrfInput.name, csrfInput.value);

  const response = await fetch(url, {
    method: "POST",
    body,
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
    },
  });
  const data = await response.json();
  if (!response.ok || !data.success) {
    throw new Error(data.message || fields.dataset.requestError);
  }

  return data;
}

function mountLegacySignatureDownloads(root) {
  for (const canvas of root.querySelectorAll("canvas[data-image]")) {
    const source = canvas.dataset.image || "";
    if (!/^data:image\/(png|jpeg);base64,[A-Za-z0-9+/]+={0,2}$/.test(source))
      continue;
    const image = new Image();
    image.onload = () => canvas.getContext("2d")?.drawImage(image, 0, 0);
    image.src = source;
  }

  root.addEventListener("click", (event) => {
    const download = event.target.closest(
      ".download-signature-links a[data-type]",
    );
    const canvas = download
      ?.closest(".signature-wrapper")
      ?.querySelector("canvas");
    if (!canvas) return;

    event.preventDefault();
    const jpeg = download.dataset.type === "jpg";
    const output = document.createElement("canvas");
    output.width = canvas.width;
    output.height = canvas.height;
    const context = output.getContext("2d");
    if (!context) return;
    if (jpeg) {
      context.fillStyle = "#fff";
      context.fillRect(0, 0, output.width, output.height);
    }
    context.drawImage(canvas, 0, 0);
    const link = document.createElement("a");
    link.download = signatureDownloadFilename(download, jpeg ? "jpg" : "png");
    link.href = output.toDataURL(jpeg ? "image/jpeg" : "image/png");
    link.click();
  });
}

whenCpReady(() => {
  const fields = document.querySelector("[data-freeform-submission]");
  const form = fields?.closest("form");
  if (!form) return;

  form.action = fields.dataset.saveUrl;
  form.enctype = "multipart/form-data";
  form.dataset.id = fields.dataset.formAnchor;
  form.dataset.signatureFilename = fields.dataset.signatureFilename;
  form.dataset.freeform = "";

  mountSubmissionDownload();
  const downloadForm = document.getElementById("asset_download");
  fields.addEventListener("click", (event) => {
    const asset = event.target.closest("a[data-asset-id]");
    if (!asset || !downloadForm) return;

    event.preventDefault();
    downloadForm.elements.namedItem("assetId").value = asset.dataset.assetId;
    downloadForm.submit();
  });
  mountSubmissionUploads(fields);
  fields.addEventListener("freeform-repeater-changed", ({ target }) => {
    if (target instanceof HTMLElement) mountSubmissionUploads(target);
  });
  mountSignaturePreviews(fields);
  mountLegacySignatureDownloads(fields);

  document.getElementById("export-btn")?.remove();
  document
    .getElementById("freeform-delete-submission")
    ?.addEventListener("click", async (event) => {
      const button = event.currentTarget;
      if (button.disabled || !window.confirm(fields.dataset.deleteConfirm))
        return;

      button.disabled = true;
      try {
        await postSubmissionAction(fields, form, fields.dataset.deleteUrl, {});
        window.location.assign(fields.dataset.indexUrl);
      } catch (error) {
        button.disabled = false;
        showError(error.message);
      }
    });

  document
    .getElementById("block-ip-address-button")
    ?.addEventListener("click", async (event) => {
      const button = event.currentTarget;
      if (button.disabled || !window.confirm(fields.dataset.blockIpConfirm))
        return;

      button.disabled = true;
      try {
        const data = await postSubmissionAction(
          fields,
          form,
          fields.dataset.blockIpUrl,
          { ip: button.dataset.ip },
        );
        window.Craft?.cp?.displaySuccess?.(data.message);
        button.remove();
      } catch (error) {
        button.disabled = false;
        showError(error.message);
      }
    });
}, "[data-freeform-submission]");
