import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const EditIconComponent = (props: SVGPropsWithTitle) => (
  <Icon width="14" height="14" strokeWidth="1.9" {...props} name="pencil" />
);

export default EditIconComponent;
