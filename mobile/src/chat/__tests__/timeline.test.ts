import type { Message } from '@/api/types';

import { buildTimeline } from '../timeline';

const NOW = new Date('2026-11-25T12:00:00').getTime();

function message(id: number, author_type: Message['author_type'], created_at: string | null, author_name: string | null = null): Message {
  return { id, author_type, author_label: author_type, author_name, body: `m${id}`, client_request_id: null, created_at };
}

describe('buildTimeline', () => {
  it('groups consecutive messages by the same author within five minutes', () => {
    const entries = buildTimeline(
      [
        message(1, 'fan', '2026-11-25T10:00:00'),
        message(2, 'fan', '2026-11-25T10:01:00'),
        message(3, 'ai', '2026-11-25T10:01:30'),
        message(4, 'fan', '2026-11-25T10:02:00'),
      ],
      NOW,
    );
    const messages = entries.filter((entry) => entry.kind === 'message');

    expect(messages.map((entry) => [entry.first, entry.last])).toEqual([
      [true, false],
      [false, true],
      [true, true],
      [true, true],
    ]);
  });

  it('starts a new group after a pause, and for a different person of the same kind', () => {
    const entries = buildTimeline(
      [
        message(1, 'team', '2026-11-25T10:00:00', 'Sam'),
        message(2, 'team', '2026-11-25T10:01:00', 'Alex'),
        message(3, 'team', '2026-11-25T10:20:00', 'Alex'),
      ],
      NOW,
    );

    expect(entries.filter((entry) => entry.kind === 'message').map((entry) => entry.first)).toEqual([true, true, true]);
  });

  it('adds a separator for each new day and names today and yesterday', () => {
    const entries = buildTimeline(
      [message(1, 'fan', '2026-11-24T23:59:00'), message(2, 'ai', '2026-11-25T00:01:00'), message(3, 'fan', '2026-11-25T00:02:00')],
      NOW,
    );

    expect(entries.filter((entry) => entry.kind === 'day').map((entry) => entry.kind === 'day' && entry.label)).toEqual(['Yesterday', 'Today']);
  });

  it('copes with messages that have no time yet', () => {
    const entries = buildTimeline([message(1, 'fan', null), message(2, 'fan', null)], NOW);

    expect(entries.every((entry) => entry.kind === 'message')).toBe(true);
    expect(entries.map((entry) => entry.kind === 'message' && entry.first)).toEqual([true, true]);
  });
});
