/**
 * The toggle groups of a product gallery page (resources/views/products/_toggle.blade.php):
 * a row of buttons sharing one data attribute, exactly one pressed. A pressed
 * button is the blue outline, the rest slate. `onPick` gets the clicked
 * button's value.
 */
export function wireToggle(root: HTMLElement, attr: string, onPick: (value: string) => void): void {
  const buttons = Array.from(root.querySelectorAll<HTMLButtonElement>(`[${attr}]`));
  for (const button of buttons) {
    button.addEventListener('click', () => {
      for (const b of buttons) {
        const on = b === button;
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.classList.toggle('btn-secondary', on);
        b.classList.toggle('btn-cancel', !on);
      }
      onPick(button.getAttribute(attr) ?? '');
    });
  }
}
