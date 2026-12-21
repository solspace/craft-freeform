import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const CloneComponent = (props: SVGPropsWithTitle) => (
  <Icon width="15" height="15" {...props} name="copy" />
);

export default CloneComponent;
