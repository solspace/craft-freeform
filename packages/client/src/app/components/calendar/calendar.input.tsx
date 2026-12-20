import { textControl } from "@ff-client/styles/craft6";
import styled from "styled-components";

export const CalendarInput = styled.input.attrs({ type: "text" })`
  ${textControl}
  inline-size: 100%;
  min-inline-size: 0;
`;
