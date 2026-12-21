import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const ChevronComponent = (props: SVGPropsWithTitle) => (
  <Icon height="1em" {...props} name="chevronRight" />
);

export default ChevronComponent;
