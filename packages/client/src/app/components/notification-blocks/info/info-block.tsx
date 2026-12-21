import { Icon } from "@ff-client/assets/icons/icon";
import type { FC, PropsWithChildren } from "react";
import { Message } from "../error/error-block.styles";
import { Wrapper } from "./info-block.styles";

export const InfoBlock: FC<PropsWithChildren> = ({ children }) => (
  <Wrapper role="status">
    <Icon name="info" width={undefined} height={undefined} strokeWidth="1.75" />
    <Message>{children}</Message>
  </Wrapper>
);
