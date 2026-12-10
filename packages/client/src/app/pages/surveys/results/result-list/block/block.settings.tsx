import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import type React from "react";

import SettingsIcon from "../../../assets/icons/settings";
import { Chart } from "../../results.types";

import { useSettingsMutation } from "./block.settings.queries";
import {
  DropdownItem,
  DropdownWrapper,
  SettingsButton,
  SettingsControl,
} from "./block.settings.styles";

const chartOptions = Object.keys(Chart);

type Props = {
  fieldId: number;
  selectedChartType: Chart;
  isShown: boolean;
  toggle: () => void;
  changeType: (type: Chart) => void;
};

export const SettingsBlock: React.FC<Props> = ({
  fieldId,
  selectedChartType,
  isShown,
  toggle,
  changeType,
}) => {
  const { mutate, isPending } = useSettingsMutation();

  return (
    <SettingsControl>
      <SettingsButton
        type="button"
        className={classes("btn", isPending && "loading")}
        aria-label={translate("Chart settings")}
        aria-expanded={isShown}
        onClick={toggle}
      >
        <SettingsIcon aria-hidden="true" />
      </SettingsButton>
      {isShown && (
        <DropdownWrapper>
          {chartOptions.map((type) => (
            <DropdownItem
              key={type}
              type="button"
              aria-pressed={selectedChartType === type}
              className={selectedChartType === type && "selected"}
              onClick={() => {
                changeType(type as Chart);
                mutate({ fieldId, chartType: type as Chart });
                toggle();
              }}
            >
              {type}
            </DropdownItem>
          ))}
        </DropdownWrapper>
      )}
    </SettingsControl>
  );
};
