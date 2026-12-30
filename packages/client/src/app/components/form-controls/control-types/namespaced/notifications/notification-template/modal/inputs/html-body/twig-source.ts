type TextMatch = { node: Text; start: number; end: number };
export type TwigFragment = {
  kind: "code" | "text";
  index: number;
  start: number;
  end: number;
};

export function getTwigTextMatches(root: DocumentFragment | HTMLElement) {
  const walker = root.ownerDocument.createTreeWalker(
    root,
    NodeFilter.SHOW_TEXT,
  );
  const matches: TextMatch[] = [];
  while (walker.nextNode()) {
    const node = walker.currentNode as Text;
    if (
      node.parentElement?.closest("code, [data-freeform-token], script, style")
    )
      continue;

    const expressions = node.data.matchAll(
      /\{\{(?:[^"'\\}]|\\[\s\S]|"(?:[^"\\]|\\[\s\S])*"|'(?:[^'\\]|\\[\s\S])*'|}(?!}))*}+\}|\{%(?:[^"'\\%]|\\[\s\S]|"(?:[^"\\]|\\[\s\S])*"|'(?:[^'\\]|\\[\s\S])*'|%(?!}))*%\}|\{#[\s\S]*?#\}/g,
    );
    for (const match of expressions) {
      matches.push({
        node,
        start: match.index,
        end: match.index + match[0].length,
      });
    }
  }

  return matches;
}

const countLineBreaks = (value: string): number =>
  value.split(/\r\n|\r|\n/).length - 1;

export function getTwigDiagnosticSource(html: string) {
  const fragments: TwigFragment[] = [];
  if (!/\{[{%#]|data-freeform-token/.test(html)) {
    return { source: html, fragments };
  }

  const template = document.createElement("template");
  template.innerHTML = html.trim();
  let marker = "freeform-twig-fragment";
  while (html.includes(marker)) marker += "-";

  const addFragment = (kind: TwigFragment["kind"], index: number) => {
    const id = fragments.length;
    fragments.push({ kind, index, start: 0, end: 0 });
    return [
      document.createComment(`${marker}:${id}:start`),
      document.createComment(`${marker}:${id}:end`),
    ] as const;
  };

  template.content.querySelectorAll("code").forEach((code, index) => {
    if (
      !/\{[{%#]/.test(code.textContent) &&
      !code.querySelector("[data-freeform-token]")
    )
      return;
    const [start, end] = addFragment("code", index);
    code.before(start);
    code.after(end);
  });

  // Split text nodes from right to left so the earlier match offsets stay valid.
  const matches = getTwigTextMatches(template.content);
  for (let index = matches.length - 1; index >= 0; index -= 1) {
    const { node, start, end } = matches[index];
    const [startMarker, endMarker] = addFragment("text", index);
    const next = node.splitText(end);
    node.splitText(start).before(startMarker);
    next.before(endMarker);
  }

  if (!fragments.length) return { source: html, fragments };

  // The markers exist only in the detached diagnostic copy. Separate each
  // fragment so the server can distinguish warnings on the same HTML line.
  const source = template.innerHTML;
  const boundaries = source.matchAll(
    new RegExp(`<!--${marker}:(\\d+):(start|end)-->`, "g"),
  );
  let result = "";
  let offset = 0;
  let line = 1;
  for (const boundary of boundaries) {
    const preceding = source.slice(offset, boundary.index);
    result += preceding;
    line += countLineBreaks(preceding);
    offset = boundary.index + boundary[0].length;

    const fragment = fragments[Number(boundary[1])];
    if (boundary[2] === "end") fragment.end = line;
    if (result) {
      result += "\n";
      line += 1;
    }
    if (boundary[2] === "start") fragment.start = line;
  }

  return { source: result + source.slice(offset), fragments };
}
