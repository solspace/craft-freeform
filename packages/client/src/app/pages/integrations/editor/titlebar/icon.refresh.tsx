import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const IconRefreshComponent = (props: SVGPropsWithTitle) => (
  <Icon {...props} name="refresh" pathTransform="translate(24 0) scale(-1 1)" />
);

export default IconRefreshComponent;
