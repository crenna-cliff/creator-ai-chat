import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, userEvent, within } from '@testing-library/react-native';
import { StyleSheet } from 'react-native';

import * as api from '@/api/chat';
import { ApiError } from '@/api/client';
import type { ConversationSummary } from '@/api/types';

import { fanColour } from '@/ui/Avatar';

import { FansScreen } from '../FansScreen';

jest.mock('@/api/chat');
jest.mock('expo-router', () => ({ Link: jest.requireActual('@/testing/expoRouterMock').Link }));

const mocked = jest.mocked(api);

function summary(overrides: Partial<ConversationSummary>): ConversationSummary {
  return {
    id: 1,
    fan_name: 'Demo Fan One',
    fan_handle: 'demofan1',
    creator_handle: 'nova',
    reply_mode: 'ai',
    updated_at: null,
    last_message: { preview: 'Is this really Nova?', author_type: 'fan', created_at: new Date().toISOString() },
    open_request_status: null,
    ...overrides,
  };
}

async function renderFans() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity } } });
  await render(
    <QueryClientProvider client={client}>
      <FansScreen />
    </QueryClientProvider>,
  );
}

describe('FansScreen', () => {
  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('colours each fan avatar from the handle, so it is the same every time', async () => {
    mocked.listConversations.mockResolvedValue([summary({}), summary({ id: 2, fan_name: 'Someone Else', fan_handle: 'demofan2' })]);

    await renderFans();

    const avatars = await screen.findAllByTestId('avatar-fan', { includeHiddenElements: true });
    expect(avatars.map((avatar) => StyleSheet.flatten(avatar.props.style).backgroundColor)).toEqual([fanColour('demofan1'), fanColour('demofan2')]);
  });

  it('shows each fan with the last message and a status badge, linked by handle', async () => {
    mocked.listConversations.mockResolvedValue([
      summary({}),
      summary({
        id: 2,
        fan_name: 'Demo Fan Two',
        fan_handle: 'demofan2',
        last_message: { preview: 'Can you say hi to Mia?', author_type: 'ai', created_at: null },
        open_request_status: 'queued',
      }),
    ]);

    await renderFans();

    const first = await screen.findByLabelText('Open conversation with Demo Fan One');
    expect(first.props.href).toEqual({ pathname: '/fans/[handle]', params: { handle: 'demofan1' } });
    expect(within(first).getByText('Demo Fan One (@demofan1)')).toBeOnTheScreen();
    expect(within(first).getByText('Is this really Nova?')).toBeOnTheScreen();
    expect(within(first).getByText('AI replies')).toBeOnTheScreen();

    const second = screen.getByLabelText('Open conversation with Demo Fan Two');
    expect(within(second).getByText('AI: Can you say hi to Mia?')).toBeOnTheScreen();
    expect(within(second).getByText('Needs a reply')).toBeOnTheScreen();
  });

  it('shows human replies and claimed badges', async () => {
    mocked.listConversations.mockResolvedValue([
      summary({ reply_mode: 'human_only' }),
      summary({ id: 2, fan_handle: 'demofan2', fan_name: 'Demo Fan Two', open_request_status: 'claimed' }),
    ]);

    await renderFans();

    expect(await screen.findByText('Human replies')).toBeOnTheScreen();
    expect(screen.getByText('Claimed')).toBeOnTheScreen();
  });

  it('searches by name or handle, with or without the @', async () => {
    const user = userEvent.setup();
    mocked.listConversations.mockResolvedValue([summary({}), summary({ id: 2, fan_name: 'Sam Fan', fan_handle: 'samfan' })]);

    await renderFans();
    await screen.findByLabelText('Open conversation with Demo Fan One');

    await user.type(screen.getByLabelText('Search fans'), '@samf');

    expect(screen.queryByLabelText('Open conversation with Demo Fan One')).not.toBeOnTheScreen();
    expect(screen.getByLabelText('Open conversation with Sam Fan')).toBeOnTheScreen();

    await user.clear(screen.getByLabelText('Search fans'));
    await user.type(screen.getByLabelText('Search fans'), 'nobody');

    expect(await screen.findByText('No fans match your search.')).toBeOnTheScreen();
  });

  it('shows an error state with a retry, and a loading skeleton first', async () => {
    const user = userEvent.setup();
    mocked.listConversations.mockRejectedValueOnce(new ApiError(500, null));
    mocked.listConversations.mockResolvedValue([summary({})]);

    await renderFans();
    expect(await screen.findByRole('alert')).toHaveTextContent('The fans could not be loaded.');

    await user.press(screen.getByRole('button', { name: 'Try again' }));

    expect(await screen.findByLabelText('Open conversation with Demo Fan One')).toBeOnTheScreen();
  });

  it('shows the skeleton while loading', async () => {
    mocked.listConversations.mockReturnValue(new Promise(() => undefined));

    await renderFans();

    expect(screen.getByTestId('skeleton')).toBeOnTheScreen();
  });
});
