import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";

const impactColors = {
  affected: {
    text: "light-dark(#9b2731, #ffc3c9)",
    background: "light-dark(#feeff0, #4b282e)",
  },
  conditional: {
    text: "light-dark(#805000, #ffdb90)",
    background: "light-dark(#fff3d2, #46361b)",
  },
  unaffected: {
    text: "light-dark(#236447, #a4e7bf)",
    background: "light-dark(#edf8f1, #1d382b)",
  },
  reviewing: {
    text: "light-dark(#1e5597, #a7caff)",
    background: "light-dark(#e9f2ff, #253650)",
  },
};

export const ProviderUpdatesSection = styled.section`
  container-type: inline-size;

  > h2 {
    margin: 0 0 4px;
  }
`;

export const ProviderUpdatesIntro = styled.div`
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 16px;
  margin-block-end: 10px;

  > a {
    margin-inline-start: auto;
  }
`;

export const ProviderUpdatesArchiveLink = styled.a`
  &.btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;

    > svg[data-freeform-icon] {
      font-size: 11px;
      line-height: 1;
    }
  }
`;

export const ProviderUpdatesDescription = styled.p`
  flex: 1 1 28rem;
  margin: 0;
  color: ${colors.muted};
`;

export const ProviderUpdatesTableFrame = styled.div`
  border: 1px solid ${colors.border};
  border-radius: 8px;
  background: ${colors.surface};
`;

export const ProviderName = styled.div`
  display: flex;
  align-items: center;
  gap: 6px;
  min-height: 22px;

  > span {
    display: grid;
    flex: none;
    width: 22px;
    height: 22px;
    place-items: center;
  }

  svg {
    display: block;
    width: 14px;
    height: 14px;
  }

  &:has(> span) + time {
    margin-inline-start: 28px;
  }
`;

export const ProviderUpdatesTable = styled.table`
  width: 100%;
  margin: 0;
  border-collapse: separate;
  border-spacing: 0;
  table-layout: fixed;
  text-align: start;

  :is(th, td) {
    padding: 10px 12px;
    text-align: start;
    vertical-align: top;
    overflow-wrap: anywhere;
  }

  thead th {
    padding-block: 7px;
    background: var(--ff-panel-header-bg, var(--c-surface-default));
    color: ${colors.text};
    font-size: 12px;
    font-weight: 600;

    &:first-child {
      width: 9.5rem;
      border-start-start-radius: 7px;
    }

    &:last-child {
      width: 9rem;
      border-start-end-radius: 7px;
    }
  }

  tbody {
    :is(th, td) {
      border-block-start: 1px solid ${colors.hairline};
    }

    th {
      color: ${colors.text};
      font-weight: 600;
    }

    p {
      margin: 2px 0 0;
      color: ${colors.muted};
    }

    time {
      display: block;
      margin-block-start: 2px;
      color: ${colors.muted};
      font-size: 11px;
      font-weight: 400;
    }
  }

  @container (max-width: 40rem) {
    &,
    tbody {
      display: block;
    }

    thead {
      position: absolute;
      width: 1px;
      height: 1px;
      overflow: hidden;
      clip-path: inset(50%);
      white-space: nowrap;
    }

    tbody tr {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, max-content);
      grid-template-areas: "provider impact" "announcement announcement";
      gap: 6px 12px;
      padding: 10px 12px;
    }

    tbody tr + tr {
      border-block-start: 1px solid ${colors.hairline};
    }

    tbody :is(th, td) {
      display: block;
      padding: 0;
      border: 0;
    }

    tbody th {
      grid-area: provider;
    }

    tbody td:first-of-type {
      grid-area: announcement;
    }

    tbody td:last-child {
      grid-area: impact;
      justify-self: end;
      max-width: 10rem;
    }
  }

  @container (max-width: 18rem) {
    tbody tr {
      grid-template-columns: minmax(0, 1fr);
      grid-template-areas: "provider" "impact" "announcement";
    }

    tbody td:last-child {
      justify-self: start;
    }
  }
`;

export const ProviderUpdateDetailsLink = styled.a`
  display: block;
  color: ${colors.link};
  text-decoration: none;

  > strong {
    font-weight: 600;
    line-height: 22px;
  }

  > span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-block-start: 4px;
    font-size: 12px;
    font-weight: 600;
  }

  > span > svg[data-freeform-icon] {
    font-size: 9px;
    line-height: 1;
  }

  &:hover {
    text-decoration: none;

    > strong,
    > span {
      text-decoration: underline;
    }
  }
`;

export const ProviderUpdateLabel = styled.span<{
  $impact: keyof typeof impactColors;
}>`
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-height: 22px;
  padding: 2px 8px;
  border-radius: 999px;
  background: ${({ $impact }) => impactColors[$impact].background};
  color: ${({ $impact }) => impactColors[$impact].text};
  font-size: 11px;
  font-weight: 600;
  line-height: 1.25;

  &::before {
    content: "";
    flex: 0 0 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
  }
`;

export const ProviderUpdatesLegend = styled.dl`
  display: grid;
  gap: 6px;
  margin: 14px 0 0;

  > div {
    display: grid;
    grid-template-columns: 7rem minmax(0, 1fr);
    align-items: center;
    gap: 4px 10px;
  }

  dt {
    display: flex;
  }

  dd {
    margin: 0;
    color: ${colors.muted};
    font-size: 12px;
  }

  @container (max-width: 18rem) {
    > div {
      grid-template-columns: minmax(0, 1fr);
    }
  }
`;
