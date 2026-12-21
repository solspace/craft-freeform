import { spinnerPath } from "@ff-client/assets/icons/icon";
import { type SVGPropsWithTitle, SvgTag } from "@ff-client/utils/svg";

const LoadingComponent = (props: SVGPropsWithTitle) => (
  <SvgTag width="48" height="48" viewBox="0 0 24 24" color="gray" {...props}>
    <g>
      <path d={spinnerPath} fill="currentColor" />
      <animateTransform
        attributeName="transform"
        calcMode="discrete"
        dur="0.75s"
        repeatCount="indefinite"
        type="rotate"
        values="0 12 12;30 12 12;60 12 12;90 12 12;120 12 12;150 12 12;180 12 12;210 12 12;240 12 12;270 12 12;300 12 12;330 12 12;360 12 12"
      />
    </g>
  </SvgTag>
);

export default LoadingComponent;
