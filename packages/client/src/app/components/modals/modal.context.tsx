import { NativeSlideout } from "@components/slideouts/slideout";
import type { GenericValue } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import cloneDeep from "lodash/cloneDeep";
import type React from "react";
import type { PropsWithChildren } from "react";
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
} from "react";
import { createPortal } from "react-dom";

import { ConfirmationDialog } from "./confirmation/confirmation";
import type { ConfirmationOptions } from "./confirmation/confirmation.types";

import { Modal } from "./modal";
import { useAnimateModals, useAnimateOverlay } from "./modal.animations";
import { ModalHub, ModalOverlay } from "./modal.styles";
import type { ModalConfig, ModalType } from "./modal.types";

type ContextType = {
  openModal: (
    modal: ModalType,
    modalData?: GenericValue,
    modalConfig?: ModalConfig,
  ) => void;
  openSlideout: (
    content: ModalType,
    data?: GenericValue,
    title?: string,
  ) => void;
  confirm: (options: ConfirmationOptions) => void;
  confirmDelete: (options: ConfirmationOptions) => void;
  closeModal: () => void;
};

const ModalContext = createContext<ContextType>({
  openModal: () => void {},
  openSlideout: () => void {},
  confirm: () => void {},
  confirmDelete: () => void {},
  closeModal: () => void {},
});

const ModalStatusContext = createContext(false);

export const useHasOpenModals = (): boolean => useContext(ModalStatusContext);

export const useModal = (): ContextType => useContext(ModalContext);

export const ModalProvider: React.FC<PropsWithChildren> = ({ children }) => {
  const [confirmation, setConfirmation] = useState<ConfirmationOptions>();
  const [slideout, setSlideout] = useState<{
    content: ModalType;
    data?: GenericValue;
    title?: string;
  }>();
  const [data, setData] = useState<GenericValue[]>([]);
  const [modals, setModals] = useState<ModalType[]>([]);
  const [configs, setConfigs] = useState<ModalConfig[]>([]);

  const closeModal = useCallback((): void => {
    setData((current) => current.slice(0, -1));
    setModals((current) => current.slice(0, -1));
    setConfigs((current) => current.slice(0, -1));
  }, []);

  const actions = useMemo<ContextType>(
    () => ({
      openModal: (modal, modalData, modalConfig) => {
        setData((current) => [...current, modalData]);
        setModals((current) => [...current, modal]);
        setConfigs((current) => [...current, modalConfig]);
      },
      openSlideout: (content, data, title) =>
        setSlideout({ content, data, title }),
      closeModal,
      confirm: setConfirmation,
      confirmDelete: setConfirmation,
    }),
    [closeModal],
  );

  useEffect(() => {
    if (!modals.length) return;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, [modals]);

  const instant =
    configs.at(-1)?.animation === "instant" ||
    window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
  const overlayAnimation = useAnimateOverlay(modals.length > 0, instant);
  const transitions = useAnimateModals(modals, instant);

  return (
    <ModalContext.Provider value={actions}>
      <ModalStatusContext.Provider
        value={modals.length > 0 || !!slideout || !!confirmation}
      >
        {children}
      </ModalStatusContext.Provider>
      {createPortal(
        <ModalHub>
          <ModalOverlay
            style={overlayAnimation}
            className={classes(!modals.length && "inactive")}
          >
            {transitions((style, ModalContent, _, index) => (
              <Modal
                key={index}
                closeModal={closeModal}
                style={style}
                config={cloneDeep(configs[index])}
              >
                <ModalContent
                  closeModal={closeModal}
                  data={cloneDeep(data[index])}
                />
              </Modal>
            ))}
          </ModalOverlay>
        </ModalHub>,
        document.body,
      )}
      {slideout && (
        <NativeSlideout
          content={slideout.content}
          data={slideout.data}
          title={slideout.title}
          onClose={() => setSlideout(undefined)}
        />
      )}
      {confirmation && (
        <ConfirmationDialog
          {...confirmation}
          onClose={() => setConfirmation(undefined)}
        />
      )}
    </ModalContext.Provider>
  );
};
