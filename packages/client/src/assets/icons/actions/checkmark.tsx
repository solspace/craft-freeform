import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const CheckmarkComponent = (props: SVGPropsWithTitle) => (
  <Icon height="14" width="14" strokeWidth="2.5" {...props} name="check" />
);

export default CheckmarkComponent;
