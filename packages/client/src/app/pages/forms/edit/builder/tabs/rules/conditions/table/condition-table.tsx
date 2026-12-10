import { AddButtonArea } from "@components/elements/add-button-area/add-button-area";
import type { Condition } from "@ff-client/types/rules";
import { Operator } from "@ff-client/types/rules";
import translate from "@ff-client/utils/translations";
import { generateUuid } from "@ff-client/utils/uuid";
import DeleteIcon from "@ff-icons/actions/delete";
import type React from "react";
import Skeleton from "react-loading-skeleton";
import { Action, Table } from "./condition-table.styles";
import { FieldSelect } from "./field/field";
import { OperatorSelect } from "./operator/operator";
import { ValueInput } from "./value/value";

type Props = {
  conditions: Condition[];
  buttonLabel?: string;
  loading?: boolean;
  onChange?: (conditions: Condition[]) => void;
};

export const ConditionTable: React.FC<Props> = ({
  conditions,
  buttonLabel,
  loading,
  onChange,
}) => {
  return (
    <>
      <Table>
        <tbody>
          {loading && (
            <tr>
              <td>
                <Skeleton height={34} />
              </td>
              <td>
                <Skeleton height={34} />
              </td>
              <td>
                <Skeleton height={34} />
              </td>
              <td></td>
            </tr>
          )}
          {conditions.map((condition, index) => (
            <tr key={index}>
              <td>
                <FieldSelect
                  condition={condition}
                  onChange={(fieldUid) =>
                    onChange?.([
                      ...conditions.slice(0, index),
                      { ...condition, field: fieldUid },
                      ...conditions.slice(index + 1),
                    ])
                  }
                />
              </td>
              <td>
                <OperatorSelect
                  condition={condition}
                  onChange={(operator) =>
                    onChange?.([
                      ...conditions.slice(0, index),
                      { ...condition, operator },
                      ...conditions.slice(index + 1),
                    ])
                  }
                />
              </td>
              <td>
                <ValueInput
                  condition={condition}
                  onChange={(value) => {
                    onChange?.([
                      ...conditions.slice(0, index),
                      { ...condition, value },
                      ...conditions.slice(index + 1),
                    ]);
                  }}
                />
              </td>
              <td>
                <Action
                  aria-label={translate("Delete condition")}
                  onClick={() =>
                    onChange?.([
                      ...conditions.slice(0, index),
                      ...conditions.slice(index + 1),
                    ])
                  }
                >
                  <DeleteIcon aria-hidden="true" />
                </Action>
              </td>
            </tr>
          ))}
        </tbody>
      </Table>
      {!loading && (
        <AddButtonArea
          label={buttonLabel || "Add a condition"}
          onClick={() =>
            onChange?.([
              ...conditions,
              {
                uid: generateUuid(),
                field: "",
                operator: Operator.Equals,
                value: "",
              },
            ])
          }
        />
      )}
    </>
  );
};
