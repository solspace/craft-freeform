import { Icon as InlineIcon } from "@ff-client/assets/icons/icon";
import type { FC } from "react";
import Skeleton from "react-loading-skeleton";
import { EditorWrapper } from "./editor.styles";
import { Icon, Title } from "./titlebar/titlebar.styles.ts";

export const EditorLoader: FC = () => {
  return (
    <EditorWrapper>
      <Title>
        <Icon className="spinning">
          <InlineIcon name="spinner" title="Loading" />
        </Icon>
        <Skeleton width={200} />
      </Title>

      <hr />

      <div>
        <Skeleton width={80} />
        <Skeleton width={270} height={10} />
        <Skeleton width={"100%"} height={30} />
      </div>

      <hr />

      <div>
        <Skeleton width={180} />
        <Skeleton width={200} height={10} />
        <Skeleton width={"100%"} height={30} />
      </div>

      <div>
        <Skeleton width={70} />
        <Skeleton width={340} height={10} />
        <Skeleton width={"100%"} height={30} />
      </div>
    </EditorWrapper>
  );
};
