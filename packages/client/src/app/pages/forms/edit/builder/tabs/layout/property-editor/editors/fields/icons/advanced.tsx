import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const AdvancedComponent = (props: SVGPropsWithTitle) => (
  <Icon height="1em" {...props} name="terminal" />
);

export default AdvancedComponent;
