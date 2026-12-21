import { Icon } from "@ff-client/assets/icons/icon";
import type { SVGPropsWithTitle } from "@ff-client/utils/svg";

const SettingsComponent = (props: SVGPropsWithTitle) => (
  <Icon height="16" width="16" {...props} name="gear" />
);

export default SettingsComponent;
