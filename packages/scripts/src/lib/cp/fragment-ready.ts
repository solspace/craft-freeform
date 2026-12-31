/** Reinitialize controls added as Craft replaces or mounts a control panel fragment. */
export function whenCpFragmentAdded(
  selector: string,
  callback: () => void,
): void {
  const observer = new MutationObserver((records) => {
    const hasNewFragment = records.some(({ target, addedNodes }) =>
      Array.from(addedNodes).some(
        (node) =>
          node instanceof Element &&
          (node.matches(selector) ||
            node.querySelector(selector) ||
            (target instanceof Element && target.closest(selector))),
      ),
    );
    if (hasNewFragment) callback();
  });

  observer.observe(document.documentElement, {
    childList: true,
    subtree: true,
  });
  callback();
}
