import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";
import { integrationStatusColors } from "../../integration-status.styles";

export const Title = styled.div`
  display: flex;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 8px;
`;

export const TitleContent = styled.div`
  display: flex;
  flex: 1 1 378px;
  min-width: 0;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px 16px;
`;

export const Identity = styled.div`
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 10px;
`;

export const IdentityLabel = styled.div`
  display: flex;
  min-width: 0;
  align-items: last baseline;
  gap: 10px;

  > span {
    font-size: 20px;
    font-weight: bold;
    color: light-dark(#414141, ${colors.text});
    overflow-wrap: anywhere;
  }
`;

export const VersionString = styled.small`
  flex: none;

  font-size: 12px;
  font-weight: normal;
  font-family: monospace;
  color: light-dark(${colors.gray300}, ${colors.muted});
`;

export const FavoriteButton = styled.button`
  flex: none;
  cursor: pointer;

  display: flex;
  align-items: center;
  justify-content: center;

  width: 30px;
  height: 30px;
  padding: 0;

  svg {
    width: 20px;
    height: 20px;

    .star-filler {
      fill: transparent;
    }
  }

  &:hover {
    svg {
      fill: ${colors.yellow600};
    }
  }

  &.active {
    svg,
    svg .star-filler {
      fill: ${colors.yellow500};
    }
  }
`;

export const Icon = styled.div`
  flex: none;

  svg {
    display: block;
    width: 30px;
    height: 30px;
  }

  &.spinning {
    animation: spin 2s linear infinite;
    fill: light-dark(${colors.gray300}, ${colors.muted});
  }
`;

export const AuthChecker = styled.div`
  display: flex;
  max-width: 100%;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
`;

export const Dot = styled.div`
  flex: 0 0 10px;

  display: block;
  width: 10px;
  height: 10px;

  border-radius: 10px;
`;

export const MessageBox = styled.div`
  flex: 1;
  white-space: nowrap;
`;

export const Indicator = styled.div`
  display: inline-flex;
  align-items: center;
  gap: 5px;

  width: fit-content;
  padding: 3px 10px;

  border-radius: 100px;
  text-transform: uppercase;
  font-size: 12px;
  font-weight: bold;

  > svg {
    display: block;
    flex: none;
    width: 14px;
    height: 14px;
  }

  &[data-state="authorized"],
  &[data-state="saved"] {
    background-color: var(--bg-success, ${colors.teal100});
    color: var(--fg-success, ${colors.teal700});
  }

  &[data-state="unauthorized"] {
    background-color: rgba(51, 197, 255, 0.2);

    ${Dot} {
      background: rgba(51, 197, 255, 1);
      border: 1px solid rgba(51, 197, 255, 1);
    }
  }

  &[data-state="pending"] {
    background-color: ${colors.mutedSurface};

    svg {
      color: ${colors.muted};
    }

    @media (prefers-reduced-motion: reduce) {
      .spinner-path {
        animation: none;
      }
    }
  }

  &[data-state="error"] {
    background-color: var(--bg-error, ${colors.red100});
    color: var(--bg-disabled, ${colors.red600});
  }
`;

export const TitleUtilities = styled.div`
  display: flex;
  min-height: 30px;
  align-items: center;
  gap: 12px;
  margin-inline-start: auto;
`;

export const RemoveButtonWrapper = styled.div`
  display: flex;

  &:not(:first-child) {
    padding-inline-start: 8px;
    border-inline-start: 1px solid ${colors.border};
  }

  > button,
  svg {
    width: 30px;
    height: 30px;
  }
`;

export const Actions = styled.div`
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
`;

export const Action = styled.button`
  display: inline-flex;
  align-items: center;
  gap: 5px;

  &.btn {
    height: 30px;
    min-height: 30px;
    padding-inline: 8px;
    font-size: 13px;
    white-space: nowrap;
  }

  &[aria-disabled="true"] {
    opacity: 0.65;
    cursor: default;
  }

  &.btn:is(.outlined, .quiet, .instructions) {
    --button-bg: transparent;
    --button-bg--hover: var(--ui-control-hover-bg-color, ${colors.selectBackground});
    --button-border: 1px solid transparent;
    --button-border--hover: var(--button-border);
  }

  &.btn.outlined {
    --button-border: 1px solid ${colors.inputBorder};
  }

  &.btn.instructions {
    --button-bg: color-mix(in srgb, ${colors.link} 10%, ${colors.surface});
    --button-bg--hover: color-mix(in srgb, ${colors.link} 16%, ${colors.surface});
    font-weight: 600;
  }

  > span[aria-hidden="true"] {
    display: grid;
    width: 16px;
    height: 16px;
    place-items: center;
  }

  svg {
    display: block;
    width: 16px;
    height: 16px;
  }

  &.outlined svg {
    width: 14px;
    height: 14px;
  }
`;

export const ErrorBanner = styled.div`
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 8px 12px;

  border: 1px solid ${integrationStatusColors.error.border};
  border-radius: 5px;
  background-color: ${integrationStatusColors.error.background};
  color: ${integrationStatusColors.error.foreground};
  overflow-wrap: anywhere;

  > svg {
    flex: 0 0 1em;
    width: 1em;
    height: 1em;
    margin-top: 0.2em;
    fill: currentColor;
  }

  ul {
    margin: 0;
    padding: 0;
    list-style: none;
  }
`;
