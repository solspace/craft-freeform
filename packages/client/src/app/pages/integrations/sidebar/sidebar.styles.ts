import { scrollBar } from "@ff-client/styles/mixins";
import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";
import { integrationStatusColors } from "../integration-status.styles";

export const SidebarNavigation = styled.nav`
  display: flex;
  flex-direction: column;
  gap: 0;

  flex-basis: 250px;
  flex-shrink: 0;
  width: 300px;
  padding: 0;
  box-sizing: border-box;

  border-radius: ${borderRadius.lg} 0 0 ${borderRadius.lg};
  background: ${colors.gray050};
  box-shadow: inset -1px 0 0 0 rgb(154 165 177 / 25%);
`;

export const SearchWrapper = styled.div`
  display: grid;
  gap: 8px;
  padding: 22px ${spacings.md};
  border-bottom: 1px solid ${colors.hairline};
`;

export const CategoryList = styled.ul`
  position: relative;
  list-style: none;
  padding: ${spacings.lg} ${spacings.sm} 0;
  margin: 0;

  overflow-y: auto;
  ${scrollBar};
`;

export const Category = styled.li`
  margin: 0 0 ${spacings.xl};
`;

export const CategoryTitle = styled.h3`
  font-weight: bold;
  padding: 0 ${spacings.lg} 0;
  margin: 0 0 ${spacings.sm};
`;

export const IntegrationList = styled.ul`
  display: flex;
  flex-direction: column;
  gap: 5px;

  list-style: none;
  padding: 0 8px;
  margin: 0;
`;

export const StatusIndicator = styled.span`
  display: block;
  flex-shrink: 0;

  width: 12px;
  height: 12px;

  border-radius: 50%;
  border: 2px solid light-dark(${colors.gray300}, ${colors.muted});

  color: light-dark(${colors.gray300}, ${colors.muted});
  font-size: 10px;
  font-weight: bold;
  line-height: 8px;
  text-align: center;

  &.active {
    border-color: transparent;
    background-color: ${colors.teal500};
    color: light-dark(${colors.white}, ${colors.surface});
  }

  &.unsupported {
    border-style: dashed;
    border-width: 2px;
    border-color: ${colors.muted};
    color: light-dark(${colors.gray300}, ${colors.muted});
  }
`;

export const Integration = styled.li`
  > a {
    display: flex;
    gap: 5px;
    align-items: center;

    padding: 3px 10px;
    margin: 0;

    color: ${colors.gray700};
    text-decoration: none;
    border-radius: 4px;

    &.unsupported {
      opacity: 0.5;
    }

    &:hover,
    &.active {
      cursor: pointer;
      color: light-dark(${colors.white}, var(--text-color));

    }

    &:hover {
      background: light-dark(${colors.gray300}, var(--ui-control-hover-bg-color));

      .ff-integration-version { color: inherit; opacity: 0.8; }

      ${StatusIndicator} {
        &:not(.active) {
          border-color: ${colors.text};
        }

        &.active {
          background-color: ${colors.teal600};
        }
      }
    }

    &.active {
      background: light-dark(${colors.gray500}, var(--ui-control-selected-bg, var(--gray-500)));
      color: var(--ui-control-selected-color, #fff);

      &:hover {
        ${StatusIndicator} {
          &:not(.active) {
            border-color: currentColor;
          }

          &.active {
            background-color: ${colors.teal300};
          }
        }
      }

      .ff-integration-version { color: inherit; opacity: 0.8; }

      ${StatusIndicator} {
        &:not(.active) { border-color: currentColor; color: inherit; }
        &.active {
          background-color: ${colors.teal500};
          color: light-dark(${colors.gray700}, ${colors.surface});
        }
      }
    }
    &.integration-warning {
      --integration-status-accent: ${integrationStatusColors.warning.foreground};
      --integration-status-background: ${integrationStatusColors.warning.background};
      --integration-status-selected-accent: ${integrationStatusColors.warning.selectedAccent};
      --integration-status-selected-background: ${integrationStatusColors.warning.selectedBackground};
    }

    &.connection-error {
      --integration-status-accent: ${integrationStatusColors.error.foreground};
      --integration-status-background: ${integrationStatusColors.error.background};
      --integration-status-selected-accent: ${integrationStatusColors.error.selectedAccent};
      --integration-status-selected-background: ${integrationStatusColors.error.selectedBackground};
    }

    &:is(.integration-warning, .connection-error) {
      &:not(.active) {
        color: ${colors.text};
        background: var(--integration-status-background);

        &:hover {
          background: color-mix(in srgb, var(--integration-status-accent) 8%, var(--integration-status-background));
        }

        .ff-integration-version {
          color: inherit;
        }
      }

      &.active {
        --integration-status-accent: var(--integration-status-selected-accent);
        color: #fff;
        background: var(--integration-status-selected-background);

        .ff-integration-version {
          opacity: 1;
        }
      }

      &,
      &:hover,
      &.active:hover {
        ${StatusIndicator} {
          &:not(.active) {
            border-color: var(--integration-status-accent);
            color: var(--integration-status-accent);
          }

          &.active {
            background-color: var(--integration-status-accent);
            color: light-dark(#fff, #252019);
          }
        }
      }

      &.active ${StatusIndicator}.active {
        color: #252019;
      }
    }
  }
`;

export const StatusNavigationItem = styled(Integration)`
  > a {
    min-height: 34px;
    gap: 8px;
    font-weight: 600;

    > i {
      width: 14px;
      font-size: 14px;
      line-height: 1;
      text-align: center;
    }
  }
`;

export const StatusBadge = styled.span.attrs({ className: "badge" })<{
  $tone: "error" | "warning";
}>`
  --nav-item-badge-bg: ${({ $tone }) => integrationStatusColors[$tone].selectedBackground};
  --nav-item-badge-fg: var(--white, #fff);
  flex-shrink: 0;
  margin-inline-start: auto;
`;

export const IntegrationTitle = styled.span``;

export const Icon = styled.span`
  svg,
  i {
    width: 16px;
    height: 16px;
    font-size: 16px;
    line-height: 16px;

    vertical-align: middle;
  }
`;

export const Version = styled.span.attrs({
  className: "ff-integration-version",
})`
  font-size: 10px;
  color: light-dark(${colors.gray300}, ${colors.muted});
  margin-left: auto;
`;
