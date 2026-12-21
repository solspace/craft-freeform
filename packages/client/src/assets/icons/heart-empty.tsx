import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const HeartEmptyComponent = (props: SVGPropsWithTitle) => (
  <Icon {...props} name="heart" />
);

export default HeartEmptyComponent;
