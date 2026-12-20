export function initDigestSchedules(root: ParentNode = document): void {
  root
    .querySelectorAll<HTMLElement>("[data-digest-schedule]")
    .forEach((holder) => {
      if (holder.dataset.digestReady) return;
      const select = holder.querySelector<HTMLSelectElement>("select");
      const controls = holder.querySelector<HTMLElement>(
        "[data-digest-controls]",
      );
      const legacy = holder.querySelector<HTMLElement>("[data-digest-legacy]");
      const weekly = holder.querySelector<HTMLElement>("[data-digest-weekly]");
      const summary = holder.querySelector<HTMLElement>(
        "[data-digest-summary]",
      );
      if (
        !select ||
        !controls ||
        !legacy ||
        !weekly ||
        !summary ||
        !/^(?:-1|[0-6]|custom)$/.test(select.value)
      )
        return;
      holder.dataset.digestReady = "true";
      const modes =
        holder.querySelectorAll<HTMLButtonElement>("[data-digest-mode]");
      const days =
        holder.querySelectorAll<HTMLButtonElement>("[data-digest-day]");
      let weeklyDay = "1";
      const update = () => {
        const daily = select.value === "-1";
        const custom = select.value === "custom";
        const mode = daily ? "daily" : custom ? "custom" : "weekly";
        if (mode === "weekly") weeklyDay = select.value;
        weekly.hidden = mode !== "weekly";
        summary.hidden = custom;
        modes.forEach((button) => {
          const selected = button.dataset.digestMode === mode;
          button.setAttribute("aria-pressed", String(selected));
          if (button.localName === "craft-button")
            button.toggleAttribute("active", selected);
          button.disabled = select.disabled;
        });
        days.forEach((button) => {
          const selected = button.dataset.digestDay === weeklyDay;
          button.setAttribute("aria-pressed", String(selected));
          if (button.localName === "craft-button")
            button.toggleAttribute("active", selected);
          button.disabled = select.disabled;
        });
        const dayName =
          Array.from(days).find(
            (button) => button.dataset.digestDay === weeklyDay,
          )?.dataset.dayName || "";
        summary.textContent = daily
          ? holder.dataset.summaryDaily || ""
          : (holder.dataset.summaryWeekly || "").replace("{day}", dayName);
      };
      const choose = (value: string) => {
        if (select.disabled) return;
        select.value = value;
        select.dispatchEvent(new Event("change", { bubbles: true }));
      };
      modes.forEach((button) => {
        button.addEventListener("click", () => {
          const mode = button.dataset.digestMode;
          choose(
            mode === "daily" ? "-1" : mode === "custom" ? "custom" : weeklyDay,
          );
        });
      });
      days.forEach((button) => {
        button.addEventListener("click", () =>
          choose(button.dataset.digestDay!),
        );
      });
      select.addEventListener("change", update);
      legacy.hidden = true;
      controls.hidden = false;
      update();
    });
}
