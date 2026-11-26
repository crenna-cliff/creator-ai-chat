import type { Href } from 'expo-router';

const BASE = 'https://app.invalid';

export function safeReturnPath(next: string | string[] | undefined): Href | null {
  const value = Array.isArray(next) ? next[0] : next;

  if (!value || !value.startsWith('/') || value.startsWith('//') || value.includes('\\')) {
    return null;
  }

  const url = new URL(value, BASE);

  if (url.origin !== BASE || url.pathname === '/') {
    return null;
  }

  return `${url.pathname}${url.search}` as Href;
}
