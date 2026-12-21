import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const TrashComponent = (props: SVGPropsWithTitle) => (
  <Icon height="800" width="800" {...props} name="trash" />
);

export default TrashComponent;
