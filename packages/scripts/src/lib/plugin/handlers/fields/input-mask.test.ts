import type Freeform from "@components/front-end/plugin/freeform";
import { afterEach, expect, it, vi } from "vitest";
import InputMask from "./input-mask";

afterEach(() => {
  vi.unstubAllGlobals();
  document.body.replaceChildren();
});

it("mounts masks once per input, including rows added while the library loads", () => {
  const maskMarkup = '<input data-masked-input data-pattern="(000) 000-0000">';
  document.body.innerHTML = `<form>${maskMarkup}</form><form>${maskMarkup}</form>`;
  const [firstForm, secondForm] = document.querySelectorAll("form");
  const firstHandler = new InputMask({ form: firstForm } as Freeform);
  new InputMask({ form: secondForm } as Freeform);

  firstForm.insertAdjacentHTML("beforeend", maskMarkup);
  firstHandler.reload();
  const script = document.querySelector("script");
  expect(document.querySelectorAll("script")).toHaveLength(1);

  const mask = vi.fn();
  vi.stubGlobal("IMask", mask);
  script?.dispatchEvent(new Event("load"));
  expect(mask).toHaveBeenCalledTimes(3);

  firstForm.insertAdjacentHTML("beforeend", maskMarkup);
  firstHandler.reload();
  firstHandler.reload();
  expect(mask).toHaveBeenCalledTimes(4);
});
