import DOMPurify from "dompurify";
import type React from "react";
import type { PropsWithChildren, ReactNode } from "react";

import {
  SectionBlockContainer,
  SectionBlockHeading,
  SectionBlockIcon,
  SectionBlockWrapper,
} from "./section-block.styles";

type Props = {
  label?: string;
  icon?: string | ReactNode;
};

const renderIcon = (icon?: string | ReactNode): ReactNode => {
  if (!icon) {
    return null;
  }

  if (typeof icon === "string") {
    return (
      <SectionBlockIcon
        aria-hidden="true"
        dangerouslySetInnerHTML={{ __html: DOMPurify.sanitize(icon) }}
      />
    );
  }

  return <SectionBlockIcon aria-hidden="true">{icon}</SectionBlockIcon>;
};

export const SectionBlock: React.FC<PropsWithChildren<Props>> = ({
  label,
  icon,
  children,
}) => {
  return (
    <SectionBlockWrapper>
      {label && (
        <SectionBlockHeading>
          {renderIcon(icon)}
          <span>{label}</span>
        </SectionBlockHeading>
      )}
      <SectionBlockContainer>{children}</SectionBlockContainer>
    </SectionBlockWrapper>
  );
};
