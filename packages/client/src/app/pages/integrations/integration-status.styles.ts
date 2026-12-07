import { colors } from "@ff-client/styles/variables";

export const integrationStatusColors = {
  error: {
    foreground: `light-dark(${colors.red600}, var(--fg-error))`,
    background: `light-dark(${colors.red100}, var(--bg-error))`,
    border: `light-dark(
      color-mix(in srgb, ${colors.red300}, ${colors.red200}),
      color-mix(in srgb, var(--fg-error) 14%, var(--border-error))
    )`,
    selectedAccent: `light-dark(${colors.red200}, #fecaca)`,
    selectedBackground: `light-dark(${colors.red700}, #9f2536)`,
  },
  warning: {
    foreground: colors.warning,
    border: `light-dark(
      color-mix(in srgb, ${colors.yellow600} 32%, ${colors.yellow050}),
      color-mix(in srgb, #9c741d 58%, var(--pane-bg, #1c2027))
    )`,
    selectedAccent: `light-dark(${colors.yellow100}, #ffe29a)`,
    selectedBackground: "light-dark(#94600a, #89560a)",
    background: `light-dark(${colors.yellow050}, color-mix(in srgb, #eab54a 12%, var(--pane-bg, #1c2027)))`,
  },
};
