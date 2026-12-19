import { useSuspendEscapeStack } from "@ff-client/contexts/escape/escape.context";
import type { GenericValue } from "@ff-client/types/properties";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import { createElement, type MouseEvent, useCallback, useState } from "react";
import Skeleton from "react-loading-skeleton";
import styled from "styled-components";

import { useAssetPreviewQuery } from "./craft-asset-picker.queries";

type Props = {
  actionLabel?: string;
  multiSelect?: boolean;
  sources?: string[] | string;
  criteria?: Record<string, GenericValue>;
  limit?: number;
  value: number[];
  onUpdate: (value: number[]) => void;
};

export const CraftAssetPicker: FC<Props> = ({
  actionLabel,
  multiSelect,
  sources = "*",
  criteria,
  limit,
  value,
  onUpdate,
}) => {
  const { data, isFetching } = useAssetPreviewQuery(value);

  const [selecting, setSelecting] = useState(false);
  useSuspendEscapeStack(selecting);

  const openModal = async (event: MouseEvent<HTMLElement>): Promise<void> => {
    const triggerElement = event.currentTarget;
    setSelecting(true);
    let selector: Awaited<ReturnType<typeof Craft.createElementSelectorModal>>;
    try {
      selector = await Craft.createElementSelectorModal(
        "CraftCms\\Cms\\Asset\\Elements\\Asset",
        {
          multiSelect: limit !== 1 || multiSelect,
          sources,
          criteria,
          storageKey: "freeform-asset-selection",
          triggerElement,
          disabledElementIds: value?.map(Number),
          onSelect: (elements) => {
            const existing = value ?? [];
            const available =
              limit === undefined ? undefined : limit - existing.length;
            const selectedIds = elements
              .map((element) => element.id)
              .filter(
                (id) =>
                  !existing.some((existingId) => Number(existingId) === id),
              )
              .slice(0, available);

            onUpdate([...existing, ...selectedIds]);
          },
          onClose: () => {
            setSelecting(false);
            selector?.destroy();
          },
        },
      );
    } catch (error) {
      setSelecting(false);
      console.error(error);
      notifications.error(translate("Could not load assets."));
    }
  };

  const removeAsset = useCallback(
    (assetId: number): void => {
      onUpdate(value.filter((id) => Number(id) !== assetId));
    },
    [onUpdate, value],
  );

  const showAddButton =
    limit === undefined || value?.length === undefined || value?.length < limit;
  const showLoading = data === undefined && isFetching && value?.length > 0;

  return (
    <div className="elementselect">
      <AssetChips>
        {showLoading &&
          value.map((id, index) => (
            <li key={id}>
              {createElement(
                "craft-chip",
                { size: "small" },
                <Skeleton width={getSkeletonWidth(index)} />,
              )}
            </li>
          ))}

        {data?.map((asset) => (
          <li key={asset.id}>
            {createElement(
              "craft-chip",
              { size: "small", showThumb: Boolean(asset.thumbUrl) },
              asset.thumbUrl && (
                <span slot="thumbnail">
                  <img src={asset.thumbUrl} alt="" width={30} height={20} />
                </span>
              ),
              <a href={asset.editUrl} target="_blank" rel="noreferrer">
                {asset.title}
              </a>,
              <span slot="suffix">
                {createElement("craft-button", {
                  type: "button",
                  variant: "plain",
                  size: "small",
                  icon: "xmark",
                  "aria-label": translate("Remove"),
                  onClick: () => removeAsset(asset.id),
                })}
              </span>,
            )}
          </li>
        ))}
      </AssetChips>

      {showAddButton && (
        <div className="flex">
          {createElement(
            "craft-button",
            {
              type: "button",
              icon: "plus",
              disabled: selecting,
              onClick: openModal,
            },
            translate(actionLabel || "Add an asset"),
          )}
        </div>
      )}
    </div>
  );
};

const widthMap = [80, 100, 90, 70, 120];

const getSkeletonWidth = (index: number): number => {
  return widthMap[index] || 100;
};

const AssetChips = styled.ul`
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--c-spacing-sm);
  margin: 0 0 var(--c-spacing-sm);
  padding: 0;
  list-style: none;

  &:empty {
    display: none;
  }
`;
