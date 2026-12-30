import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { expect, it, vi } from "vitest";

const template = readFileSync(
  resolve(
    process.cwd(),
    "../plugin/src/templates/settings/_security-checkup.twig",
  ),
  "utf8",
);
const script = template.match(/\{% js %\}([\s\S]*?)\{% endjs %\}/)![1];

it("posts Twig Scan to the form URL when Craft supplies a hidden action field", async () => {
  const url = "/admin/freeform/settings/security-checkup?tab=twig-scan";
  const action = "freeform/settings/scan-security-twig";
  const doc = document.implementation.createHTMLDocument();
  doc.body.innerHTML = `
    <div class="ff-security-checkup" id="twig-scan">
      <section id="ff-twig-scan">
        <form action="${url}" data-twig-scan-form>
          <input type="hidden" name="action" value="${action}">
          <input type="hidden" name="CRAFT_CSRF_TOKEN" value="test-token">
          <button type="submit">Scan Twig usage</button><span class="spinner" hidden></span>
        </form>
        <div data-twig-scan-running hidden></div><div data-twig-scan-error hidden></div>
      </section>
    </div>`;

  const form = doc.querySelector("form")!;
  // Match browsers where the named input shadows the form's native action property.
  Object.defineProperty(form, "action", {
    value: form.querySelector('input[name="action"]'),
  });
  const fetch = vi.fn<typeof globalThis.fetch>().mockResolvedValue(
    new Response(
      JSON.stringify({
        html: '<section id="ff-twig-scan"><div data-twig-scan-results>1 saved item scanned.</div></section>',
      }),
    ),
  );
  new Function("document", "sessionStorage", "fetch", "setTimeout", script)(
    doc,
    { getItem: () => null, setItem: vi.fn() },
    fetch,
    (callback: () => void) => callback(),
  );

  form.querySelector("button")!.click();

  expect(fetch).toHaveBeenCalledExactlyOnceWith(url, {
    method: "POST",
    headers: { Accept: "application/json" },
    body: expect.any(FormData),
  });
  const body = fetch.mock.calls[0][1]?.body as FormData;
  expect(body.get("action")).toBe(action);
  expect(body.get("CRAFT_CSRF_TOKEN")).toBe("test-token");
  await vi.waitFor(() => {
    expect(doc.querySelector("[data-twig-scan-results]")?.textContent).toBe(
      "1 saved item scanned.",
    );
  });
});
