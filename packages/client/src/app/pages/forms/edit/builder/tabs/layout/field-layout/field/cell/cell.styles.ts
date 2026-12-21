import { contentPreview } from "@ff-client/styles/content-preview";
import { textControl } from "@ff-client/styles/craft6";
import { CardCell } from "@ff-client/styles/field-cells/cards";
import { RangeCell } from "@ff-client/styles/field-cells/range";
import { RatingCell } from "@ff-client/styles/field-cells/rating";
import { SignatureCell } from "@ff-client/styles/field-cells/signature";
import { SquareCell } from "@ff-client/styles/field-cells/square";
import { StripeCell } from "@ff-client/styles/field-cells/stripe";
import { TableCell } from "@ff-client/styles/field-cells/table";
import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import { animated } from "@react-spring/web";
import styled from "styled-components";

export const Label = styled.label`
  display: flex;
  align-items: flex-start;
  gap: ${spacings.xs};

  min-height: 18px;
  margin-bottom: 6px;
  font-weight: 500;
  color: ${colors.gray600};

  overflow: hidden;

  .field-required {
    position: relative;
    top: -2px;
    margin-inline-start: 3px;
    font-size: 11px;
    font-weight: 600;
    color: ${colors.error};
    vertical-align: baseline;
  }
`;

export const LabelText = styled.div``;

const iconSize = 16;
export const LabelIcon = styled.div`
  fill: currentColor;
  flex: 0 0 22px;
  position: relative;
  display: grid;
  place-items: center;

  width: 22px;
  height: 18px;
  margin-block-start: 2px;
  font-size: ${iconSize}px;
  border-radius: var(--c-radius-sm);
  color: var(--c-text-quiet);
  opacity: 0;
  transition: opacity 120ms ease-out;

  &[data-loading='true'] { opacity: 1; }

  @media (prefers-reduced-motion: reduce) { transition: none; }
`;

export const Icon = styled(animated.div)`
  fill: currentColor;
  position: absolute;

  &,
  svg {
    display: block;
    width: ${iconSize}px;
    height: ${iconSize}px;
    font-size: ${iconSize}px;
  }
`;

export const Instructions = styled.div`
  margin-top: -6px;
  margin-bottom: 6px;

  color: light-dark(${colors.gray300}, ${colors.muted});
  font-style: italic;
  font-size: 12px;
`;

