import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const DeleteComponent = (props: SVGPropsWithTitle) => (
  <Icon height="15" width="15" strokeWidth="2.5" {...props} name="close" />
);

export default DeleteComponent;
