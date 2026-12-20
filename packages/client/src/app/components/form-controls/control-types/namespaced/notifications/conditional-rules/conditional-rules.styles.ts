import {
  CurrentValue,
  DropdownWrapper,
} from "@components/elements/custom-dropdown/dropdown.styles";
import { Table } from "@editor/builder/tabs/rules/conditions/table/condition-table.styles";
import styled from "styled-components";

export const ConditionalRulesLayout = styled.div`
  display: grid;
  gap: calc(var(--c-spacing) * 3);

  ${Table}.cp-table--editable {
    --ff-rule-cell-hover: color-mix(
      in oklab,
      var(--c-surface-default),
      var(--c-color-accent-fill-loud) 8%
    );

    table-layout: fixed;
    margin-block: 0;

    col:first-child {
      width: 25%;
    }

    col:nth-child(2) {
      width: 20%;
    }

    col:nth-child(3) {
      width: 50%;
    }

    col:last-child {
      width: 5%;
      min-width: var(--c-size-control-md);
    }

    td {
      padding: 0;
      vertical-align: middle;
    }

    td:has(.checkbox-wrapper) {
      padding-inline: var(--c-spacing-md);
    }

    td:last-child {
      text-align: center;
    }

    td:last-child > craft-button {
      vertical-align: middle;
    }

    td :is(${CurrentValue}, input.text) {
      border: 0;
      border-radius: 0;
      background: transparent;
      box-shadow: none;
      padding-inline-start: var(--_cell-spacing-inline);
      outline-offset: -2px;
    }

    td ${DropdownWrapper}:is(:hover, .open) ${CurrentValue},
    td input.text:hover {
      background: var(--ff-rule-cell-hover);
    }

    td:has(> craft-combobox) {
      padding-inline: calc(var(--_cell-spacing-inline) - var(--c-spacing-xs));

      &:is(:hover, :has(> craft-combobox[open])) {
        background: var(--ff-rule-cell-hover);
      }
    }

    td craft-combobox {
      --c-input-fill: transparent;

      > [slot="selection"] > li {
        display: flex;
        align-items: center;
        margin-inline-end: var(--c-spacing-sm);
      }

      craft-combobox-token[removable] {
        --c-spacing-xs: var(--c-spacing-sm);
        padding-inline: calc(var(--c-spacing-sm) / 2);

        &:is(:hover, :focus-within) {
          color: var(--c-color-danger-on-quiet);
          background: var(--c-color-danger-fill-quiet);
        }
      }
    }

    td ${DropdownWrapper}:focus-visible {
      outline-offset: -2px;
    }
  }
`;

export const RuleSummary = styled.div`
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--c-spacing-md);
  margin-block-start: calc(var(--c-spacing-sm) + var(--c-spacing-xs));
  line-height: var(--c-leading-normal);

  > craft-select-rich {
    inline-size: max-content;
    max-inline-size: 100%;
  }

  > craft-select-rich:first-child {
    min-inline-size: 8rem;
  }
`;

export const RuleOption = styled.span`
  display: inline-flex;
  align-items: center;
  gap: calc(var(--c-spacing-sm) + var(--c-spacing-xs));
  white-space: nowrap;

  craft-select-invoker > & {
    display: flex;
  }

  > span:first-child {
    display: inline-grid;
    flex: 0 0 1.125rem;
    block-size: 1.125rem;
    place-items: center;
    border-radius: var(--c-radius-sm);
    background: var(--c-color-fill-loud);
    color: var(--c-color-on-loud);
  }
`;
