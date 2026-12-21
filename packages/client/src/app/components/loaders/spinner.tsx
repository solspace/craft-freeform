import { type SVGPropsWithTitle, SvgTag } from "@ff-client/utils/svg";

const SpinnerComponent = (props: SVGPropsWithTitle) => (
  <SvgTag viewBox="0 0 24 24" {...props}>
    <style>
      {`.spinner-path {
      transform-origin: center;
      animation: spinner-animation 1s linear infinite reverse
    }

    @keyframes spinner-animation{
      100% {
        transform:rotate(360deg)
      }
    }`}
    </style>
    <path
      className="spinner-path"
      d="M12 3a9 9 0 0 1 7.8 13.5"
      fill="none"
      stroke="currentColor"
      strokeWidth="2.6"
      strokeLinecap="round"
    />
  </SvgTag>
);

export default SpinnerComponent;
