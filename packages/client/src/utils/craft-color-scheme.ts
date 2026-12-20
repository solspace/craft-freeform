export const getCraftColorScheme = () =>
  document.documentElement.dataset.theme === "dark" ? "dark" : "light";

export const subscribeToCraftColorScheme = (onChange: () => void) => {
  const observer = new MutationObserver(onChange);
  observer.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ["data-theme"],
  });
  return () => observer.disconnect();
};
