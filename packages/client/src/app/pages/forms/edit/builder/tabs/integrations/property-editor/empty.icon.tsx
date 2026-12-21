import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const EmptyIconComponent = (props: SVGPropsWithTitle) => (
  <Icon height="1em" {...props} name="gearCode" />
);

export default EmptyIconComponent;