export const FieldCellWrapper = styled.div`
  display: flex;
  flex-direction: column;

  height: 100%;
  padding: 10px ${spacings.md};
  margin: 0;

  border: 1px solid transparent;
  border-radius: ${borderRadius.md};

  transition:
    border-color 0.2s ease-out,
    background-color 0.2s ease-out;

  .location-component-required {
    color: ${colors.error};
    font-weight: 600;
    vertical-align: baseline;
  }

  .location-preview-search {
    position: relative;
    > input:not([type='checkbox']):not([type='radio']) { padding-inline-start: 36px; }
    > svg {
      position: absolute;
      inset-inline-start: 12px;
      top: 50%;
      width: 16px;
      height: 16px;
      transform: translateY(-50%);
      opacity: .65;
      pointer-events: none;
    }
  }

  &.input-only {
    flex-direction: row !important;
    gap: ${spacings.sm};
  }

  &.active {
    border: 1px dashed var(--c-color-accent-border-normal);
  }

  &:hover {
    background: var(--c-color-neutral-fill-quiet);

    &:not(.active) {
      border: 1px solid var(--c-color-neutral-border-quiet);
    }
  }

  &:hover > ${Label} > ${LabelIcon},
  &.active > ${Label} > ${LabelIcon} {
    opacity: 1;
  }

  &:hover > ${Label} > ${LabelIcon}[data-loading='false'],
  &:focus-within > ${Label} > ${LabelIcon}[data-loading='false'] {
    opacity: 1;
    background-color: var(--c-color-accent-fill-quiet);
    color: var(--c-color-accent-on-quiet);
  }

  &.section-heading {
    padding-top: 22px;
    padding-bottom: 8px;
  }

  &.content-only .content-preview {
    > :first-child { margin-block-start: 0; }
    > :last-child { margin-block-end: 0; }
  }

  .sample-preview {
    position: relative;
    input:not([type='checkbox']):not([type='radio']), textarea { padding-inline-end: 32px; }
    select:not([multiple]) { padding-inline-end: 50px; }
  }

  &.errors {
    &,
    label {
      color: ${colors.error};
    }

    input,
    textarea,
    div.select,
    select,
    .file-upload-sample,
    .ff-signature-preview__pad {
      border-color: ${colors.error} !important;
    }

    div.select {
      border: 1px solid;
    }

    input.checkbox ~ label:before {
      border-color: ${colors.error};
    }
  }

  .ff-preview-choice {
    display: inline-flex;
    align-items: flex-start;
    gap: 8px;
    min-height: 24px;
    margin: 0;
    color: var(--c-text-default);
    line-height: 24px;

    > input[type='checkbox'], > input[type='radio'] {
      appearance: none;
      position: static;
      flex: 0 0 16px;
      width: 16px;
      height: 16px;
      margin: 4px 0 0;
      border: 1px solid ${colors.inputBorder};
      border-radius: 3px;
      background: var(--c-surface-default);
      box-shadow: none;
      opacity: 1;
      box-sizing: border-box;

      &:checked {
        border-color: var(--c-color-accent-fill-loud);
        background: var(--c-color-accent-fill-loud);
      }
    }
    > input[type='radio'] {
      border-radius: 50%;
      &:checked { box-shadow: inset 0 0 0 4px var(--c-surface-default); }
    }
    > input[type='checkbox'] {
      display: inline-grid;
      place-content: center;
      color: var(--c-color-accent-on-loud);

      &:checked::after {
        content: '';
        position: static;
        width: 7px;
        height: 4px;
        border: solid currentColor;
        border-width: 0 0 2px 2px;
        transform: translateY(-1px) rotate(-45deg);
      }
    }
    &::before, &::after { display: none; }
    > span > p { margin: 0; }
    &.required > span::after {
      content: '*';
      margin-inline-start: 3px;
      color: ${colors.error};
    }
  }
  .options-one-line {
    display: inline-block;
    margin-inline-end: 16px;
  }

  input:not([type='checkbox']):not([type='radio']),
  textarea,
  select,
  .file-upload-sample {
    ${textControl}
    pointer-events: none;
    width: 100%;
    color: var(--c-text-default);
  }

  .file-upload-sample {
    box-sizing: border-box;
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: var(--c-size-control-md);
    padding-inline-end: 32px;
    line-height: 20px;
  }

  input:not([type='checkbox']):not([type='radio']),
  select:not([multiple]) {
    height: var(--c-size-control-md);
  }

  &[data-field-type='dropdown'],
  &[data-field-type='multiple-select'] {
    /* Give selects a subtle tint alongside the text previews. Craft also
       paints these controls using the local UI control roles. */
    --ui-control-bg-color: ${colors.selectBackground};
    --ui-control-hover-bg-color: ${colors.selectBackground};
    --ui-control-active-bg-color: ${colors.selectBackground};

    .select {
      position: relative;
      background: transparent;
      border: 0;
      box-shadow: none;

      &:has(> select:not([multiple]))::after {
        content: '';
        position: absolute;
        display: block;
        inset-inline-end: var(--c-input-spacing-inline);
        top: calc(50% - 5px);
        margin-block-start: 0;
        width: 7px;
        height: 7px;
        border: solid currentColor;
        border-width: 0 2px 2px 0;
        transform: rotate(45deg);
        pointer-events: none;
      }
    }
    select, .select > select {
      border: 1px solid ${colors.inputBorder};
      border-radius: 3px;
    }
    select, select:hover, select:focus {
      background-color: light-dark(#fff, ${colors.selectBackground});
      box-shadow: none;
      color: light-dark(${colors.gray500}, ${colors.text});
    }
    select:not([multiple]) {
      appearance: none;
      padding-inline-end: 30px;
    }
  }

  &[data-field-type='multiple-select'] select[multiple] {
    box-sizing: border-box;
    min-height: 114px;
    padding: 4px;
    font: inherit;
    line-height: 20px;

    option {
      padding: 4px 6px;
      border-radius: 3px;
      color: light-dark(${colors.gray500}, ${colors.text});
    }

    option:checked {
      color: ${colors.gray600};
      background: var(--ui-control-bg-color);
    }

    optgroup {
      padding: 4px 6px;
      color: ${colors.gray600};
      font-weight: 500;
    }
  }

  &[data-field-type='html'],
  &[data-field-type='rich-text'] {
    ul,
    ol {
      padding-inline-start: 40px;
      margin-block: 1em;
      list-style-position: outside;
    }

    ul {
      list-style-type: disc;
    }

    ol {
      list-style-type: decimal;
    }

    ul ul {
      list-style-type: circle;
    }

    ul ul ul {
      list-style-type: square;
    }

    li {
      display: list-item;
    }

    li > ul,
    li > ol {
      margin-block: 0.25em;
    }
  }

  &[data-field-type='rich-text'] {
    blockquote {
      border-left: 2px solid #d9d9d9;
      margin-left: 0;
      padding-left: 10px;
    }

    pre {
      border: 1px solid #d9d9d9;
      padding: 10px;
      white-space: pre-wrap;
      background-color: light-dark(rgb(247, 247, 247), var(--ui-control-bg-color));
    }

    table {
      border-collapse: collapse;
      width: 100%;

      border: 1px solid light-dark(black, ${colors.border});

      td {
        border: 1px solid light-dark(black, ${colors.border});
        padding: 5px;
      }
    }

    pre {
      margin: 1em 0;
    }
  }

  &[data-field-type='cards'] {
    .ff-cards {
      display: grid;
      grid-template-columns: repeat(var(--card-columns, 5), 1fr);
      gap: ${spacings.sm};

      &__empty {
        grid-column: 1 / -1;
        padding-top: 10px;

        color: light-dark(${colors.gray500}, ${colors.text});
        text-align: left;
        font-style: italic;
      }

      &__card {
        display: grid;
        grid-template-rows: min-content 20px auto;
        gap: 5px;

        background: light-dark(${colors.white}, var(--ui-control-bg-color));
        border: 1px solid light-dark(${colors.gray200}, ${colors.border});
        border-radius: 8px;

        &__image {
          border: none;
          border-top-left-radius: 8px;
          border-top-right-radius: 8px;

          overflow: hidden;
          text-align: center;

          img {
            width: 100%;
          }

          svg {
            width: 100%;
            max-height: 80px;

            fill: light-dark(${colors.gray200}, ${colors.muted});
          }
        }

        &__label {
          height: 20px;
          padding: 0 ${spacings.sm};

          overflow: hidden;
          white-space: nowrap;
          text-overflow: ellipsis;
          font-weight: bold;
        }

        &__description {
          padding: 0 ${spacings.sm} ${spacings.sm};

          color: light-dark(${colors.gray500}, ${colors.text});
          font-size: 12px;
          font-style: italic;
        }

        &__label,
        &__description {
          text-align: center;
        }
      }
    }
  }

  ${StripeCell}
  ${SquareCell}
  ${CardCell}
  ${RatingCell}
  ${RangeCell}
  ${SignatureCell}
  ${TableCell}
`;

