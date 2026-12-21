import { Chevron } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const ChevronComponent = (props: SVGPropsWithTitle) => (
  <Chevron
    height={undefined}
    width={undefined}
    className="w-6 h-6"
    {...props}
    direction="left"
  />
);

export default ChevronComponent;
