import { ActionMenu } from "@components/action-menu/action-menu";
import translate from "@ff-client/utils/translations";
import type React from "react";

type Props = {
  onDelete: () => void;
  onEdit: () => void;
};

export const ABTestActions: React.FC<Props> = ({ onDelete, onEdit }) => (
  <ActionMenu
    choices={[
      {
        icon: "pencil",
        label: translate("Edit"),
        onClick: onEdit,
      },
      {
        destructive: true,
        icon: "trash-can",
        label: translate("Delete"),
        onClick: onDelete,
      },
    ]}
  />
);
