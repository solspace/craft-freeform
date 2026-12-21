import { Icon as InlineIcon } from "@ff-client/assets/icons/icon";
import { colors } from "@ff-client/styles/variables";
import type React from "react";
import styled from "styled-components";

const chunkWidth = 22;

export const PreviewWrapper = styled.div`
  &.disabled {
    user-select: none;
    pointer-events: none;
    opacity: 0.3;

    transition: opacity 0.2s ease-out;
  }
`;

export const SelectAll = styled.a`
  cursor: pointer;
  display: block;

  color: ${colors.link} !important;
  margin-bottom: 10px;

  &:hover {
    cursor: pointer;
  }
`;

export const FileList = styled.div`
  padding: 10px;

  background: light-dark(#f4f7fd, var(--input-bg, #f4f7fd));
  border: 1px solid light-dark(#e1e5ea, var(--hairline-color, #e1e5ea));
  border-radius: 3px;
`;

type LabelProps = {
  $light?: boolean;
};

export const Label = styled.label<LabelProps>`
  cursor: pointer;
  user-select: none;

  flex: 1;
  padding: 0 4px;

  text-align: left;
  font-weight: ${({ $light }) => ($light ? "normal" : "bold")};

  small {
    padding-left: 20px;
    font-size: 10px;
    opacity: 0.7;
  }
`;

export const Blocks = styled.div`
  display: flex;
  justify-content: start;
  align-items: center;
`;

type SpacerProps = {
  $width?: number;
  $dash?: boolean;
};

export const Spacer = styled.div<SpacerProps>`
  position: relative;
  flex-basis: ${({ $width = 1 }) => $width * chunkWidth}px;

  &:before {
    content: '';

    position: absolute;
    left: 2px;
    right: 2px;
    top: -1px;

    display: ${({ $dash }) => ($dash ? "block" : "none")};
    height: 2px;

    background: light-dark(#b9c6d7, var(--hairline-color, #b9c6d7));
  }
`;

export const BlockItem = styled.div`
  display: flex;
  justify-content: center;
  align-items: center;

  flex: 0 0 ${chunkWidth}px;
  height: 24px;
`;

export const Icon = styled.span`
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
  flex: 0 0 ${chunkWidth}px;
  font-size: 18px;

  text-align: center;

  width: 18px;
  height: 18px;

  svg {
    width: 100%;
    height: 100%;
  }
`;

export const Directory: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="folder" />
    </Icon>
  );
};

export const File: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="fileCode" />
    </Icon>
  );
};

export const FormIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="clipboard" />
    </Icon>
  );
};

export const FormGroupIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="folderBookmark" />
    </Icon>
  );
};

export const FavoritesIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="fileHeart" />
    </Icon>
  );
};

export const SubmissionIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="inboxIn" />
    </Icon>
  );
};

export const NotificationIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="envelope" />
    </Icon>
  );
};

export const PdfTemplateIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="filePdf" />
    </Icon>
  );
};

export const WrapperTemplateIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="fileDashed" />
    </Icon>
  );
};

export const FormattingIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="fileCode" />
    </Icon>
  );
};

export const SuccessIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="fileCheck" />
    </Icon>
  );
};

export const IntegrationIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="gearCode" />
    </Icon>
  );
};

export const SettingsIcon: React.FC = () => {
  return (
    <Icon>
      <InlineIcon name="gear" />
    </Icon>
  );
};

type ListItemProps = {
  $selected?: boolean;
};

export const ListItem = styled.li<ListItemProps>`
  &.selectable:not(.selected) {
    ${Label}, ${Icon}, ${Spacer} {
      opacity: 0.7;
      transition: opacity 0.2s ease-out;
    }
  }
`;
