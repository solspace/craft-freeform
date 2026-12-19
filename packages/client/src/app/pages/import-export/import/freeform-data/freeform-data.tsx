import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { Instructions } from "@components/form-controls/control.styles";
import { FormErrorList } from "@components/form-controls/error-list";
import { Label } from "@components/form-controls/label.styles";
import { ContentContainer } from "@components/layout/blocks/content-container";
import { Field } from "@components/layout/blocks/field";
import { LoadingText } from "@components/loaders/loading-text/loading-text";
import translate from "@ff-client/utils/translations";
import { generateUrl } from "@ff-client/utils/urls";
import axios from "axios";
import type React from "react";
import type { ChangeEventHandler } from "react";
import { useRef, useState } from "react";

import { Preview } from "../../common/preview/preview";
import { Progress } from "../../common/progress/progress";
import { useProgressEvent } from "../../common/progress/progress.hooks";
import { Strategy } from "../../common/strategy/strategy";
import { isAllOptionsEmpty } from "../../export/export.operations";
import { TransferButton } from "../../index.styles";
import {
  createImportOptions,
  type FormImportData,
  type ImportOptions,
  type StrategyCollection,
} from "../import.types";

import { FileInput, FileWrapper } from "./freeform-data.styles";
import type { AvailableOptionResponse } from "./freeform-data.types";

export const ImportFreeformData: React.FC = () => {
  const [fileToken, setFileToken] = useState<string>();
  const [availableOptions, setAvailableOptions] = useState<FormImportData>();
  const [errors, setErrors] = useState<string[]>();
  const password = useRef<string>(undefined);

  const [options, setOptions] = useState<ImportOptions>(createImportOptions());

  const progressEvent = useProgressEvent();
  const active = progressEvent.progress.active;

  const onChange: ChangeEventHandler<HTMLInputElement> = async (event) => {
    setErrors(undefined);
    setFileToken(undefined);
    const file = event.target.files?.[0];

    if (!file) {
      return;
    }

    const formData = new FormData();
    formData.append("file", file);

    if (password.current) {
      formData.append("password", password.current);
    }

    try {
      const { data } = await axios.post<AvailableOptionResponse>(
        "/api/import/file",
        formData,
        {
          headers: { "Content-Type": "multipart/form-data" },
        },
      );

      setAvailableOptions(data.options);
      setFileToken(data.token);
    } catch (error) {
      setErrors(error?.errors?.import?.file);

      if (error.status === 403) {
        password.current = undefined;
        const userPassword = prompt(translate("Enter password"));
        if (!userPassword) {
          return;
        }

        password.current = userPassword;
        onChange(event);
      }
    }
  };

  const onImport = async (): Promise<void> => {
    if (!fileToken || active || isAllOptionsEmpty(options)) {
      return;
    }

    progressEvent.clearProgress();

    const { data } = await axios.post("/api/import/prepare", {
      exporter:
        "\\Solspace\\Freeform\\Bundles\\Backup\\Export\\FileExportReader",
      options: {
        ...options,
        fileToken,
      },
    });

    const url = generateUrl(`/api/import?server-token=${data.token}`);
    progressEvent.triggerProgress(url);
  };

  return (
    <ContentContainer>
      <Breadcrumb id="import" label="Import" url="import/forms" />
      <Breadcrumb id="import-forms" label="Freeform Data" url="import/forms" />

      <FileWrapper>
        <Label htmlFor="freeform-import-zip">
          {translate("Upload a Freeform Export zip file")}
        </Label>
        <FileInput
          id="freeform-import-zip"
          aria-describedby="freeform-import-zip-help"
          type="file"
          onChange={onChange}
          accept=".zip"
          disabled={active}
        />
        <Instructions id="freeform-import-zip-help">
          {translate("Accepts `.zip` files. Only upload files that you trust.")
            .split("`.zip`")
            .flatMap((text, index) =>
              index ? [<code key={index}>.zip</code>, text] : [text],
            )}
        </Instructions>
        <FormErrorList errors={errors} />
      </FileWrapper>

      {availableOptions && (
        <>
          <Field
            label={translate("Select Data")}
            instructions={translate(
              "Please select the data you want to import.",
            )}
          >
            <Preview
              disabled={active}
              data={availableOptions}
              options={options}
              onUpdate={(opts) => setOptions({ ...options, ...opts })}
            />
          </Field>

          <Strategy
            data={availableOptions}
            strategy={options.strategy}
            disabled={active}
            onUpdate={(strategy: StrategyCollection) =>
              setOptions((prev) => ({
                ...prev,
                strategy,
              }))
            }
          />

          <Field>
            <TransferButton
              type="button"
              onClick={onImport}
              disabled={!fileToken || active || isAllOptionsEmpty(options)}
            >
              <LoadingText
                loadingText={translate("Processing...")}
                loading={active}
                spinner
              >
                {translate("Begin Import")}
              </LoadingText>
            </TransferButton>
          </Field>

          <Progress
            label={translate("Import")}
            finishLabel={translate("Import completed successfully!")}
            event={progressEvent}
          />
        </>
      )}
    </ContentContainer>
  );
};
