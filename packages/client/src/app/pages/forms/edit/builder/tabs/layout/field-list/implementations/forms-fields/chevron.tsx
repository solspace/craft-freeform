import { Chevron } from "@ff-client/assets/icons/icon";

import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const ChevronComponent = (props: SVGPropsWithTitle) => (
  <Chevron height="1em" {...props} direction="right" />
);

export default ChevronComponent;
