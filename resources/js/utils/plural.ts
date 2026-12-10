/**
 * "1 tag", "2 tags". Counts in the interface never read "1 items".
 * The plural defaults to the singular plus an s; pass it for "entry/entries".
 */
export function plural(count: number, one: string, many: string = `${one}s`): string {
  return `${count} ${count === 1 ? one : many}`;
}
