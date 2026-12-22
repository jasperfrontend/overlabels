import { forbidsAttribute, forbidsElement } from './sanitize';

/**
 * Turns finished overlay markup into elements, without what an overlay may not
 * contain (utils/sanitize). Saved source is already clean; this runs after the
 * overlay's own logic and values have been filled in, on what the browser's
 * parser really made of it.
 *
 * It is parsed in a document of its own, where nothing loads and nothing runs,
 * so nothing can happen before it has been cleaned.
 */
let inert: Document | null = null;

function clean(root: Element): void {
  // SVG keeps the case of attributeName, HTML does not.
  let current: Element;
  const read = (name: string) => Array.from(current.attributes).find((attribute) => attribute.name.toLowerCase() === name)?.value;

  for (const element of root.querySelectorAll('*')) {
    current = element;
    if (forbidsElement(element.localName.toLowerCase(), read)) {
      element.remove();
      continue;
    }
    // Backwards, because removing one moves the ones after it.
    for (let i = element.attributes.length - 1; i >= 0; i--) {
      const attribute = element.attributes[i];
      if (forbidsAttribute(attribute.name.toLowerCase(), attribute.value)) element.removeAttributeNode(attribute);
    }
  }
}

/** A wrapper element holding the markup, ready for morphdom. */
export function parseOverlayMarkup(html: string): HTMLElement {
  inert ??= document.implementation.createHTMLDocument('');
  const root = inert.createElement('div');
  root.innerHTML = html;
  clean(root);
  return root;
}

/** The elements of a head field, ready to be cloned into the page's head. */
export function parseOverlayHead(head: string): Element[] {
  const parsed = new DOMParser().parseFromString(`<head>${head}</head>`, 'text/html').head;
  clean(parsed);
  return Array.from(parsed.children);
}
