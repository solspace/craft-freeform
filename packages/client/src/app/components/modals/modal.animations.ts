import type { SpringValues, TransitionFn } from "@react-spring/web";
import { useSpring, useTransition } from "@react-spring/web";

import type { ModalType } from "./modal.types";

export const useAnimateOverlay = (
  active: boolean,
  immediate = false,
): SpringValues<{ opacity: number }> =>
  useSpring({
    to: {
      opacity: active ? 1 : 0,
    },
    immediate,
    config: { duration: active ? 120 : 75 },
  });

export const useAnimateModals = (
  modals: ModalType[],
  immediate = false,
): TransitionFn<ModalType, { y: number; opacity: number }> => {
  return useTransition(modals, {
    immediate,
    from: {
      y: 8,
      opacity: 0,
    },
    enter: {
      y: 0,
      opacity: 1,
    },
    leave: {
      y: 8,
      opacity: 0,
    },
    config: (_modal, _index, phase) => ({
      duration: phase === "leave" ? 75 : 120,
    }),
  });
};
