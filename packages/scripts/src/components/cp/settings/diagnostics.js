import { whenCpReady } from "@lib/cp/ready";

whenCpReady(() => {
  const root = document.getElementById("freeform-diagnostics");
  const button = document.getElementById("freeform-copy-diagnostics");
  const report = document.getElementById("freeform-diagnostic-report");
  const status = document.getElementById("freeform-diagnostic-copy-status");
  const disclosure = root?.querySelector(".ff-diag-report");
  if (!root || !button || !report || !status || !disclosure) return;

  let resetStatus;
  button.addEventListener("click", async () => {
    try {
      await navigator.clipboard.writeText(report.value);
      clearTimeout(resetStatus);
      status.dataset.state = "success";
      status.textContent = root.dataset.copySuccess;
      resetStatus = setTimeout(() => {
        status.textContent = "";
      }, 3000);
    } catch {
      clearTimeout(resetStatus);
      status.dataset.state = "fallback";
      disclosure.open = true;
      report.focus();
      report.select();
      status.textContent = root.dataset.copyFallback;
    }
  });
}, "body:has(#freeform-copy-diagnostics):has(#freeform-diagnostic-report):has(#freeform-diagnostic-copy-status)");
