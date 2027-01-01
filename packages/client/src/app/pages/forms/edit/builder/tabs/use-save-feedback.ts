import { type AppStore, useAppStore } from "@editor/store";
import PubSub from "@editor/store/middleware/pubsub";
import {
  TOPIC_ERRORS,
  TOPIC_SAVE,
  TOPIC_UPSERTED,
} from "@editor/store/middleware/state-persist";
import { useEffect, useState } from "react";

type SaveFeedback = "idle" | "saving" | "saved";

type SaveEvent = { getState: AppStore["getState"] };

export function useSaveFeedback(formUid: string | undefined): SaveFeedback {
  const { getState } = useAppStore();
  const [feedback, setFeedback] = useState<SaveFeedback>("idle");

  // biome-ignore lint/correctness/useExhaustiveDependencies: Reset pending feedback when the builder switches forms.
  useEffect(() => {
    setFeedback("idle");
    let startedAt: number | undefined;
    let timer: number | undefined;

    const showSaved = () => {
      setFeedback("saved");
      timer = window.setTimeout(() => setFeedback("idle"), 3000);
    };

    const unsubscribeSave = PubSub.subscribe<SaveEvent>(
      TOPIC_SAVE,
      (_, data) => {
        if (data.getState !== getState) return;

        window.clearTimeout(timer);
        startedAt = performance.now();
        setFeedback("saving");
      },
    );
    const unsubscribeSuccess = PubSub.subscribe<SaveEvent>(
      TOPIC_UPSERTED,
      (_, data) => {
        if (data.getState !== getState || startedAt === undefined) return;

        const remaining = 1000 - (performance.now() - startedAt);
        startedAt = undefined;
        if (remaining > 0) {
          timer = window.setTimeout(showSaved, remaining);
        } else {
          showSaved();
        }
      },
    );
    const unsubscribeError = PubSub.subscribe<SaveEvent>(
      TOPIC_ERRORS,
      (_, data) => {
        if (data.getState !== getState) return;

        window.clearTimeout(timer);
        startedAt = undefined;
        setFeedback("idle");
      },
    );

    return () => {
      window.clearTimeout(timer);
      unsubscribeSave();
      unsubscribeSuccess();
      unsubscribeError();
    };
  }, [formUid, getState]);

  return feedback;
}
