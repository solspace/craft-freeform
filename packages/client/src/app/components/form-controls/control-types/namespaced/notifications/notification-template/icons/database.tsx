import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const DatabaseComponent = (props: SVGPropsWithTitle) => (
  <Icon
    height={undefined}
    width={undefined}
    className="w-6 h-6"
    {...props}
    name="database"
  />
);

export default DatabaseComponent;
