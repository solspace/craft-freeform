import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const CheckIcon = (props: SVGPropsWithTitle) => (
  <Icon
    height={undefined}
    width={undefined}
    strokeWidth="2.25"
    {...props}
    name="check"
  />
);

export default CheckIcon;
