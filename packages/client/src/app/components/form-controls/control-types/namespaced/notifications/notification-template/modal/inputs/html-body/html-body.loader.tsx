import { ControlBlock } from "@components/form-controls/control.block";
import { loadTinyMce } from "@components/form-controls/control-types/wysiwyg/load-tinymce";
import translate from "@ff-client/utils/translations";
import { queryOptions, useQuery } from "@tanstack/react-query";

import type { InputControl } from "../../template.modal.types";
import { registerFormTokens } from "./tokens/tokens.plugin";

export const notificationBodyEditorQuery = queryOptions({
  queryKey: ["notification-body-editor"],
  queryFn: async () => {
    const { default: tinymce } = await loadTinyMce();
    registerFormTokens(tinymce);
    return (await import("./html-body")).HtmlBodyInput;
  },
  staleTime: Infinity,
  gcTime: Infinity,
  retry: false,
});

export const HtmlBodyInput = (props: InputControl) => {
  const {
    data: BodyEditor,
    isError,
    refetch,
  } = useQuery(notificationBodyEditorQuery);

  if (BodyEditor) return <BodyEditor {...props} />;

  return (
    <ControlBlock {...props}>
      {isError ? (
        <div role="alert">
          {translate("Could not load the editor.")}
          <button type="button" className="btn" onClick={() => void refetch()}>
            {translate("Try again")}
          </button>
        </div>
      ) : (
        <p role="status">{translate("Loading editor…")}</p>
      )}
    </ControlBlock>
  );
};
