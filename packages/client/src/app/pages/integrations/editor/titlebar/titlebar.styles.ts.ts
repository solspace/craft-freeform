import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";
import { integrationStatusColors } from "../../integration-status.styles";

export const Title = styled.div`
  display: flex;
  align-items: center;
  gap: 10px;

  > span {
    font-size: 20px;
    font-weight: bold;
    color: light-dark(#414141, ${colors.text});
  }
`;

export const VersionString = styled.small`
  margin-top: 6px;

  font-size: 12px;
  font-weight: normal;
  font-family: monospace;
  color: light-dark(${colors.gray300}, ${colors.muted});
`;

export const FavoriteButton = styled.button`
  cursor: pointer;

  display: flex;
  align-items: center;
  justify-content: center;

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
  svg {
    width: 30px;
    height: 30px;
  }

  &.spinning {
    animation: spin 2s linear infinite;
    fill: light-dark(${colors.gray300}, ${colors.muted});
  }
`;

export const AuthChecker = styled.div`
  display: grid;
  grid-template-columns: min-content auto;
  grid-template-rows: auto;

  align-items: center;
  gap: 10px;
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
  flex-wrap: nowrap;
  display: inline-flex;
  align-items: center;
  gap: 5px;

  width: fit-content;
  padding: 3px 8px;

  border-radius: 100px;
  text-transform: uppercase;
  font-size: 12px;
  font-weight: bold;

  &.authorized {
    background-color: rgba(34, 197, 94, 0.2);

    ${Dot} {
      background: #27ae60;
      border: 1px solid #27ae60;
    }
  }

  &.unauthorized {
    background-color: rgba(51, 197, 255, 0.2);

    ${Dot} {
      background: rgba(51, 197, 255, 1);
      border: 1px solid rgba(51, 197, 255, 1);
    }
  }

  &.pending {
    background-color: rgba(55, 65, 81, 0.05);

    ${Dot} {
      background: #ccd1d6;
      border: 1px solid #ccd1d6;
    }
  }

  &.error {
    background-color: rgba(239, 68, 68, 0.2);

    ${Dot} {
      background: #d0021b;
      border: 1px solid #d0021b;
    }
  }
`;

export const RemoveButtonWrapper = styled.div`
  margin-left: auto;

  > button,
  svg {
    width: 30px;
    height: 30px;
  }
`;

export const Actions = styled.div`
  display: flex;
  gap: 5px;
`;

export const Action = styled.a`
  display: inline-flex;
  align-items: center;
  gap: 5px;

  font-size: 12px;

  &.info-button {
    background-color: light-dark(${colors.blue100}, var(--bg-selection-light));

    &:hover {
      background-color: light-dark(${colors.blue200}, var(--ui-control-hover-bg-color));
    }
  }

  i,
  svg {
    font-size: 14px;
    width: 16px;
    height: 16px;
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
