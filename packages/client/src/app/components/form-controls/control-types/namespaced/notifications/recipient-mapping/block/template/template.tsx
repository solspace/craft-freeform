import { Dropdown } from "@components/elements/custom-dropdown/dropdown";
import { Icon } from "@ff-client/assets/icons/icon";
import type { OptionCollection } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import type React from "react";

import { useNotificationTemplates } from "../../../notification-template/notification-template.hooks";

import { TemplatesWrapper } from "./template.styles";

type Props = {
  id: string | number;
  onChange: (id: string | number) => void;
};

export const Template: React.FC<Props> = ({ id, onChange }) => {
  const { templates, isFetching, selectedTemplate } =
    useNotificationTemplates(id);

  if (isFetching) {
    return <TemplatesWrapper>loading...</TemplatesWrapper>;
  }

  const options: OptionCollection = [];

  if (templates?.form) {
    options.push({
      label: translate("Form Templates"),
      icon: <Icon name="clipboardCheck" />,
      children: templates.form.map((template) => ({
        label: template.name,
        value: template.id as string,
      })),
    });
  }

  if (templates?.global) {
    options.push({
      label: translate("Shared Templates"),
      icon: <Icon name="globe" />,
      children: templates.global.map((template) => ({
        label: template.name,
        value: template.id as string,
      })),
    });
  }

  return (
    <TemplatesWrapper>
      <Dropdown
        value={selectedTemplate?.id as string}
        options={options}
        emptyOption={"Use default template"}
        onChange={(selectedValue) => {
          if (/^[0-9]+$/.test(selectedValue)) {
            onChange(Number(selectedValue));
          }

          onChange(selectedValue);
        }}
      />
    </TemplatesWrapper>
  );
};
