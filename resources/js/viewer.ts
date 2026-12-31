export function supportsViewer() {
  return typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function';
}

export function control(label: string, action: () => void) {
  const button = document.createElement('button');
  button.type = 'button';
  button.textContent = label;
  button.addEventListener('click', action);
  return button;
}

/** Native modal focus containment, Escape and a visible exit on phones too. */
export function viewer(label: string, trigger: HTMLElement, restore?: () => void) {
  const dialog = document.createElement('dialog');
  dialog.className = 'media-viewer';
  dialog.setAttribute('aria-label', label);
  const toolbar = document.createElement('div');
  toolbar.className = 'viewer-toolbar';
  const close = control('Close ×', () => dialog.close());
  toolbar.append(close);
  dialog.append(toolbar);
  dialog.addEventListener('close', () => {
    restore?.();
    dialog.remove();
    trigger.focus({ preventScroll: true });
  }, { once: true });
  document.body.append(dialog);
  return { dialog, toolbar };
}
