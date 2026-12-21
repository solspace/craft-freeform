import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const EmptyIconComponent = (props: SVGPropsWithTitle) => (
  <Icon {...props} name="news" />
);

export default EmptyIconComponent;
