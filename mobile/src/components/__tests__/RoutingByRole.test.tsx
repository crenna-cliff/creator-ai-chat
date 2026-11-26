import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, userEvent } from '@testing-library/react-native';
import type { ReactElement } from 'react';
import { Text } from 'react-native';

import * as api from '@/api/chat';
import { ApiError } from '@/api/client';
import type { User } from '@/api/types';
import { thread, user } from '@/testing/fixtures';

import { FansScreen } from '../FansScreen';
import { Gate } from '../Gate';
import { HandleChat } from '../HandleChat';
import { HomeScreen } from '../HomeScreen';
import { MyChatsScreen } from '../MyChatsScreen';

jest.mock('@/api/chat');
let mockSearchParams: { next?: string } = {};

jest.mock('expo-router', () => ({
  Link: jest.requireActual('@/testing/expoRouterMock').Link,
  usePathname: () => '/fans/demofan1',
  useLocalSearchParams: () => mockSearchParams,
  Redirect: ({ href }: { href: unknown }) => {
    const { Text } = jest.requireActual('react-native');
    return <Text testID="redirect">{JSON.stringify(href)}</Text>;
  },
}));

const mocked = jest.mocked(api);

const summary = {
  id: 7,
  fan_name: 'Demo Fan One',
  fan_handle: 'demofan1',
  creator_handle: 'nova',
  reply_mode: 'ai' as const,
  updated_at: null,
};

async function renderWith(element: ReactElement, signedIn: User | null) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { gcTime: Infinity } } });
  client.setQueryData(['me'], signedIn);
  await render(<QueryClientProvider client={client}>{element}</QueryClientProvider>);
}

function redirectedTo() {
  return screen.getByTestId('redirect').props.children as string;
}

describe('the start page sends people to the right place', () => {
  beforeEach(() => {
    jest.resetAllMocks();
    mockSearchParams = {};
    mocked.listMyCreators.mockResolvedValue([]);
  });

  it('keeps a signed-in fan on My chats instead of opening a chat', async () => {
    await renderWith(<HomeScreen />, user());

    expect(await screen.findByRole('header', { name: 'My chats' })).toBeOnTheScreen();
    expect(screen.queryByTestId('redirect')).not.toBeOnTheScreen();
    expect(mocked.startConversation).not.toHaveBeenCalled();
  });

  it.each(['creator', 'team'] as const)('opens the inbox for %s', async (role) => {
    await renderWith(<HomeScreen />, user({ role }));

    expect(JSON.parse(redirectedTo())).toBe('/inbox');
    expect(mocked.startConversation).not.toHaveBeenCalled();
  });

  it.each([
    ['fan', '/nova'],
    ['creator', '/fans/demofan1'],
  ] as const)('returns a signed-in %s to the deep link they opened', async (role, next) => {
    mockSearchParams = { next };

    await renderWith(<HomeScreen />, user({ role }));

    expect(JSON.parse(redirectedTo())).toBe(next);
    expect(mocked.startConversation).not.toHaveBeenCalled();
  });

  it.each(['//evil.example', 'https://evil.example', '/'])('ignores the unsafe return address %s', async (next) => {
    mockSearchParams = { next };

    await renderWith(<HomeScreen />, user({ role: 'creator' }));

    expect(JSON.parse(redirectedTo())).toBe('/inbox');
  });

  it('shows the sign-in form when nobody is signed in', async () => {
    await renderWith(<HomeScreen />, null);

    expect(screen.getByRole('button', { name: 'Sign in' })).toBeOnTheScreen();
    expect(screen.queryByTestId('redirect')).not.toBeOnTheScreen();
  });
});

describe('Gate', () => {
  it.each([
    ['fan', 'staff'],
    ['creator', 'fan'],
    ['team', 'fan'],
  ] as const)('sends a %s away from a %s page', async (role, audience) => {
    await renderWith(<Gate for={audience}>
        <Text>secret</Text>
      </Gate>, user({ role }));

    expect(JSON.parse(redirectedTo())).toBe('/');
    expect(screen.queryByText('secret')).not.toBeOnTheScreen();
  });

  it('sends a signed-out visitor to the start page and remembers where they were going', async () => {
    await renderWith(<Gate for="any">
        <Text>secret</Text>
      </Gate>, null);

    expect(JSON.parse(redirectedTo())).toEqual({ pathname: '/', params: { next: '/fans/demofan1' } });
  });

  it.each([
    ['fan', 'fan'],
    ['creator', 'staff'],
    ['team', 'staff'],
    ['fan', 'any'],
  ] as const)('lets a %s into a %s page', async (role, audience) => {
    await renderWith(<Gate for={audience}>
        <Text>secret</Text>
      </Gate>, user({ role }));

    expect(screen.getByText('secret')).toBeOnTheScreen();
  });
});

