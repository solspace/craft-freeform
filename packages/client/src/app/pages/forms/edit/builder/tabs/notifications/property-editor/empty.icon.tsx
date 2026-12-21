import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const EmptyIconComponent = (props: SVGPropsWithTitle) => (
  <Icon
    height="1em"
    {...props}
    name="send"
    style={{ color: "var(--c-text-quiet)", opacity: 0.8, ...props.style }}
  />
);

export default EmptyIconComponent;
