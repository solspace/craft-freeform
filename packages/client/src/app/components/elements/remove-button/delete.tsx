import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const DeleteComponent = (props: SVGPropsWithTitle) => (
  <Icon height="1em" {...props} name="close" />
);

export default DeleteComponent;
