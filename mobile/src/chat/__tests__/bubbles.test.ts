import type { AuthorType, Role } from '@/api/types';

import { isOwnMessage, showsAuthorLabel } from '../bubbles';

describe('isOwnMessage', () => {
  it('puts only the fan\'s messages on the fan\'s own side', () => {
    expect(isOwnMessage('fan', 'fan')).toBe(true);
    for (const author of ['ai', 'creator', 'team'] as AuthorType[]) {
      expect(isOwnMessage('fan', author)).toBe(false);
    }
  });

  it.each(['creator', 'team'] as Role[])('puts Nova, the team and the AI on the own side for a %s, and the fan on the other', (role) => {
    for (const author of ['ai', 'creator', 'team'] as AuthorType[]) {
      expect(isOwnMessage(role, author)).toBe(true);
    }
    expect(isOwnMessage(role, 'fan')).toBe(false);
  });
});

describe('showsAuthorLabel', () => {
  it('leaves the fan\'s own messages unlabelled and names every author to staff', () => {
    expect(showsAuthorLabel('fan', 'fan')).toBe(false);
    for (const author of ['ai', 'creator', 'team'] as AuthorType[]) {
      expect(showsAuthorLabel('fan', author)).toBe(true);
    }
    for (const role of ['creator', 'team'] as Role[]) {
      for (const author of ['fan', 'ai', 'creator', 'team'] as AuthorType[]) {
        expect(showsAuthorLabel(role, author)).toBe(true);
      }
    }
  });
});
