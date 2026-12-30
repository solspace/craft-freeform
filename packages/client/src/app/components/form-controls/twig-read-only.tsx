import translate from "@ff-client/utils/translations";
import styled from "styled-components";
import lockedIcon from "../../../../../plugin/src/templates/settings/locked-icon.svg";

export const TwigLock = styled.span.attrs({ "aria-hidden": true })`
  display: inline-block;
  flex: none;
  width: 0.875em;
  height: 1em;
  background-color: currentColor;
  mask: url("${lockedIcon}") center / contain no-repeat;
`;

const Notice = styled.div`
  display: flex;
  align-items: baseline;
  gap: 6px;
  margin-block-start: 6px;
  color: var(--fg-warning, light-dark(#a44b0a, #efb85c));
  font-size: 12px;
  line-height: 1.5;

  > ${TwigLock} {
    align-self: flex-start;
    margin-block-start: 3px;
  }
`;

export const TwigReadOnly = ({
  id,
  message,
}: {
  id?: string;
  message?: string;
}) => (
  <Notice id={id} data-ff-twig-read-only>
    <TwigLock />
    <span>
      {translate(
        message ??
          "Read only because this contains advanced Twig. Ask an admin to make changes.",
      )}
    </span>
  </Notice>
);
