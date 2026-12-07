import { type SVGPropsWithTitle, SvgTag } from "@ff-client/utils/svg";

const IconBookComponent = (props: SVGPropsWithTitle) => (
  <SvgTag
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinecap="round"
    strokeLinejoin="round"
    {...props}
  >
    <path d="M12 6.5C9.2 4.7 6 4.2 2.5 4.5v14c3.5-.3 6.7.2 9.5 2 2.8-1.8 6-2.3 9.5-2v-14c-3.5-.3-6.7.2-9.5 2Zm0 0v14" />
  </SvgTag>
);

export default IconBookComponent;
