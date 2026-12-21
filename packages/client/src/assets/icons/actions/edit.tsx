import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const EditComponent = (props: SVGPropsWithTitle) => (
  <Icon height="15" width="15" strokeWidth="2" {...props} name="edit" />
);

export default EditComponent;
