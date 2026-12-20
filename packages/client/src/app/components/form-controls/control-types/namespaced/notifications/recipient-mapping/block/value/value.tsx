import type React from "react";

import { Input, ValueWrapper } from "./value.styles";

type Props = {
  predefined?: boolean;
  value: string;
  onChange: (value: string) => void;
};

export const Value: React.FC<Props> = ({ predefined, value, onChange }) => {
  return (
    <ValueWrapper>
      <Input
        className="text fullwidth"
        readOnly={predefined}
        disabled={predefined}
        type="text"
        value={value}
        onChange={(event) => onChange(event.target.value)}
      />
    </ValueWrapper>
  );
};
