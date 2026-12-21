import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const MoveComponent = (props: SVGPropsWithTitle) => (
  <Icon height="1em" {...props} name="gripDots" />
);

export default MoveComponent;
