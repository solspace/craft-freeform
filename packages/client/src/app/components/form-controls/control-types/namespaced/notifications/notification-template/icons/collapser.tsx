import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const CollapserComponent = (props: SVGPropsWithTitle) => (
  <Icon {...props} name="chevronDown" />
);

export default CollapserComponent;
