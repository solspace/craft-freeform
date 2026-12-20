import { LoadingText } from "@components/loaders/loading-text/loading-text";
import { ModalFooter, ModalHeader } from "@components/modals/modal.styles";
import type { ModalContainerProps } from "@components/modals/modal.types";
import { useSiteContext } from "@ff-client/contexts/site/site.context";
import { QKGroups } from "@ff-client/queries/form-groups";
import { QKForms } from "@ff-client/queries/forms";
import translate from "@ff-client/utils/translations";
import { useQueryClient } from "@tanstack/react-query";
import axios from "axios";
import DOMPurify from "dompurify";
import type React from "react";
import type { ChangeEvent } from "react";
import { useId, useState } from "react";

import { DeleteFormDialog, FormWrapper } from "./modal.form.styles";

export const DeleteFormModal: React.FC<ModalContainerProps> = ({
  data,
  closeModal,
}) => {
  const [inputValue, setInputValue] = useState("");
  const [isDeleting, setIsDeleting] = useState(false);
  const [error, setError] = useState("");
  const inputId = useId();
  const titleId = useId();
  const descriptionId = useId();
  // Translate separately so the confirmation stays a single, simple word.
  const confirmationWord = translate("delete");
  const enabled =
    inputValue.normalize("NFC").toUpperCase() ===
    confirmationWord.normalize("NFC").toUpperCase();

  const queryClient = useQueryClient();
  const { getCurrentHandleWithFallback } = useSiteContext();

  const handleChange = (event: ChangeEvent<HTMLInputElement>): void => {
    setInputValue(event.target.value);
  };

  const handleDelete = async (): Promise<void> => {
    if (!enabled || isDeleting) {
      return;
    }

    setIsDeleting(true);
    setError("");

    try {
      await axios.post(`/api/forms/delete`, { id: data?.form.id });
      await queryClient.invalidateQueries({
        queryKey: QKGroups.all(getCurrentHandleWithFallback()),
      });
      await queryClient.invalidateQueries({
        queryKey: QKForms.all(getCurrentHandleWithFallback()),
      });

      setInputValue("");

      closeModal();
    } catch (error) {
      setError(
        (axios.isAxiosError(error) && error.response?.data?.message) ||
          translate("The form could not be moved to Trash."),
      );
    } finally {
      setIsDeleting(false);
    }
  };

  return (
    <DeleteFormDialog
      as="form"
      role="dialog"
      aria-modal="true"
      aria-labelledby={titleId}
      aria-describedby={descriptionId}
      onSubmit={(event) => {
        event.preventDefault();
        void handleDelete();
      }}
    >
      <ModalHeader>
        <h1 id={titleId}>{data?.form.name}</h1>
      </ModalHeader>

      <FormWrapper>
        <p id={descriptionId}>
          {translate(
            "This form and its submissions will move to Trash. You can restore them from the Forms dashboard.",
          )}
        </p>
        <div className="confirmation-field">
          <label
            htmlFor={inputId}
            dangerouslySetInnerHTML={{
              __html: DOMPurify.sanitize(
                translate(
                  "To delete this form, type <strong>{word}</strong> below (case-insensitive):",
                  { word: confirmationWord.toUpperCase() },
                ),
              ),
            }}
          />
          <input
            id={inputId}
            type="text"
            autoFocus={true}
            value={inputValue}
            autoComplete="off"
            spellCheck={false}
            onChange={handleChange}
            className="text fullwidth"
          />
        </div>
        {error && (
          <p className="error" role="alert">
            {error}
          </p>
        )}
      </FormWrapper>

      <ModalFooter>
        <button type="button" className="btn cancel" onClick={closeModal}>
          {translate("Cancel")}
        </button>
        <button
          type="submit"
          className="btn submit"
          disabled={!enabled || isDeleting}
        >
          <LoadingText
            loadingText={translate("Deleting")}
            loading={isDeleting}
            spinner
          >
            {translate("Delete")}
          </LoadingText>
        </button>
      </ModalFooter>
    </DeleteFormDialog>
  );
};
