// @vitest-environment jsdom

import {
  collectExtensionSubmitMeta,
  type FreeformManifest,
} from "@solspace/freeform-core";
import { afterEach, expect, it, vi } from "vitest";
import { signatureManifest } from "../../../test/signature-manifest.js";
import { createFileDndExtension } from "./index.js";

const field = {
  ...signatureManifest.fields.signature,
  handle: "attachments",
  type: "file-dnd",
  frontend: {
    extension: "file-dnd",
    config: { uploadUrl: "/upload", deleteUrl: "/delete" },
  },
};
const secondField = {
  ...field,
  handle: "otherAttachments",
  frontend: {
    ...field.frontend,
    config: { uploadUrl: "/other-upload", deleteUrl: "/other-delete" },
  },
};
const manifest: FreeformManifest = {
  ...signatureManifest,
  fields: { attachments: field, otherAttachments: secondField },
};

function uploadResponse(id: string) {
  return Response.json({
    success: true,
    data: { id, name: "document.pdf" },
    meta: { uploadToken: "server-issued-token" },
  });
}

async function mount(
  extension: ReturnType<typeof createFileDndExtension>,
  currentField = field,
  value: string[] = [],
) {
  const element = document.createElement("div");
  const setValue = vi.fn();
  await extension.mount?.({
    manifest,
    field: currentField,
    element,
    value,
    setValue,
  });
  const drop = () => {
    const event = new Event("drop", { cancelable: true });
    Object.defineProperty(event, "dataTransfer", {
      value: { files: [new File(["data"], "document.pdf")] },
    });
    element.querySelector(".ff-file-dnd")?.dispatchEvent(event);
  };
  return { drop, element, setValue };
}

afterEach(() => {
  sessionStorage.clear();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

it("sends the server token when removing or submitting a previously uploaded file", async () => {
  const fetchMock = vi
    .fn()
    .mockResolvedValueOnce(uploadResponse("uploaded-id"))
    .mockResolvedValueOnce(Response.json({ success: true }));
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(window, "confirm").mockReturnValue(true);

  const firstMount = await mount(createFileDndExtension());
  firstMount.drop();
  await vi.waitFor(() =>
    expect(firstMount.setValue).toHaveBeenLastCalledWith(["uploaded-id"]),
  );
  expect(
    new Headers(fetchMock.mock.calls[0][1].headers).has(
      "X-Freeform-Upload-Token",
    ),
  ).toBe(false);

  const restored = createFileDndExtension();
  const secondMount = await mount(restored, field, ["uploaded-id"]);
  const collect = (
    values: Record<string, unknown>,
    currentManifest = manifest,
  ) =>
    collectExtensionSubmitMeta([restored], {
      manifest: currentManifest,
      intent: "submit",
      values,
    });

  await expect(collect({ attachments: ["uploaded-id"] })).resolves.toEqual({
    uploadToken: "server-issued-token",
  });
  await expect(
    collect(
      { attachments: ["uploaded-id"] },
      {
        ...manifest,
        site: { ...manifest.site, baseUrl: "https://another.example" },
      },
    ),
  ).resolves.toEqual({});

  secondMount.element
    .querySelector<HTMLButtonElement>(".ff-file-dnd__remove")
    ?.click();
  await vi.waitFor(() =>
    expect(secondMount.setValue).toHaveBeenLastCalledWith([]),
  );
  const request = fetchMock.mock.calls[1][1];
  expect(new Headers(request.headers).get("X-Freeform-Upload-Token")).toBe(
    "server-issued-token",
  );
  expect(request.body.get("id")).toBe("uploaded-id");
  await expect(collect({ attachments: [] })).resolves.toEqual({});
});

it("shares the initial server token across uploads started in different fields", async () => {
  let resolveFirst!: (response: Response) => void;
  const firstUpload = new Promise<Response>((resolve) => {
    resolveFirst = resolve;
  });
  const fetchMock = vi
    .fn()
    .mockReturnValueOnce(firstUpload)
    .mockResolvedValueOnce(uploadResponse("second-id"));
  vi.stubGlobal("fetch", fetchMock);

  const extension = createFileDndExtension();
  const firstMount = await mount(extension);
  const secondMount = await mount(extension, secondField);
  firstMount.drop();
  secondMount.drop();

  await vi.waitFor(() => expect(fetchMock).toHaveBeenCalledOnce());
  resolveFirst(uploadResponse("first-id"));
  await vi.waitFor(() =>
    expect(secondMount.setValue).toHaveBeenLastCalledWith(["second-id"]),
  );
  expect(firstMount.setValue).toHaveBeenLastCalledWith(["first-id"]);
  expect(
    new Headers(fetchMock.mock.calls[1][1].headers).get(
      "X-Freeform-Upload-Token",
    ),
  ).toBe("server-issued-token");
});
