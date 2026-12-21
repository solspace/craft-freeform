import { Chevron } from "@ff-client/assets/icons/icon";

import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const ChevronLeftSolidComponent = (props: SVGPropsWithTitle) => (
  <Chevron {...props} direction="left" />
);

export default ChevronLeftSolidComponent;
