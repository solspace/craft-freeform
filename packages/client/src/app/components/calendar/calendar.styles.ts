import styled from "styled-components";

export const Calendar = styled.div`
  .react-datepicker-wrapper {
    display: block;
  }

  .react-datepicker-popper {
    z-index: 2;
  }

  .react-datepicker__input-container {
    display: flex;
    align-items: center;

    &.react-datepicker__view-calendar-icon > input {
      padding-inline-start: calc(var(--c-spacing-lg) * 2);
    }

    &:has(.react-datepicker__close-icon) > input {
      padding-inline-end: calc(var(--c-spacing-lg) * 2);
    }

    .react-datepicker__calendar-icon {
      z-index: 1;
      inset-inline-start: var(--c-spacing-md);
      padding: 0;
      color: var(--c-color-neutral-on-quiet);
    }
  }

  .react-datepicker__close-icon {
    z-index: 1;
    display: flex;
    align-items: center;
    inset-inline: auto var(--c-spacing-sm);
  }

  .react-datepicker__close-icon::after {
    background: var(--c-color-neutral-fill-normal);
    color: var(--c-color-neutral-on-normal);
  }

  .react-datepicker {
    font: inherit;
    font-size: .875rem;
    color: var(--c-color-neutral-on-quiet);
    background: var(--c-surface-overlay);
    border: 1px solid var(--c-color-neutral-border-normal);
    border-radius: var(--c-radius-md);
    box-shadow: var(--c-shadow-overlay);
  }

  .react-datepicker__header {
    background: var(--c-surface-overlay);
    border-bottom-color: var(--c-color-neutral-border-quiet);
  }

  .react-datepicker__current-month {
    min-block-size: 2rem;
    line-height: 2rem;
  }

  .react-datepicker__current-month,
  .react-datepicker__day-name,
  .react-datepicker__day {
    color: inherit;
  }

  .react-datepicker__day--outside-month {
    color: var(--c-color-neutral-on-normal);
  }

  .react-datepicker__day:not([aria-disabled="true"]):hover,
  .react-datepicker__day--keyboard-selected {
    background: var(--c-color-accent-fill-quiet);
    color: var(--c-color-accent-on-quiet);
  }

  .react-datepicker__day--selected {
    background: var(--c-color-accent-fill-loud);
    color: var(--c-color-accent-on-loud);
  }

  .react-datepicker__navigation-icon::before {
    border-color: var(--c-color-neutral-on-quiet);
  }

  .react-datepicker__navigation {
    inset-block-start: var(--c-spacing-md);
  }
`;
