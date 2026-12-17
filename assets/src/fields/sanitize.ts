const ALLOWED = new Set(['P', 'BR', 'B', 'STRONG', 'I', 'EM', 'U', 'UL', 'OL', 'LI', 'A', 'H2', 'H3', 'H4', 'BLOCKQUOTE', 'SPAN', 'DIV', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD']);

/** Dropped with everything inside them; other unknown tags are unwrapped and their content kept. */
const DROPPED = new Set(['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'TEMPLATE', 'NOSCRIPT', 'SVG', 'MATH', 'TEXTAREA', 'SELECT']);

const SAFE_HREF = /^(https?:|mailto:|\/(?!\/))/i;

/**
 * Keeps formatting tags only; scripts, styles, handlers and non-http links are dropped.
 * The result is built afresh from the parsed input, so only the tags and the one
 * attribute (href on links) allowed here can reach the page, however deeply they are nested.
 */
export function sanitizeHtml(html: string): string {
  const source = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html').body.firstElementChild;
  const out = document.implementation.createHTMLDocument('');
  const root = out.createElement('div');

  const copy = (from: Node, to: Element) => {
    from.childNodes.forEach((node) => {
      if (node.nodeType === Node.TEXT_NODE) {
        to.appendChild(out.createTextNode(node.textContent ?? ''));
        return;
      }
      if (node.nodeType !== Node.ELEMENT_NODE) return;
      const el = node as Element;
      const tag = el.tagName.toUpperCase();
      if (DROPPED.has(tag)) return;
      if (!ALLOWED.has(tag)) {
        copy(el, to);
        return;
      }
      const clean = out.createElement(tag.toLowerCase());
      if (tag === 'A') {
        const href = el.getAttribute('href')?.trim();
        if (href && SAFE_HREF.test(href)) clean.setAttribute('href', href);
        clean.setAttribute('target', '_blank');
        clean.setAttribute('rel', 'noreferrer');
      }
      copy(el, clean);
      to.appendChild(clean);
    });
  };

  if (source) copy(source, root);
  return root.innerHTML;
}

/** The visible text of some HTML, for checks such as "is this rich text empty". */
export function htmlText(html: string): string {
  return new DOMParser().parseFromString(html, 'text/html').body.textContent ?? '';
}
