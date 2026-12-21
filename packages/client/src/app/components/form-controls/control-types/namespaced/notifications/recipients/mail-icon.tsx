import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const MailIconComponent = (props: SVGPropsWithTitle) => (
  <Icon
    height={undefined}
    width={undefined}
    className="w-6 h-6"
    {...props}
    name="envelope"
  />
);

export default MailIconComponent;