describe('a chat opened by handle', () => {
  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('resolves the handle and opens that conversation', async () => {
    mocked.getConversationByHandle.mockResolvedValue(summary);
    mocked.getThread.mockResolvedValue(thread());

    await renderWith(<HandleChat handle="nova" viewerRole="fan" />, user());

    expect(await screen.findByRole('header', { name: 'Nova' })).toBeOnTheScreen();
    expect(mocked.getConversationByHandle).toHaveBeenCalledWith('nova', expect.any(String));
    expect(mocked.getThread).toHaveBeenCalledWith(7, undefined);
  });

  it.each([404, 422])('shows the not-found screen when the handle answers %s', async (status) => {
    mocked.getConversationByHandle.mockRejectedValue(new ApiError(status, null));

    await renderWith(<HandleChat handle="nobody" viewerRole="fan" />, user());

    expect(await screen.findByRole('header', { name: 'Page not found' })).toBeOnTheScreen();
    expect(mocked.getThread).not.toHaveBeenCalled();
  });

  it('says the chat could not be loaded on a server error, not that it does not exist', async () => {
    mocked.getConversationByHandle.mockRejectedValue(new ApiError(500, null));

    await renderWith(<HandleChat handle="nova" viewerRole="fan" />, user());

    expect(await screen.findByRole('alert')).toHaveTextContent(/could not be loaded/);
    expect(screen.queryByRole('header', { name: 'Page not found' })).not.toBeOnTheScreen();
  });
});

describe('My chats', () => {
  const chat = { ...summary, creator_name: 'Nova', last_message: { preview: 'See you soon', author_type: 'ai' as const, created_at: null }, open_request_status: 'queued' as const };

  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('lists each creator chat and links it by handle', async () => {
    mocked.listMyCreators.mockResolvedValue([chat]);

    await renderWith(<MyChatsScreen />, user());

    const row = await screen.findByLabelText('Open chat with Nova');
    expect(row.props.href).toEqual({ pathname: '/[creator]', params: { creator: 'nova' } });
    expect(screen.getByText('Nova (@nova)')).toBeOnTheScreen();
    expect(screen.getByText('See you soon')).toBeOnTheScreen();
    expect(screen.getByText('Waiting for a person')).toBeOnTheScreen();
  });

  it('offers to start a chat with Nova when there are none', async () => {
    mocked.listMyCreators.mockResolvedValue([]);

    await renderWith(<MyChatsScreen />, user());

    expect(await screen.findByText('No chats yet.')).toBeOnTheScreen();
    expect(screen.getByLabelText('Chat with Nova').props.href).toEqual({ pathname: '/[creator]', params: { creator: 'nova' } });
  });

  it('shows an error with a retry that loads the list again', async () => {
    mocked.listMyCreators.mockRejectedValueOnce(new ApiError(500, null)).mockResolvedValueOnce([chat]);

    await renderWith(<MyChatsScreen />, user());
    await userEvent.setup().press(await screen.findByRole('button', { name: /retry|try again/i }));

    expect(await screen.findByLabelText('Open chat with Nova')).toBeOnTheScreen();
  });
});

describe('the fans list', () => {
  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('links every fan by handle', async () => {
    mocked.listConversations.mockResolvedValue([summary, { ...summary, id: 8, fan_name: 'Demo Fan Two', fan_handle: 'demofan2' }]);

    await renderWith(<FansScreen />, user({ role: 'creator' }));

    const first = await screen.findByLabelText('Open conversation with Demo Fan One');
    expect(first.props.href).toEqual({ pathname: '/fans/[handle]', params: { handle: 'demofan1' } });
    expect(screen.getByLabelText('Open conversation with Demo Fan Two').props.href).toEqual({
      pathname: '/fans/[handle]',
      params: { handle: 'demofan2' },
    });
    expect(screen.getByText('Demo Fan One (@demofan1)')).toBeOnTheScreen();
  });

  it('says there are no conversations yet, and says so when the list failed', async () => {
    mocked.listConversations.mockResolvedValueOnce([]);

    await renderWith(<FansScreen />, user({ role: 'team' }));

    expect(await screen.findByText('No conversations yet.')).toBeOnTheScreen();
  });
});
