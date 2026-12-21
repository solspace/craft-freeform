import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const PageIconComponent = (props: SVGPropsWithTitle) => (
  <Icon height="1em" {...props} name="fileLines" />
);

export default PageIconComponent;
