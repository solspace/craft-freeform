const statusColors = (tone: "danger" | "warning") => ({
  foreground: `var(--c-color-${tone}-on-quiet)`,
  background: `var(--c-color-${tone}-fill-quiet)`,
  border: `var(--c-color-${tone}-border-normal)`,
  selectedForeground: `var(--c-color-${tone}-on-normal)`,
  selectedBackground: `var(--c-color-${tone}-fill-normal)`,
});

export const integrationStatusColors = {
  error: statusColors("danger"),
  warning: statusColors("warning"),
};
