import type { AuthorType, Role } from '@/api/types';

/**
 * A chat is drawn from the viewer's side: a fan's own messages are theirs, while for staff the creator side
 * (Nova, the team and the AI speaking for her) is theirs. The author label on each message stays true.
 */
export function isOwnMessage(viewerRole: Role, authorType: AuthorType): boolean {
  return viewerRole === 'fan' ? authorType === 'fan' : authorType !== 'fan';
}

/**
 * A fan knows their own messages, so they carry no author label. Staff see every author named, because the AI,
 * Nova and the team share one side of the thread.
 */
export function showsAuthorLabel(viewerRole: Role, authorType: AuthorType): boolean {
  return !(viewerRole === 'fan' && authorType === 'fan');
}
