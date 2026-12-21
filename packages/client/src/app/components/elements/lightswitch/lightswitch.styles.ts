import { beziers, colors } from "@ff-client/styles/variables";
import styled from "styled-components";

export const LightSwitchHandle = styled.div`
  display: block;

  width: 18px;
  height: 18px;

  inset-inline-start: calc(50% - 9px);
  inset-block-start: 2px;

  border: 0 solid #e5e7eb;
  border-radius: 9px;

  background-color: light-dark(${colors.white}, var(--lightswitch-handle-off-color, ${colors.white}));
  box-shadow: inset 0 0 0 1px var(--_lightswitch-border-color);

  transition: transform 0.2s ${beziers.bounce.easeOut};

  &:before {
    content: '';

    position: absolute;

    width: 10px;
    height: 12px;

    box-sizing: border-box;
    inset-block-start: 50%;
    inset-inline-start: 50%;

    transform: translateX(-50%) translateY(-50%);
  }
`;

export const LightSwitchWrapper = styled.div`
  position: relative;
  cursor: pointer;

  width: 34px;
  padding: 2px;

  border-radius: 11px;
  border: none;
  background-image: linear-gradient(to right, var(--gray-400), var(--gray-400));
  box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.1);

  transition: background-color 0.2s ${beziers.easeOut};

  &.craft-5_8 {
    --_lightswitch-border-color: var(
      --lightswitch-border-color,
      hsl(from var(--input-border-color) h s l/80%)
    );

    box-shadow: inset 0 0 0 1px var(--_lightswitch-border-color);
    background-image: linear-gradient(
      to right,
      var(--gray-200),
      var(--gray-200)
    );

    transition: background-image 0.1s linear;
  }

  &.on {
    background-image: linear-gradient(
      to right,
      var(--enabled-color),
      var(--enabled-color)
    );

    &.craft-5_8 {
      --_lightswitch-border-color: oklch(
        from var(--bg-enabled) calc(l - 0.1) c h
      );

      background-image: linear-gradient(
        to right,
        var(--bg-enabled),
        var(--bg-enabled)
      );
    }

    ${LightSwitchHandle} {
      background-color: ${colors.white};
      transform: translateX(12px);
    }

    &.craft-5_8 {
      ${LightSwitchHandle} {
        &:before {
          background-color: var(--enabled-color);
          mask-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns=%22http%3A//www.w3.org/2000/svg%22 aria-hidden=%22true%22 viewBox=%220 0 24 24%22 fill=%22none%22 stroke=%22black%22 stroke-width=%222.4%22 stroke-linecap=%22round%22 stroke-linejoin=%22round%22%3E%3Cpath d=%22m4.5 12 5 5L19.5 7%22/%3E%3C/svg%3E");
          mask-repeat: none;
        }
      }
    }
  }


  &.readonly {
    cursor: not-allowed;
    opacity: 0.6;
  }

  &.error {
    background-image: linear-gradient(
      to right,
      var(--error-color),
      var(--error-color)
    );
  }
`;
