import type { Message } from '@/api/types';

import { dayKey, dayLabel } from './time';

export type TimelineEntry =
  | { kind: 'day'; key: string; label: string }
  | { kind: 'message'; key: string; message: Message; first: boolean; last: boolean };

const GROUP_WINDOW_MS = 5 * 60_000;

function sameAuthor(a: Message, b: Message): boolean {
  return a.author_type === b.author_type && a.author_name === b.author_name;
}

function sameGroup(a: Message, b: Message): boolean {
  if (!sameAuthor(a, b) || !a.created_at || !b.created_at || dayKey(a.created_at) !== dayKey(b.created_at)) {
    return false;
  }
  return Math.abs(new Date(b.created_at).getTime() - new Date(a.created_at).getTime()) <= GROUP_WINDOW_MS;
}

/**
 * Day separators between days, and consecutive messages by the same author within a few minutes grouped.
 */
export function buildTimeline(messages: Message[], now: number = Date.now()): TimelineEntry[] {
  return messages.flatMap((message, index) => {
    const previous = messages[index - 1];
    const next = messages[index + 1];
    const entries: TimelineEntry[] = [];

    if (message.created_at && (!previous?.created_at || dayKey(previous.created_at) !== dayKey(message.created_at))) {
      entries.push({ kind: 'day', key: `day-${dayKey(message.created_at)}`, label: dayLabel(message.created_at, now) });
    }

    entries.push({
      kind: 'message',
      key: `message-${message.id}`,
      message,
      first: !previous || !sameGroup(previous, message),
      last: !next || !sameGroup(message, next),
    });

    return entries;
  });
}
