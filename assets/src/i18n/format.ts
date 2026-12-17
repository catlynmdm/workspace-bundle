type Params = Record<string, string | number> | undefined;

/**
 * Fills a message: {name} takes the value, {name|one|other} picks a word by the
 * count, e.g. '{n} {n|user|users}'. With a locale the language's own rule decides (French: 0 is singular).
 */
const rules = new Map<string, Intl.PluralRules>();
const isOne = (n: number, locale?: string) => {
  if (!locale) return n === 1;
  let r = rules.get(locale);
  if (!r) rules.set(locale, (r = new Intl.PluralRules(locale)));
  return r.select(n) === 'one';
};

export function format(template: string, params: Params, locale?: string): string {
  return template.replace(/\{(\w+)(?:\|([^|}]*)\|([^}]*))?\}/g, (whole, p: string, one?: string, other?: string) => {
    if (!params || !(p in params)) return whole;
    const value = params[p];
    if (one === undefined) return String(value);
    const n = typeof value === 'number' ? value : Number(String(value).replace(/[^\d-]/g, ''));
    return isOne(n, locale) ? one : (other ?? '');
  });
}
