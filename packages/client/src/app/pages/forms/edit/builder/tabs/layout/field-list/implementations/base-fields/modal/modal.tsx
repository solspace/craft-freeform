import { HexColorInput } from "@components/elements/hex-color-input/hex-color-input";
import { FormComponent } from "@components/form-controls";
import { useModal } from "@components/modals/modal.context";
import type { ModalType } from "@components/modals/modal.types";
import {
  SlideoutContainer,
  SlideoutFooter,
  SlideoutHeader,
} from "@components/slideouts/slideout.styles";
import { SlideoutButton } from "@components/slideouts/slideout-button";
import { useGroupMutation } from "@editor/builder/tabs/layout/property-editor/editors/fields/groups/groups.queries";
import { useClickOutside } from "@ff-client/hooks/use-click-outside";
import { useFetchGroups } from "@ff-client/queries/groups";
import type { ErrorList } from "@ff-client/types/api";
import type { FieldListRefs, Group } from "@ff-client/types/groups";
import { PropertyType } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import CrossIcon from "@ff-icons/actions/delete";
import MoveIcon from "@ff-icons/actions/move";
import type React from "react";
import { useEffect, useRef, useState } from "react";

import { FieldItem } from "./modal.list-item";
import { useGroupOperations } from "./modal.operations";
import {
  CloseAndMoveWrapper,
  ColorCircle,
  ColorPickerWrapper,
  ColorPopover,
  ErrorBlock,
  FieldListWrapper,
  FieldTypes,
  GroupHeader,
  GroupItemWrapper,
  GroupLayout,
  GroupType,
  GroupWrapper,
  ManagerWrapper,
  UHField,
  UHFieldWrapper,
} from "./modal.styles";
import {
  initializeGroupedSortable,
  initializeSortable,
} from "./sortable.initializer";

type GroupColorPickerProps = {
  color?: string;
  onChange: (color: string) => void;
};

const GroupColorPicker: React.FC<GroupColorPickerProps> = ({
  color,
  onChange,
}) => {
  const [isOpen, setIsOpen] = useState(false);
  const wrapperRef = useClickOutside<HTMLDivElement>({
    callback: () => setIsOpen(false),
    isEnabled: isOpen,
    excludeClassNames: ["ff-color-popover"],
  });

  return (
    <ColorPickerWrapper ref={wrapperRef}>
      <ColorCircle
        type="button"
        color={color}
        aria-expanded={isOpen}
        aria-label={translate("Select Color")}
        onClick={() => setIsOpen((current) => !current)}
      />

      {isOpen && (
        <ColorPopover>
          <HexColorInput value={color} onChange={onChange} />
        </ColorPopover>
      )}
    </ColorPickerWrapper>
  );
};

