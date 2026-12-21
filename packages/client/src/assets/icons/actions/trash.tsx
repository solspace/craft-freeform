import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";
import styled from "styled-components";

const TrashComponent = (props: SVGPropsWithTitle) => (
  <Icon height="800" width="800" {...props} name="trash" />
);

export const CompactTrash = styled(TrashComponent).attrs({
  width: 16,
  height: 16,
})`
  > path { stroke: currentColor; stroke-width: .55; }
`;

export default TrashComponent;
