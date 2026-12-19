import { appendBodyHtml, appendHeadHtml, CpContainer, registerPage, t, useAppLayout } from "@craftcms/cp";
import { defineComponent, h, onBeforeUnmount, onMounted, ref, watch } from "vue";

registerPage("freeform::Client", defineComponent({
  props: {
    config: { type: Object, required: true },
    clientUrl: { type: String, required: true },
    headHtml: String,
    bodyHtml: String,
  },
  setup(props) {
    useAppLayout({ contentMaxWidth: false });

    const container = ref();
    const failed = ref(false);
    const cleanup = [];
    let active = true;

    function remember(dispose) {
      if (dispose && active) cleanup.push(dispose);
      else dispose?.();
    }

    onMounted(() => {
      document.body.classList.add("freeform-cp");
    });

    watch(container, async (element) => {
      if (!element) return;
      try {
        if (props.headHtml) remember(await appendHeadHtml(props.headHtml));
        if (!active) return;
        if (props.bodyHtml) remember(await appendBodyHtml(props.bodyHtml));
        await window.freeformCpApiReady;
        if (!active) return;
        await import(props.clientUrl);
        if (active) {
          let mounted = false;
          window.dispatchEvent(new CustomEvent("freeform:mount-client", {
            detail: {
              target: element,
              setDisposer(dispose) {
                mounted = true;
                remember(dispose);
              },
            },
          }));
          if (!mounted) throw new Error("Freeform client did not mount");
        }
      } catch (error) {
        if (!active) return;
        failed.value = true;
        console.error(error);
      }
    });

    onBeforeUnmount(() => {
      active = false;
      while (cleanup.length) cleanup.pop()();
      document.body.classList.remove("freeform-cp");
    });

    return () => h(CpContainer, null, () => [
      h("div", {
        id: "freeform-config",
        "data-config": JSON.stringify(props.config),
        hidden: true,
      }),
      h("div", { id: "freeform-client", "data-freeform-native": "", ref: container }),
      failed.value && h("p", { role: "alert" }, t("Could not load Freeform.", undefined, "freeform")),
    ]);
  },
}));
