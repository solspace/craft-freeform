import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const BackIcon = (props: SVGPropsWithTitle) => (
  <Icon
    height={undefined}
    width={undefined}
    strokeWidth="1.75"
    pathTransform="rotate(180 12 12)"
    {...props}
    name="arrowRight"
  />
);

export default BackIcon;
