import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const CustomComponent = (props: SVGPropsWithTitle) => (
  <Icon {...props} name="code" />
);

export default CustomComponent;
