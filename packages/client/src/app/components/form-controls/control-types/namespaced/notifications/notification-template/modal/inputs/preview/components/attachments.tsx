import { type IconName, InlineIcon } from "@ff-client/assets/icons/inline-icon";
import { colors } from "@ff-client/styles/variables";
import type { FC } from "react";
import styled from "styled-components";

export type Attachment = {
  filename: string;
  mediaType: string;
  size: string;
};

type Props = {
  attachments: Attachment[];
};

export const Attachments: FC<Props> = ({ attachments }) => {
  return (
    <div>
      {attachments.map((attachment, index) => {
        const icon = getIconType(attachment.filename);
        return (
          <Item key={index}>
            {icon ? <InlineIcon name={icon} /> : <i aria-hidden="true" />}
            <span>{attachment.filename}</span>
            <Size>{attachment.size}</Size>
          </Item>
        );
      })}
    </div>
  );
};

const Item = styled.div`
  display: flex;
  align-items: center;
  gap: 4px;
`;

const Size = styled.span`
  font-weight: 700;
  font-size: 0.8em;
  color: ${colors.gray250};
`;

const getIconType = (filename: string): IconName | undefined => {
  switch (filename.split(".").pop()?.toLowerCase()) {
    case "pdf":
      return "filePdf";
    case "jpg":
    case "jpeg":
    case "png":
    case "gif":
    case "webp":
      return "fileImage";
    case "xlsx":
      return "fileSheet";
    case "doc":
      return "fileDoc";
    case "ppt":
      return "fileSlides";
    default:
      return undefined;
  }
};
