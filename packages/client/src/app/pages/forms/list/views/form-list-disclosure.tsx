import { Chevron } from "@ff-client/assets/icons/icon";
import type { ReactNode } from "react";
import { useId } from "react";

import { Button, Count, Wrapper } from "./grid/archived/archived.styles";

type Props = {
  title: string;
  label: string;
  icon: ReactNode;
  count?: number;
  expanded: boolean;
  onToggle: () => void;
  children: ReactNode;
};

export const FormListDisclosure = ({
  title,
  label,
  icon,
  count,
  expanded,
  onToggle,
  children,
}: Props) => {
  const panelId = useId();

  return (
    <Wrapper>
      <h2>
        <Button
          type="button"
          id={`${panelId}-heading`}
          aria-expanded={expanded}
          aria-controls={panelId}
          aria-label={count === undefined ? label : `${label} (${count})`}
          onClick={onToggle}
        >
          {icon}
          <span>{title}</span>
          {count !== undefined && <Count>{count}</Count>}
          <Chevron
            direction="right"
            width={undefined}
            height={undefined}
            className="archive-chevron"
            strokeWidth="2.25"
          />
        </Button>
      </h2>
      <section
        id={panelId}
        aria-labelledby={`${panelId}-heading`}
        hidden={!expanded}
      >
        {expanded && children}
      </section>
    </Wrapper>
  );
};
