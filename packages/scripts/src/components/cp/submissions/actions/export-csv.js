import { getCpNotices } from "@lib/cp/notices";

let pending = false;

async function postJson(path, data) {
  const body = new FormData();
  for (const [name, value] of Object.entries(data)) {
    body.set(name, value);
  }
  body.set(Craft.csrfTokenName, Craft.csrfTokenValue);
  const response = await fetch(Craft.getCpUrl(path), {
    method: "POST",
    body,
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
    },
  });
  return response.json();
}

export async function exportSubmissions(ids) {
  if (pending) {
    return;
  }

  pending = true;
  try {
    const data = await postJson("freeform/submissions/validate-export", {
      submissionIds: ids.join(","),
    });

    if (!data.success) {
      getCpNotices()?.displayError?.(data.message);
      return;
    }

    const form = document.createElement("form");
    form.method = "post";
    form.target = "_blank";
    form.action = Craft.getCpUrl("freeform/submissions/export");

    for (const [name, value] of Object.entries({
      submissionIds: ids.join(","),
      [Craft.csrfTokenName]: Craft.csrfTokenValue,
    })) {
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = name;
      input.value = value;
      form.append(input);
    }

    document.body.append(form);
    try {
      form.submit();
    } finally {
      form.remove();
    }
  } catch {
    getCpNotices()?.displayError?.(
      Craft.t("freeform", "Could not export submissions. Please try again."),
    );
  } finally {
    pending = false;
  }
}

window.freeform_export_csv = exportSubmissions;
