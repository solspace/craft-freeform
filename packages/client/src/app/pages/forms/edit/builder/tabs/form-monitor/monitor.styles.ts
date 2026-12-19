import { colors, spacings } from "@ff-client/styles/variables";
import type { FMTestStatus } from "@ff-client/types/form-monitor";
import styled, { css } from "styled-components";

export const FormMonitorWrapper = styled.div`
  display: flex;
  flex-direction: column;
  gap: ${spacings.lg};
  padding: ${spacings.xl};
  padding-block-start: var(--freeform-builder-padding-block, calc(var(--c-spacing-lg) + var(--c-spacing-md)));
  background: light-dark(${colors.white}, ${colors.surface});
  height: 100%;
  flex: 1;
`;

export const MonitorWrapper = styled.div`
  display: flex;
  flex-grow: 1;
  height: 100%;
`;

const sizeStyles = {
  sm: css`
    font-size: 10px;
    padding: 2px 6px;
    gap: 4px;
  `,
  md: css`
    font-size: 12px;
    padding: 2px 6px;
    gap: 6px;
  `,
  lg: css`
    font-size: 14px;
    padding: 2px 6px;
    gap: 8px;
  `,
  xl: css`
    font-size: 16px;
    padding: 6px 10px 6px 6px;
    gap: 6px;
    width: fit-content;
  `,
};

const dotSizeStyles = {
  sm: css`
    width: 8px;
    height: 8px;
  `,
  md: css`
    width: 10px;
    height: 10px;
  `,
  lg: css`
    width: 12px;
    height: 12px;
  `,
  xl: css`
    width: 20px;
    height: 20px;
  `,
};

type Size = "sm" | "md" | "lg" | "xl";

export const StatusIndicator = styled.div<{
  $status: FMTestStatus;
  $size?: Size;
}>`
  display: inline-flex;
  align-items: center;
  font-weight: 500;
  line-height: 1.5;
  text-transform: uppercase;
  border-radius: 999px;
  ${({ $size = "sm" }) => sizeStyles[$size]}
  ${({ $status }) =>
    ($status === "success" || $status === "active") &&
    css`
      --ff-monitor-status-dot: ${colors.enabled};
    `}
  background-color: ${({ $status }) => {
    switch ($status) {
      case "success":
      case "active":
        return "var(--c-color-success-fill-quiet)";
      case "failed":
        return "light-dark(rgba(239, 68, 68, 0.2), var(--bg-error))";
      case "pending":
        return "rgba(55, 65, 81, 0.2)";
      case "inactive":
        return "rgba(107, 114, 128, 0.2)";
      default:
        return "rgba(156, 163, 175, 0.2)";
    }
  }};
  color: ${({ $status }) => {
    switch ($status) {
      case "success":
      case "active":
        return "var(--c-color-success-on-quiet)";
      case "failed":
        return colors.error;
      case "pending":
        return colors.gray700;
      case "inactive":
        return colors.gray600;
      default:
        return colors.gray600;
    }
  }};
`;

export const StatusDot = styled.span<{
  $size?: "sm" | "md" | "lg" | "xl";
  $status?:
    | "success"
    | "failed"
    | "pending"
    | "disabled"
    | "active"
    | "inactive";
}>`
  display: inline-block;
  flex-shrink: 0;
  border-radius: 50%;
  background-color: var(--ff-monitor-status-dot, currentColor);
  position: relative;
  ${({ $size = "sm" }) => dotSizeStyles[$size]}

  ${({ $status }) =>
    $status === "pending" &&
    css`
      background-color: transparent;
      color: currentColor;

      svg {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 100%;
        height: 100%;
        animation: spin 2s linear infinite;
      }

      @keyframes spin {
        from {
          transform: translate(-50%, -50%) rotate(0deg);
        }
        to {
          transform: translate(-50%, -50%) rotate(360deg);
        }
      }
    `}
`;

export const ErrorMessage = styled.div`
  color: ${colors.red600};
  font-size: 14px;
  line-height: 1.5;
  padding: ${spacings.xl};
  background: light-dark(${colors.white}, ${colors.surface});
  width: 100%;
  height: 100%;
`;