export const CreateModal: ModalType = ({ closeModal }) => {
  const { confirmDelete } = useModal();
  const [state, setState] = useState<Group>({});
  const [errors, setErrors] = useState<ErrorList>();
  const [loaded, setLoaded] = useState(false);
  const [listRevision, setListRevision] = useState(0);
  const titleRef = useRef<HTMLHeadingElement>(null);

  const fieldListRefs = useRef<FieldListRefs>({});
  const { addGroup, removeGroup, updateGroupInfo, syncFromRefs } =
    useGroupOperations(state, setState, fieldListRefs);

  const { data } = useFetchGroups();

  useEffect(() => {
    if (data && !loaded) {
      setState(data);

      setLoaded(true);
    }
  }, [data, loaded]);

  useEffect(() => {
    if (listRevision > 0) titleRef.current?.focus();
    return initializeSortable(fieldListRefs);
  }, [listRevision]);

  const updateMutation = useGroupMutation({
    onSuccess: () => {
      closeModal();
    },
    onError: (error) => {
      setErrors({ message: error.message, ...error.errors });
    },
  });

  const isLoading = updateMutation.isPending;

  return (
    <SlideoutContainer>
      <SlideoutHeader>
        <h1 ref={titleRef} tabIndex={-1}>
          {translate("Field Type Manager")}
        </h1>
      </SlideoutHeader>
      <ManagerWrapper key={listRevision}>
        <GroupWrapper
          ref={(el) => {
            fieldListRefs.current.groupWrapper = el;
          }}
          $empty={translate(
            "Click the 'Add Group' button on the right to begin.",
          )}
        >
          {errors && Object.keys(errors).length > 0 && (
            <ErrorBlock role="alert">
              {translate("Something went wrong!")}
            </ErrorBlock>
          )}
          {state.groups?.grouped?.map((group) => (
            <GroupLayout key={group.uid} data-id={group.uid}>
              <GroupType>
                <GroupHeader>
                  <GroupColorPicker
                    color={group.color}
                    onChange={(color) =>
                      updateGroupInfo("color", color, group.uid)
                    }
                  />

                  <FormComponent
                    value={group.label}
                    property={{
                      type: PropertyType.Label,
                      handle: group.uid,
                    }}
                    updateValue={(value: string) =>
                      updateGroupInfo("label", value, group.uid)
                    }
                  />
                  <CloseAndMoveWrapper>
                    <button
                      type="button"
                      className="handle"
                      aria-label={translate("Reorder {name}", {
                        name: group.label || translate("Untitled group"),
                      })}
                    >
                      <MoveIcon />
                    </button>
                    <button
                      type="button"
                      className="group-remove"
                      aria-label={translate("Remove group")}
                      disabled={isLoading}
                      onClick={() =>
                        confirmDelete({
                          title: translate("Delete field group?"),
                          message: translate(
                            "Fields in this group will move to Unassigned when you save your changes.",
                          ),
                          onConfirm: () => {
                            removeGroup(group.uid);
                            // Sortable moves DOM nodes between lists. Remount from the captured order.
                            setListRevision((current) => current + 1);
                          },
                        })
                      }
                    >
                      <CrossIcon />
                    </button>
                  </CloseAndMoveWrapper>
                </GroupHeader>
                <GroupItemWrapper
                  $empty={translate("Drag and drop any field here")}
                  ref={(el) => {
                    initializeGroupedSortable(el, group.uid, fieldListRefs);
                  }}
                  color={group.color}
                >
                  {group.types?.map((item) => (
                    <FieldItem key={item} typeClass={item} />
                  ))}
                </GroupItemWrapper>
              </GroupType>
            </GroupLayout>
          ))}
        </GroupWrapper>
        <FieldListWrapper>
          <SlideoutButton variant="dashed" icon="plus" onClick={addGroup}>
            {translate("Add Group")}
          </SlideoutButton>
          <UHFieldWrapper>
            <UHField className="unassigned">
              <h3>{translate("Unassigned")}</h3>

              <FieldTypes
                $empty={translate(
                  "Drag and drop any fields here. Unassigned fields will display at the bottom of the list of field types.",
                )}
                ref={(el) => {
                  fieldListRefs.current.unassigned = el;
                }}
              >
                {state.types?.map((item) => (
                  <FieldItem key={item} typeClass={item} />
                ))}
              </FieldTypes>
            </UHField>
            <UHField>
              <h3>{translate("Hidden")}</h3>

              <FieldTypes
                $empty={translate(
                  "Drag and drop any fields here to hide them.",
                )}
                ref={(el) => {
                  fieldListRefs.current.hidden = el;
                }}
              >
                {state.groups?.hidden?.map((item) => (
                  <FieldItem key={item} typeClass={item} />
                ))}
              </FieldTypes>
            </UHField>
          </UHFieldWrapper>
        </FieldListWrapper>
      </ManagerWrapper>
      <SlideoutFooter>
        <SlideoutButton onClick={closeModal} disabled={isLoading}>
          {translate("Cancel")}
        </SlideoutButton>
        <SlideoutButton
          variant="primary"
          disabled={!loaded || isLoading}
          loading={isLoading}
          onClick={() => updateMutation.mutate(syncFromRefs())}
        >
          {isLoading ? translate("Saving") : translate("Save")}
        </SlideoutButton>
      </SlideoutFooter>
    </SlideoutContainer>
  );
};
