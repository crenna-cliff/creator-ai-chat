import type { Routing, Thread, User } from '@/api/types';

export const DEMO_LOCALES = [
  { code: 'en-US', name: 'English (United States)' },
  { code: 'pt-PT', name: 'Português (Portugal)' },
  { code: 'en', name: 'English (no region)' },
];

export function routing(overrides: Partial<Routing> = {}): Routing {
  return {
    origin_country: null,
    origin_source: null,
    saved_shopping_country: null,
    shopping_countries: [],
    demo_fixture: false,
    locale: 'en-US',
    demo_locales: DEMO_LOCALES,
    ...overrides,
  };
}

export function conversation(overrides: Partial<Thread['conversation']> = {}): Thread['conversation'] {
  return {
    id: 7,
    fan_name: 'Demo Fan One',
    fan_handle: 'demofan1',
    creator_handle: 'nova',
    creator_avatar_url: null,
    reply_mode: 'ai',
    ai_paused: false,
    ...overrides,
  };
}

export function thread(overrides: Partial<Thread> = {}): Thread {
  return {
    conversation: conversation(),
    responder: { type: 'ai', label: "Nova's AI assistant", name: null },
    reply_status: 'idle',
    requests: [],
    offer: null,
    routing: routing(),
    viewer: { can_reply: false, can_take_over: false, can_release: false, can_resume_ai: false, join_hint: null },
    messages: [],
    ...overrides,
  };
}

export function user(overrides: Partial<User> = {}): User {
  return { id: 1, name: 'Demo Fan One', handle: 'demofan1', role: 'fan', demo_fixture_enabled: true, ...overrides };
}
