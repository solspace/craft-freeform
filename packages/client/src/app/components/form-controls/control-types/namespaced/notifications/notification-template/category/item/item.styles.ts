import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const Name = styled.div`
  padding: ${spacings.sm} ${spacings.md};

  font-size: 14px;

  white-space: nowrap;
  text-overflow: ellipsis;
  overflow: hidden;
`;

export const ButtonGroup = styled.div`
  display: flex;
  height: 100%;

  white-space: nowrap;

  background-color: light-dark(#e5ecf6, var(--ui-control-bg-color));
  border-top-right-radius: ${borderRadius.lg};
  border-bottom-right-radius: ${borderRadius.lg};
`;

export const Button = styled.button`
  padding: ${spacings.sm} 10px;

  &:hover {
    background-color: ${colors.gray200};
  }

  &:last-child {
    border-top-right-radius: ${borderRadius.lg};
    border-bottom-right-radius: ${borderRadius.lg};
  }

  > svg {
    width: 14px;
    height: 14px;
  }
`;

export const TemplateCard = styled.li`
  cursor: pointer;
  display: flex;
  justify-content: space-between;
  align-items: center;

  width: 100%;
  min-width: 0;

  padding: 0;

  background-color: ${colors.gray050};
  border: 1px solid ${colors.gray200};
  border-radius: ${borderRadius.lg};

  &.dashed {
    background-color: transparent;
    border: 1px dashed ${colors.gray300};

    &:hover {
      background-color: ${colors.gray100};
    }
  }

  &.active {
    --template-dark-selection: var(--bg-selection-dark, #43505e);

    color: ${colors.white};
    background-color: light-dark(${colors.gray500}, var(--template-dark-selection));

    ${ButtonGroup} {
      background-color: light-dark(
        #51606c,
        color-mix(in srgb, var(--template-dark-selection) 82%, #000)
      );
    }

    ${Button} {
      color: inherit;

      &:hover {
        background-color: light-dark(
          ${colors.gray800},
          color-mix(in srgb, var(--template-dark-selection) 65%, #000)
        );
      }
    }
  }
`;
