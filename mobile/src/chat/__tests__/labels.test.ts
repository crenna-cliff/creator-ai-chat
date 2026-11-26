import type { Message, Thread } from '@/api/types';
import { thread } from '@/testing/fixtures';

import { authorLabel, mergeThread, responderStatus } from '../labels';

const base: Thread = thread();

function msg(id: number): Message {
  return {
    id,
    author_type: 'fan',
    author_label: 'Fan',
    author_name: null,
    body: `m${id}`,
    client_request_id: null,
    created_at: null,
  };
}

describe('mergeThread', () => {
  it('appends only new messages and takes the latest status', () => {
    const previous = { ...base, messages: [msg(1), msg(2)] };
    const next = { ...base, reply_status: 'pending' as const, messages: [msg(2), msg(3)] };

    const merged = mergeThread(previous, next);

    expect(merged.messages.map((m) => m.id)).toEqual([1, 2, 3]);
    expect(merged.reply_status).toBe('pending');
  });
});

describe('authorLabel', () => {
  it('shows "You" to the fan and the fan name to staff', () => {
    expect(authorLabel(msg(1), 'fan', base)).toBe('You');
    expect(authorLabel(msg(1), 'creator', base)).toBe('Demo Fan One');
  });
});

describe('responderStatus', () => {
  it('says who is replying, once, and names the paused state as it is', () => {
    expect(responderStatus({ type: 'ai', label: "Nova's AI assistant", name: null })).toBe("Nova's AI assistant is replying");
    expect(responderStatus({ type: 'creator', label: 'Nova', name: 'Nova' })).toBe('Nova is replying');
    expect(responderStatus({ type: 'team', label: "Nova's team", name: 'Sam' })).toBe("Nova's team · Sam is replying");
    expect(responderStatus({ type: 'paused', label: 'AI replies are paused.', name: null })).toBe('AI replies are paused.');
  });
});
