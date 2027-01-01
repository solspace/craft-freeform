import { Dropdown } from "@components/elements/custom-dropdown/dropdown";
import { useModal } from "@components/modals/modal.context";
import translate from "@ff-client/utils/translations";
import { createElement, useState } from "react";
import styled from "styled-components";
import type { TinyMCE } from "tinymce";

import type { PushState } from "./template.modal";
import type {
  NotificationTemplateDefaults,
  TemplateSampleFields,
} from "./template.modal.queries";

const fields = ["name", "handle", "description", "subject", "body"] as const;
const pickFields = (source: PushState): TemplateSampleFields =>
  Object.fromEntries(
    fields.map((field) => [field, source[field] || ""]),
  ) as TemplateSampleFields;

const sampleIcons: Record<string, string> = {
  "team-notification": "users",
  "visitor-confirmation": "envelope-circle-check",
  "booking-request": "calendar-days",
  "support-request": "life-ring",
};

type Props = {
  defaults: NotificationTemplateDefaults;
  value: PushState;
  onChange: (fields: TemplateSampleFields) => void;
};

export function TemplateStartingPoint({ defaults, value, onChange }: Props) {
  const { confirm } = useModal();
  const [selected, setSelected] = useState("");
  const [baseline, setBaseline] = useState(() => pickFields(defaults));
  const options = [
    {
      id: "",
      name: translate("Default template"),
      fields: pickFields(defaults),
      icon: "file-lines",
    },
    ...(defaults.samples ?? []).map((sample) => ({
      ...sample,
      icon: sampleIcons[sample.id] ?? "envelope",
    })),
  ];

  const choose = (sampleId: string) => {
    if (sampleId === selected) return;
    const option = options.find((option) => option.id === sampleId);
    if (!option) return;
    const apply = () => {
      onChange(option.fields);
      setBaseline(option.fields);
      setSelected(sampleId);
    };
    const comparable = (field: (typeof fields)[number], content: string) => {
      const editor = (window as Window & { tinymce?: TinyMCE }).tinymce
        ?.activeEditor;
      return field === "body" && editor?.initialized
        ? editor.serializer.serialize(editor.dom.create("div", {}, content), {
            getInner: true,
          })
        : content;
    };
    if (
      fields.some(
        (field) =>
          comparable(field, value[field] || "") !==
          comparable(field, baseline[field]),
      )
    ) {
      confirm({
        title: translate("Use this starting point?"),
        message: translate(
          "Your changes to the template name and content will be replaced.",
        ),
        confirmLabel: translate("Use template"),
        destructive: false,
        onConfirm: apply,
      });
    } else {
      apply();
    }
  };

  return (
    <Picker>
      <span>{translate("Start from")}</span>
      <TemplateDropdown
        ariaLabel={translate("Start from")}
        showSelectedIcon
        value={selected}
        onChange={choose}
        options={options.map(({ id, name, icon }) => ({
          value: id,
          label: name,
          icon: createElement("craft-icon", {
            name: icon,
            "aria-hidden": true,
          }),
        }))}
      />
    </Picker>
  );
}

const Picker = styled.div`
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 5px;
  margin-bottom: 16px;

  > span { font-weight: 700; }
`;

const TemplateDropdown = styled(Dropdown)`
  width: min(100%, 32rem);
`;
