/**
 * Puck writes style tags while it runs, for example to hide the block being dragged.
 * The site's security policy only accepts style tags carrying the page's nonce, and
 * Puck has no setting for it, so this adds the nonce to the ones a document creates.
 */
export function signStyles(target: Document, nonce: string | undefined): void {
  if (!nonce || signed.has(target)) {
    return;
  }
  signed.add(target);

  const create = target.createElement.bind(target) as (name: string, options?: ElementCreationOptions) => HTMLElement;
  target.createElement = ((name: string, options?: ElementCreationOptions) => {
    const element = create(name, options);
    if (name.toLowerCase() === 'style') {
      element.nonce = nonce;
      // Puck copies these into its frame, and browsers leave the nonce out of copies.
      const clone = element.cloneNode.bind(element);
      element.cloneNode = (deep?: boolean) => Object.assign(clone(deep) as HTMLElement, { nonce });
    }
    return element;
  }) as Document['createElement'];
}

const signed = new WeakSet<Document>();
