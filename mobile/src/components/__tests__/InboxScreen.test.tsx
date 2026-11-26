import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, userEvent, within } from '@testing-library/react-native';
import { StyleSheet } from 'react-native';

import * as api from '@/api/chat';
import { ApiError } from '@/api/client';
import type { InboxItem, User } from '@/api/types';

import { user } from '@/testing/fixtures';
import { fanColour } from '@/ui/Avatar';

import { InboxScreen } from '../InboxScreen';

jest.mock('@/api/chat');
jest.mock('expo-router', () => ({ Link: jest.requireActual('@/testing/expoRouterMock').Link }));

const mocked = jest.mocked(api);

function item(overrides: Partial<InboxItem> = {}): InboxItem {
  return {
    id: 4,
    status: 'queued',
    reason: 'creator_action_required',
    reason_label: 'Needs Nova to do something',
    target_role: 'creator',
    question: 'Could you record a quick hello for her?',
    context: [
      { id: 1, author_type: 'fan', author_label: 'Fan', author_name: 'Demo Fan One', body: "Mia's birthday is Friday" },
      { id: 2, author_type: 'fan', author_label: 'Fan', author_name: 'Demo Fan One', body: 'Could you record a quick hello for her?' },
    ],
    conversation: { id: 7, fan_name: 'Demo Fan One', fan_handle: 'demofan1', reply_mode: 'ai', fan_requested_human_only: false },
    assignee: null,
    mine: false,
    can_claim: true,
    queued_at: '2026-11-24T10:00:00Z',
    claimed_at: null,
    answered_at: null,
    ...overrides,
  };
}

const creator: User = user({ id: 1, name: 'Nova', handle: 'nova', role: 'creator', ai_paused: false });

async function renderInbox(user: User = creator) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { gcTime: Infinity } } });
  await render(
    <QueryClientProvider client={client}>
      <InboxScreen user={user} />
    </QueryClientProvider>,
  );
}