export const Row = styled.div`
  display: flex;
  flex-direction: row;
`;

export const SampleValueMarker = styled.div<{ $select?: boolean }>`
  position: absolute;
  right: ${({ $select }) => ($select ? "30px" : "8px")};
  top: 8px;
  display: flex;
  opacity: 0;
  pointer-events: none;
  transition: opacity 120ms ease-out;

  ${FieldCellWrapper}:hover > .sample-preview > &,
  ${FieldCellWrapper}.active > .sample-preview > &,
  ${FieldCellWrapper}:focus-within > .sample-preview > & {
    opacity: 1;
    pointer-events: auto;
  }

  @media (prefers-reduced-motion: reduce) { transition: none; }

  button {
    display: flex;
    padding: 0;
    border: 0;
    background: transparent;
    color: light-dark(${colors.gray300}, ${colors.muted});
  }
  button:hover, button:focus { color: #3476b8; }
  button:focus-visible { outline: 2px solid #3476b8; outline-offset: 2px; border-radius: 3px; }
`;

export const HtmlPreviewElement = styled.div<{ $fullWidth?: boolean }>`
  ${contentPreview}
  ${({ $fullWidth }) => $fullWidth && "flex: 1; min-width: 0;"}

  a {
    pointer-events: none;
  }
`;
