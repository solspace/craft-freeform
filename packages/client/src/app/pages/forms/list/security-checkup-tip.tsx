import config from "@config/freeform/freeform.config";
import ShieldIcon from "@ff-client/app/pages/integrations/editor/titlebar/icon.shield";
import translate from "@ff-client/utils/translations";
import { createTipDismissal } from "@ff-tip-dismissal";
import axios from "axios";
import { useEffect, useState } from "react";
import styled from "styled-components";

const dismissal = createTipDismissal("security-checkup-tip");

const Banner = styled.aside`
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr) 28px;
  align-items: start;
  gap: 10px;
  margin-block-end: 16px;
  padding: 12px 14px;
  border: 1px solid var(--hairline-color);
  border-radius: 8px;
  background: var(--secondary-pane-bg);

  h2 {
    margin: 0;
    font-size: 14px;
    line-height: 28px;
  }

  p {
    margin: 0;
    color: var(--light-text-color);
    line-height: 20px;
  }
`;

const Badge = styled.span`
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 6px;
  background: color-mix(in srgb, var(--link-color) 10%, transparent);
  color: var(--link-color);

  svg {
    display: block;
    width: 16px;
    height: 16px;
    fill: currentColor;
  }
`;

const Links = styled.div`
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  margin-block-start: 5px;
`;

const Dismiss = styled.button`
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: var(--light-text-color);
  cursor: pointer;

  &:hover:not(:disabled) {
    background: var(--ui-control-hover-bg-color);
  }

  &:disabled {
    cursor: wait;
    opacity: 0.5;
  }
`;

export const SecurityCheckupTip = () => {
  const tip = config.metadata?.freeform?.securityCheckupTip;
  const userKey = tip?.userKey;
  const [dismissed, setDismissed] = useState(() =>
    userKey ? dismissal.isDismissed(userKey) : false,
  );
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(false);

  useEffect(() => {
    if (userKey) return dismissal.subscribe(userKey, () => setDismissed(true));
  }, [userKey]);

  if (!tip || dismissed) return null;

  const dismiss = async () => {
    setSaving(true);
    setError(false);
    try {
      await dismissal.dismiss(tip.userKey, () => axios.post(tip.dismissUrl));
    } catch {
      setSaving(false);
      setError(true);
    }
  };

  const title = translate("Security Checkup");
  const dismissLabel = translate("Dismiss Security Checkup tip");

  return (
    <Banner aria-label={title}>
      <Badge aria-hidden="true">
        <ShieldIcon />
      </Badge>
      <div>
        <h2>{title}</h2>
        <p>
          {translate(
            "Review security settings and scan saved forms and templates for Twig that needs advanced access.",
          )}
        </p>
        <Links>
          <a href={tip.checkupUrl}>{translate("Open Security Checkup")}</a>
          <a href={tip.scanUrl}>{translate("Open Twig Scan")}</a>
        </Links>
        {error && (
          <p role="alert">
            {translate("Could not dismiss the tip. Please try again.")}
          </p>
        )}
      </div>
      <Dismiss
        type="button"
        aria-label={dismissLabel}
        title={dismissLabel}
        onClick={dismiss}
        disabled={saving}
      >
        <span className="cp-icon" data-icon="xmark" aria-hidden="true" />
      </Dismiss>
    </Banner>
  );
};
