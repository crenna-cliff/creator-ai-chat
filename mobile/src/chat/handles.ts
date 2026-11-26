import type { Href } from 'expo-router';

export function fanPath(handle: string): Href {
  return { pathname: '/fans/[handle]', params: { handle } };
}

export function creatorPath(handle: string): Href {
  return { pathname: '/[creator]', params: { creator: handle } };
}

export function displayHandle(handle: string): string {
  return `@${handle}`;
}

export function handleFromParam(param: string | undefined): string {
  return (param ?? '').replace(/^@/, '');
}

export function flag(countryCode: string): string {
  return [...countryCode.toUpperCase()].map((letter) => String.fromCodePoint(0x1f1e6 + letter.charCodeAt(0) - 65)).join('');
}
