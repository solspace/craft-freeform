import { FormField } from "@components/form-controls/control.styles";
import { inlineSwitchLayout } from "@components/form-controls/control-types/bool/bool.styles";
import { builderPanePadding } from "@editor/builder/builder.styles";
import {
  builderSettingsDropdowns,
  shortBuilderSetting,
} from "@ff-client/styles/builder-settings";
import { sectionHeading } from "@ff-client/styles/craft6";
import { scrollBar } from "@ff-client/styles/mixins";
import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";

export const FormSettingsContainer = styled.div`
  ${builderSettingsDropdowns};
  flex: 1;

  background: var(--freeform-builder-canvas, var(--c-surface-default));
  ${builderPanePadding};
  overflow-y: auto;
  min-width: 0;

  ${FormField} > textarea:is(#schedulePendingMessage, #scheduleExpiredMessage, #submissionLimitMessage) {
    ${shortBuilderSetting};
  }

  ${FormField} > div:has(> input#submissionLimit) {
    width: min(100%, 14rem);
  }

  ${scrollBar};

  ${inlineSwitchLayout};
`;

export const SectionHeader = styled.h2`
  ${sectionHeading}
  display: flex;

  width: 100%;
  padding: 0 0 var(--c-spacing-lg);
  margin: 0;
`;

export const SectionContainer = styled.div`
  display: flex;
  align-items: flex-start;
  justify-content: flex-start;
  flex-direction: column;
  gap: calc(var(--c-spacing-lg) + var(--c-spacing-md));

  width: 100%;

  > :has(> .ff-admin-control--switch) {
    inline-size: 100%;
  }

  #freeform-client-app & {
    > :is(.ff-admin-control--switch, :has(> .ff-admin-control--switch)) {
      & + .ff-admin-control--switch,
      & + :has(> .ff-admin-control--switch) > .ff-admin-control--switch {
        margin-block-start: 0;
      }
    }
  }

  &:empty {
    height: 50px;

    &:before {
      content: 'No settings available for this section.';
      font-style: italic;
      color: ${colors.gray200};
    }
  }
`;
