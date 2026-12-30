export const getTwigSource = (value: unknown) =>
  typeof value === "string" && /\{[{%#]/.test(value)
    ? value.replace(/\r\n?/g, "\n")
    : "";
