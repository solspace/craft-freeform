import { LightSwitch } from "@components/elements/lightswitch/lightswitch";
import { Instructions } from "@components/form-controls/control.styles";
import { TextWrapper } from "@components/form-controls/control-types/bool/bool.styles";
import { spacings } from "@ff-client/styles/variables";
import translate from "@ff-client/utils/translations";
import { useId } from "react";
import styled from "styled-components";

type Props = {
  label: string;
  exposeManifest: boolean;
  allowSubmit: boolean;
};

export const ConfiguredHeadlessAccess = ({
  label,
  exposeManifest,
  allowSubmit,
}: Props) => {
  const id = useId();
  const [beforePath, afterPath] = translate(
    "Headless access for this form is set in {configFile}.",
  ).split("{configFile}");
  const combined = exposeManifest === allowSubmit;
  const statuses = combined
    ? [{ label, enabled: exposeManifest }]
    : [
        { label: "Headless Form Viewing", enabled: exposeManifest },
        { label: "Headless Submissions", enabled: allowSubmit },
      ];

  return (
    <Configuration>
      {statuses.map(({ label, enabled }) => (
        <Status
          key={label}
          role="switch"
          aria-label={translate(label)}
          aria-checked={enabled}
          aria-disabled="true"
          aria-describedby={
            combined ? `${id}-instructions ${id}-tip` : `${id}-tip`
          }
        >
          <LightSwitch enabled={enabled} readOnly />
          <TextWrapper>
            <strong>{translate(label)}</strong>
            {combined && (
              <Instructions id={`${id}-instructions`}>
                {translate(
                  "Allow visitors to view and submit this form through the headless API.",
                )}
              </Instructions>
            )}
          </TextWrapper>
        </Status>
      ))}
      <p id={`${id}-tip`} className="notice has-icon">
        <span className="icon" aria-hidden="true" />
        <span>
          {beforePath}
          <code>config/freeform.php</code>
          {afterPath}
        </span>
      </p>
    </Configuration>
  );
};

const Configuration = styled.div`
  display: grid;
  gap: ${spacings.sm};

  > p {
    margin: 0;
  }
`;

const Status = styled.div`
  display: flex;
  align-items: center;
  gap: ${spacings.sm};
`;
