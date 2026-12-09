import classes from "@ff-client/utils/classes";
import { type FC, useEffect, useMemo, useRef } from "react";
import { wireReadmeCopyButtons } from "./readme.copy";
import { animateReadmeDisclosures } from "./readme.disclosures";
import { renderReadme } from "./readme.render";
import { Content, Instructions, MarkdownWrapper } from "./readme.styles";

import "./markdown.css";

export type ReadmeState = {
  active: boolean;
  section?: string;
};

type Props = {
  id: string;
  state: ReadmeState;
  content?: string;
};

export const Readme: FC<Props> = ({ id, state, content }) => {
  const ref = useRef<HTMLDivElement>(null);
  const html = useMemo(() => renderReadme(content ?? ""), [content]);
  useEffect(() => {
    if (!html || !ref.current) return;
    const stopAnimation = animateReadmeDisclosures(ref.current);
    const stopCopy = wireReadmeCopyButtons(ref.current);
    return () => {
      stopAnimation();
      stopCopy();
    };
  }, [html]);

  useEffect(() => {
    if (!html || !state.active || !state.section) return;
    const target = Array.from(
      ref.current?.querySelectorAll<HTMLElement>("h2[id]") ?? [],
    ).find((heading) => heading.id === state.section);
    if (!target) return;

    const frame = requestAnimationFrame(() => {
      target.tabIndex = -1;
      target.focus({ preventScroll: true });
      target.scrollIntoView({ block: "start", inline: "nearest" });
    });
    return () => cancelAnimationFrame(frame);
  }, [html, state]);

  if (!content) {
    return <MarkdownWrapper />;
  }

  return (
    <MarkdownWrapper>
      <Instructions
        id={id}
        className={classes("markdown-body", state.active && "active")}
        aria-hidden={!state.active}
        inert={!state.active}
      >
        <Content
          ref={ref}
          dangerouslySetInnerHTML={{
            __html: html,
          }}
        />
      </Instructions>
    </MarkdownWrapper>
  );
};
