import { createGlobalStyle } from "styled-components";

const style = createGlobalStyle`
  .cp-header-bar__breadcrumbs craft-breadcrumbs.freeform-breadcrumbs {
    --c-icon-size: var(--c-size-icon-xs);
    margin-inline-start: 1px;

    craft-breadcrumb-item > .cp-link:hover {
      text-decoration: underline;
    }

    .freeform-site-crumb-trigger {
      margin-inline-start: calc(var(--c-spacing-sm) * -1);
    }
  }

  .cp-header-bar__breadcrumbs:has(
    .cp-header-bar__system:not(.cp-header-bar__system--collapsed)
  ) craft-breadcrumbs.freeform-breadcrumbs {
    margin-inline-start: calc(var(--c-spacing-md) * 2 + 1px);
  }
`;

export default style;