describe('InboxScreen', () => {
  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('shows the reason, the fan question and the context of a pending request', async () => {
    mocked.getInbox.mockResolvedValue([item()]);

    await renderInbox();

    const card = await screen.findByTestId('inbox-item-4');
    expect(within(card).getByText('Needs Nova to do something')).toBeOnTheScreen();
    expect(within(card).getByText('Queued')).toBeOnTheScreen();
    expect(within(card).getByText('Context')).toBeOnTheScreen();
    expect(within(card).getByText(/Mia's birthday is Friday/)).toBeOnTheScreen();
    expect(screen.getByRole('header', { name: 'Nova’s inbox' })).toBeOnTheScreen();
  });

  it('does not repeat the trigger message under the question, and hides an empty Context heading', async () => {
    mocked.getInbox.mockResolvedValue([
      item(),
      item({ id: 5, context: [{ id: 2, author_type: 'fan', author_label: 'Fan', author_name: 'Demo Fan One', body: 'Could you record a quick hello for her?' }] }),
    ]);

    await renderInbox();

    const first = await screen.findByTestId('inbox-item-4');
    expect(within(first).getAllByText('Could you record a quick hello for her?')).toHaveLength(1);
    expect(within(first).getByText(/Mia's birthday is Friday/)).toBeOnTheScreen();
    const second = screen.getByTestId('inbox-item-5');
    expect(within(second).getAllByText('Could you record a quick hello for her?')).toHaveLength(1);
    expect(within(second).queryByText('Context')).not.toBeOnTheScreen();
  });

  it('says All caught up above Answered when nothing is queued or claimed', async () => {
    mocked.getInbox.mockResolvedValue([item({ id: 6, status: 'answered', can_claim: false, answered_at: '2026-11-24T11:00:00Z' })]);

    await renderInbox();

    expect(await screen.findByText('All caught up')).toBeOnTheScreen();
    expect(screen.getByTestId('inbox-section-Answered')).toBeOnTheScreen();
    expect(screen.queryByText('No requests waiting.')).not.toBeOnTheScreen();
  });

  it('does not say All caught up while a request is queued', async () => {
    mocked.getInbox.mockResolvedValue([item(), item({ id: 6, status: 'answered', can_claim: false })]);

    await renderInbox();

    await screen.findByTestId('inbox-item-4');
    expect(screen.queryByText('All caught up')).not.toBeOnTheScreen();
  });

  it('shows the fan avatar in the colour of their handle', async () => {
    mocked.getInbox.mockResolvedValue([item()]);

    await renderInbox();

    const avatar = await screen.findByTestId('avatar-fan', { includeHiddenElements: true });
    expect(StyleSheet.flatten(avatar.props.style).backgroundColor).toBe(fanColour('demofan1'));
  });

  it('claims a request, which is separate from taking over the chat', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockResolvedValue([item()]);
    mocked.claimRequest.mockResolvedValue(item({ status: 'claimed', mine: true, can_claim: false }));

    await renderInbox();
    await user.press(await screen.findByRole('button', { name: 'Claim request' }));

    expect(mocked.claimRequest).toHaveBeenCalledWith(4);
    expect(mocked.takeOverChat).not.toHaveBeenCalled();
  });

  it('lets the assignee ask for detail, answer, and mark answered', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockResolvedValue([item({ status: 'claimed', mine: true, can_claim: false, assignee: { id: 1, name: 'Nova' } })]);
    mocked.replyToRequest.mockResolvedValue({
      id: 9,
      author_type: 'creator',
      author_label: 'Nova',
      author_name: 'Nova',
      body: 'x',
      client_request_id: null,
      created_at: null,
    });
    mocked.answerRequest.mockResolvedValue(item({ status: 'answered' }));

    await renderInbox();
    const input = await screen.findByLabelText('Reply to Demo Fan One');

    await user.type(input, 'What should I say?');
    await user.press(screen.getByRole('button', { name: 'Ask for detail' }));
    expect(mocked.replyToRequest).toHaveBeenCalledWith(4, 'What should I say?', 'detail');
    expect(await screen.findByLabelText('Reply to Demo Fan One')).toHaveDisplayValue('');

    await user.type(screen.getByLabelText('Reply to Demo Fan One'), 'Happy birthday Mia!');
    await user.press(screen.getByRole('button', { name: 'Send answer' }));
    expect(mocked.replyToRequest).toHaveBeenLastCalledWith(4, 'Happy birthday Mia!', 'answer');

    await user.press(screen.getByRole('button', { name: 'Mark answered' }));
    expect(mocked.answerRequest).toHaveBeenCalledWith(4);
  });

  it('does not offer claim or reply controls for a request someone else claimed', async () => {
    mocked.getInbox.mockResolvedValue([
      item({ status: 'claimed', mine: false, can_claim: false, assignee: { id: 5, name: 'Alex' } }),
    ]);

    await renderInbox(user({ id: 2, name: 'Sam', handle: 'sam', role: 'team' }));

    expect(await screen.findByText('Claimed by Alex')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Claim request' })).not.toBeOnTheScreen();
    expect(screen.queryByLabelText('Reply to Demo Fan One')).not.toBeOnTheScreen();
    expect(screen.getByRole('header', { name: 'Team inbox' })).toBeOnTheScreen();
  });

  it('tells the human when the fan asked for human-only replies', async () => {
    mocked.getInbox.mockResolvedValue([
      item({ conversation: { id: 7, fan_name: 'Demo Fan One', fan_handle: 'demofan1', reply_mode: 'human_only', fan_requested_human_only: true } }),
    ]);

    await renderInbox();

    expect(await screen.findByText(/asked for human-only replies/)).toBeOnTheScreen();
  });

  it('shows an empty state and no AI switch, which lives in Settings', async () => {
    mocked.getInbox.mockResolvedValue([]);

    await renderInbox();

    expect(await screen.findByText('No requests waiting.')).toBeOnTheScreen();
    expect(screen.queryByRole('switch')).not.toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Pause AI replies' })).not.toBeOnTheScreen();
  });

  it('links each request to the fan thread by handle', async () => {
    mocked.getInbox.mockResolvedValue([item()]);

    await renderInbox();

    const link = await screen.findByLabelText('Open chat with Demo Fan One');
    expect(link.props.href).toEqual({ pathname: '/fans/[handle]', params: { handle: 'demofan1' } });
  });

  it('says so when another person claimed the request first', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockResolvedValue([item()]);
    mocked.claimRequest.mockRejectedValue(
      new ApiError(409, { title: 'Conflict', status: 409, detail: 'This request has already been claimed.' }),
    );

    await renderInbox();
    await user.press(await screen.findByRole('button', { name: 'Claim request' }));

    const card = screen.getByTestId('inbox-item-4');
    expect(await within(card).findByRole('alert')).toHaveTextContent('This request has already been claimed.');
    expect(within(card).getByRole('button', { name: 'Claim request' })).toBeEnabled();
  });

  it('keeps the typed reply and shows the error when sending it fails', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockResolvedValue([item({ status: 'claimed', mine: true, can_claim: false, assignee: { id: 1, name: 'Nova' } })]);
    mocked.replyToRequest.mockRejectedValue(new ApiError(500, null));

    await renderInbox();
    await user.type(await screen.findByLabelText('Reply to Demo Fan One'), 'Happy birthday Mia!');
    await user.press(screen.getByRole('button', { name: 'Send answer' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Request failed with status 500');
    expect(screen.getByLabelText('Reply to Demo Fan One')).toHaveDisplayValue('Happy birthday Mia!');
  });

  it('says the inbox could not be loaded, without claiming it is empty', async () => {
    mocked.getInbox.mockRejectedValue(new ApiError(500, null));

    await renderInbox();

    expect(await screen.findByRole('alert')).toHaveTextContent('The inbox could not be loaded.');
    expect(screen.queryByText('No requests waiting.')).not.toBeOnTheScreen();
  });

  it('groups requests into sections: queued, claimed by me, claimed by others and answered', async () => {
    mocked.getInbox.mockResolvedValue([
      item({ id: 1 }),
      item({ id: 2, status: 'claimed', mine: true, can_claim: false, assignee: { id: 1, name: 'Nova' } }),
      item({ id: 3, status: 'claimed', mine: false, can_claim: false, assignee: { id: 5, name: 'Alex' } }),
      item({ id: 4, status: 'answered', can_claim: false, answered_at: '2026-11-24T11:00:00Z' }),
    ]);

    await renderInbox();

    expect(await screen.findByRole('header', { name: 'Queued (1)' })).toBeOnTheScreen();
    expect(screen.getByRole('header', { name: 'Claimed by me (1)' })).toBeOnTheScreen();
    expect(screen.getByRole('header', { name: 'Claimed by others (1)' })).toBeOnTheScreen();
    expect(screen.getByRole('header', { name: 'Answered (1)' })).toBeOnTheScreen();
    expect(within(screen.getByTestId('inbox-section-Claimed by me')).getByTestId('inbox-item-2')).toBeOnTheScreen();
    expect(within(screen.getByTestId('inbox-section-Answered')).getByTestId('inbox-item-4')).toBeOnTheScreen();
  });

  it('shows how long ago the request was queued', async () => {
    mocked.getInbox.mockResolvedValue([item({ queued_at: new Date(Date.now() - 5 * 60_000).toISOString() })]);

    await renderInbox();

    expect(await screen.findByText(/5 min ago/)).toBeOnTheScreen();
  });

  it('confirms an action with a toast', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockResolvedValue([item()]);
    mocked.claimRequest.mockResolvedValue(item({ status: 'claimed', mine: true, can_claim: false }));

    await renderInbox();
    await user.press(await screen.findByRole('button', { name: 'Claim request' }));

    expect(await screen.findByTestId('toast')).toHaveTextContent('Request claimed');
    expect(screen.getByTestId('toast-region').props['aria-live']).toBe('polite');
  });

  it('shows an error toast as well as the inline error when an action fails', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockResolvedValue([item()]);
    mocked.claimRequest.mockRejectedValue(new ApiError(409, { title: 'Conflict', status: 409, detail: 'This request has already been claimed.' }));

    await renderInbox();
    await user.press(await screen.findByRole('button', { name: 'Claim request' }));

    expect(await screen.findByTestId('toast')).toHaveTextContent('That did not work.');
  });

  it('offers a retry on the load error', async () => {
    const user = userEvent.setup();
    mocked.getInbox.mockRejectedValueOnce(new ApiError(500, null));
    mocked.getInbox.mockResolvedValue([item()]);

    await renderInbox();
    await user.press(await screen.findByRole('button', { name: 'Try again' }));

    expect(await screen.findByTestId('inbox-item-4')).toBeOnTheScreen();
  });

  it('shows a loading skeleton first', async () => {
    mocked.getInbox.mockReturnValue(new Promise(() => undefined));

    await renderInbox();

    expect(screen.getByTestId('skeleton')).toBeOnTheScreen();
  });
});
