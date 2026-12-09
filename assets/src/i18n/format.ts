type Params = Record<string, string | number> | undefined;

/**
 * Fills a message: {name} takes the value, {name|one|other} picks a word by the
 * count, e.g. '{n} {n|user|users}'.
 */
export function format(template: string, params: Params): string {
  return template.replace(/\{(\w+)(?:\|([^|}]*)\|([^}]*))?\}/g, (whole, p: string, one?: string, other?: string) => {
    if (!params || !(p in params)) return whole;
    const value = params[p];
    if (one === undefined) return String(value);
    const n = typeof value === 'number' ? value : Number(String(value).replace(/[^\d.-]/g, ''));
    return n === 1 ? one : (other ?? '');
  });
}
