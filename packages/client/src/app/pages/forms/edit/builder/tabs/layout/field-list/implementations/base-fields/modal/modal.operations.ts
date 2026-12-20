import type { FieldListRefs, Group, GroupItem } from "@ff-client/types/groups";
import { generateUuid } from "@ff-client/utils/uuid";
import type { Dispatch, RefObject, SetStateAction } from "react";
import { useCallback } from "react";
import Sortable from "sortablejs";

type StateSetter<T> = Dispatch<SetStateAction<T>>;

type GroupOperations = {
  addGroup: () => void;
  removeGroup: (uid: string) => void;
  updateGroupInfo: (
    property: "label" | "color",
    value: string,
    groupUid: string,
  ) => void;
  syncFromRefs: () => GroupItem;
};

const generateRandomColor = (): string =>
  `#${(Math.floor(Math.random() * 0xffffff) + 0x1000000)
    .toString(16)
    .slice(1)}`;

export const useGroupOperations = (
  initialState: Group,
  setState: StateSetter<Group>,
  fieldListRefs: RefObject<FieldListRefs>,
): GroupOperations => {
  const addGroup = useCallback(() => {
    setState((prevState) => ({
      ...prevState,
      groups: {
        ...prevState.groups,
        grouped: [
          ...prevState.groups.grouped,
          {
            uid: generateUuid(),
            label: "",
            color: generateRandomColor(),
            types: [],
          },
        ],
      },
    }));
  }, [setState]);

  const updateGroupInfo = useCallback(
    (property: "label" | "color", value: string, groupUid: string) => {
      setState((prevState) => ({
        ...prevState,
        groups: {
          ...prevState.groups,
          grouped: prevState.groups.grouped.map((group) =>
            group.uid === groupUid ? { ...group, [property]: value } : group,
          ),
        },
      }));
    },
    [setState],
  );

  const syncFromRefs = useCallback(() => {
    const hidden = Sortable.get(fieldListRefs.current.hidden).toArray();
    const groups = Sortable.get(fieldListRefs.current.groupWrapper).toArray();

    const grouped = groups.map((group) => {
      const existingGroup = initialState.groups.grouped.find(
        (g) => g.uid === group,
      );
      return {
        ...existingGroup,
        types: Sortable.get(fieldListRefs.current[group]).toArray(),
      };
    });

    return {
      hidden,
      grouped,
    };
  }, [fieldListRefs, initialState]);

  const removeGroup = (uid: string) => {
    const groups = syncFromRefs();
    const removed = groups.grouped.find((group) => group.uid === uid);
    if (!removed) return;

    const unassigned = Sortable.get(fieldListRefs.current.unassigned).toArray();
    setState({
      types: [...unassigned, ...removed.types],
      groups: {
        hidden: groups.hidden,
        grouped: groups.grouped.filter((group) => group.uid !== uid),
      },
    });
  };

  return {
    addGroup,
    removeGroup,
    updateGroupInfo,
    syncFromRefs,
  };
};
