import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const TrashCanComponent = (props: SVGPropsWithTitle) => (
  <Icon
    height={undefined}
    width={undefined}
    className="w-6 h-6"
    {...props}
    name="trash"
  />
);

export default TrashCanComponent;
