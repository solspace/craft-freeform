import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const RefreshComponent = (props: SVGPropsWithTitle) => (
  <Icon
    height={undefined}
    width={undefined}
    strokeWidth="2"
    {...props}
    name="rotate"
  />
);

export default RefreshComponent;
