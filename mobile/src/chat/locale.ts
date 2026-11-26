export function deviceLocale(): string {
  return (typeof navigator !== 'undefined' && navigator.language) || 'en';
}
