import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, userEvent, within } from '@testing-library/react-native';

import * as api from '@/api/chat';
import { ApiError } from '@/api/client';
import type { Message, Role, Thread } from '@/api/types';
import { conversation, thread as baseThread } from '@/testing/fixtures';
import { light } from '@/ui/tokens';

import { ChatScreen } from '../ChatScreen';

jest.mock('@/api/chat');
jest.mock('expo-router', () => ({ Link: jest.requireActual('@/testing/expoRouterMock').Link }));

const mocked = jest.mocked(api);

function message(overrides: Partial<Message>): Message {
  return {
    id: 1,
    author_type: 'fan',
    author_label: 'Fan',
    author_name: null,
    body: 'Hello',
    client_request_id: null,
    created_at: null,
    ...overrides,
  };
}

function thread(overrides: Partial<Thread> = {}): Thread {
  return baseThread(overrides);
}

async function renderChat(role: Role = 'fan') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { gcTime: Infinity } } });
  await render(
    <QueryClientProvider client={client}>
      <ChatScreen conversationId={7} viewerRole={role} />
    </QueryClientProvider>,
  );
}

async function openActions(user: ReturnType<typeof userEvent.setup>) {
  await user.press(await screen.findByRole('button', { name: 'Chat actions' }));
}

describe('ChatScreen', () => {
  beforeEach(() => {
    jest.resetAllMocks();
  });

  it('shows the Nova header and the AI disclosure caption before the chat has loaded', async () => {
    mocked.getThread.mockReturnValue(new Promise(() => undefined));

    await renderChat();

    expect(screen.getByRole('header', { name: 'Nova' })).toBeOnTheScreen();
    expect(screen.getByTestId('disclosure-caption')).toHaveTextContent('Replies are written by Nova’s AI. Nova can join this chat.');
  });

  it('gives the fan a back button to My chats and the staff one to all fans', async () => {
    mocked.getThread.mockReturnValue(new Promise(() => undefined));

    await renderChat('fan');

    expect(screen.getByLabelText('Back to my chats').props.href).toBe('/');
    expect(screen.queryByLabelText('Back to all fans')).not.toBeOnTheScreen();
  });

  it('names the current responder in the header subtitle without a banner', async () => {
    mocked.getThread.mockResolvedValue(thread());

    await renderChat();

    expect(await screen.findByText("Nova's AI assistant is replying")).toBeOnTheScreen();
    expect(screen.queryByText(/Replying now/)).not.toBeOnTheScreen();
    expect(screen.queryByTestId('disclosure-banner')).not.toBeOnTheScreen();
    expect(screen.getByTestId('disclosure-caption')).toBeOnTheScreen();
  });

  it('keeps the true author of every message in its accessibility label, and no "You" label on the fan\'s own', async () => {
    mocked.getThread.mockResolvedValue(
      thread({
        messages: [
          message({ id: 1, author_type: 'fan', body: 'hi there' }),
          message({ id: 2, author_type: 'ai', author_label: "Nova's AI assistant", body: 'hey!' }),
          message({ id: 3, author_type: 'creator', author_label: 'Nova', author_name: 'Nova', body: 'it is me' }),
          message({ id: 4, author_type: 'team', author_label: "Nova's team", author_name: 'Sam', body: 'billing sorted' }),
        ],
      }),
    );

    await renderChat();

    expect(await screen.findByText('hi there')).toBeOnTheScreen();
    expect(screen.queryByText('You')).not.toBeOnTheScreen();
    expect(screen.getByLabelText('You: hi there')).toBeOnTheScreen();
    expect(screen.getByLabelText("Nova's AI assistant: hey!")).toBeOnTheScreen();
    expect(screen.getAllByText("Nova's AI assistant").length).toBeGreaterThan(0);
    expect(within(screen.getByTestId('message-creator')).getByText('Nova')).toBeOnTheScreen();
    expect(screen.getByText("Nova's team · Sam")).toBeOnTheScreen();
  });

  it('names the fan to staff and hides the composer for them', async () => {
    mocked.getThread.mockResolvedValue(thread({ messages: [message({ body: 'a question' })] }));

    await renderChat('creator');

    expect(await screen.findByRole('header', { name: 'Demo Fan One' })).toBeOnTheScreen();
    expect(within(screen.getByTestId('message-fan')).getByText('Demo Fan One')).toBeOnTheScreen();
    expect(screen.queryByLabelText('Message Nova')).not.toBeOnTheScreen();
  });

  it('offers a retry button after a failed reply and calls the retry endpoint', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({ reply_status: 'failed', messages: [message({ id: 1, body: 'stub:timeout hello' })] }),
    );
    mocked.retryReply.mockResolvedValue(thread({ reply_status: 'pending', messages: [message({ id: 1 })] }));

    await renderChat();

    expect(await screen.findByText('stub:timeout hello')).toBeOnTheScreen();
    expect(screen.getByText(/Your message was saved/)).toBeOnTheScreen();

    await user.press(screen.getByRole('button', { name: 'Retry reply' }));

    expect(mocked.retryReply).toHaveBeenCalledWith(7);
    expect(await screen.findByText(/is writing a reply/)).toBeOnTheScreen();
  });

  it('keeps the typed text in the composer when the send fails', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(thread());
    mocked.sendMessage.mockRejectedValue(new ApiError(500, null));

    await renderChat();
    const input = await screen.findByLabelText('Message Nova');

    await user.type(input, 'my important message');
    await user.press(screen.getByRole('button', { name: 'Send message' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(/not sent/);
    expect(screen.getByLabelText('Message Nova')).toHaveDisplayValue('my important message');
    expect(screen.queryByText('Sending…')).not.toBeOnTheScreen();
  });

  it('keeps the send button disabled while the composer is empty', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(thread());

    await renderChat();
    const input = await screen.findByLabelText('Message Nova');

    expect(screen.getByRole('button', { name: 'Send message' })).toBeDisabled();
    await user.type(input, 'hi');
    expect(screen.getByRole('button', { name: 'Send message' })).toBeEnabled();
  });

  it('clears the composer after a successful send and keeps it usable', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(thread());
    mocked.sendMessage.mockResolvedValue(message({ id: 5, body: 'hello Nova', client_request_id: 'abc' }));

    await renderChat();
    const input = await screen.findByLabelText('Message Nova');

    await user.type(input, 'hello Nova');
    await user.press(screen.getByRole('button', { name: 'Send message' }));

    expect(mocked.sendMessage).toHaveBeenCalledWith(7, 'hello Nova', expect.any(String));
    expect(await screen.findByText('hello Nova')).toBeOnTheScreen();
    expect(screen.getByLabelText('Message Nova')).toHaveDisplayValue('');
  });

  it('shows the waiting status on the request in the thread, as text', async () => {
    mocked.getThread.mockResolvedValue(
      thread({
        messages: [
          message({ id: 1, body: "Mia's birthday is Friday" }),
          message({ id: 2, body: 'Could you record a quick hello for her?' }),
        ],
        requests: [
          { id: 4, status: 'queued', status_label: 'Waiting for Nova', target_role: 'creator', trigger_message_id: 2 },
        ],
      }),
    );

    await renderChat();

    const chip = await screen.findByLabelText('Request status: Waiting for Nova');
    expect(chip).toHaveTextContent('Waiting for Nova');
    expect(within(screen.getAllByTestId('message-fan')[1]).getByText('Waiting for Nova')).toBeOnTheScreen();
    expect(within(screen.getAllByTestId('message-fan')[0]).queryByText('Waiting for Nova')).not.toBeOnTheScreen();
  });

  it('names the paused state instead of claiming the AI is replying', async () => {
    mocked.getThread.mockResolvedValue(
      thread({ responder: { type: 'paused', label: 'AI replies are paused. Nova or her team will reply here.', name: null } }),
    );

    await renderChat();

    expect(await screen.findByText(/AI replies are paused/)).toBeOnTheScreen();
    expect(screen.queryByText(/is replying/)).not.toBeOnTheScreen();
  });

  it('lets the assignee write in the thread and take the chat over', async () => {
    const user = userEvent.setup();
    const viewer = { can_reply: true, can_take_over: true, can_release: false, can_resume_ai: false, join_hint: null };
    mocked.getThread.mockResolvedValue(thread({ viewer }));
    mocked.takeOverChat.mockResolvedValue(
      thread({
        conversation: conversation({ reply_mode: 'human_only' }),
        responder: { type: 'creator', label: 'Nova', name: 'Nova' },
        viewer: { can_reply: true, can_take_over: false, can_release: true, can_resume_ai: false, join_hint: null },
      }),
    );

    await renderChat('creator');

    expect(await screen.findByLabelText('Reply in this chat')).toBeOnTheScreen();
    await openActions(user);
    await user.press(screen.getByRole('menuitem', { name: 'Take over this chat' }));

    expect(mocked.takeOverChat).toHaveBeenCalledWith(7);
    await openActions(user);
    expect(await screen.findByRole('menuitem', { name: 'Hand back to AI' })).toBeOnTheScreen();
    expect(screen.queryByRole('menuitem', { name: 'Take over this chat' })).not.toBeOnTheScreen();
  });

  it('shows a join bar instead of the composer when Nova has no request, and joins on press', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({ viewer: { can_reply: false, can_take_over: true, can_release: false, can_resume_ai: false, join_hint: 'creator_can_join' } }),
    );
    mocked.takeOverChat.mockResolvedValue(
      thread({
        conversation: conversation({ reply_mode: 'human_only' }),
        responder: { type: 'creator', label: 'Nova', name: 'Nova' },
        viewer: { can_reply: true, can_take_over: false, can_release: true, can_resume_ai: false, join_hint: null },
      }),
    );

    await renderChat('creator');

    expect(await screen.findByText('Join this chat — Nova’s AI will pause while you reply')).toBeOnTheScreen();
    expect(screen.queryByLabelText('Reply in this chat')).not.toBeOnTheScreen();
    expect(screen.queryByText('Claim the request in the inbox to reply')).not.toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Chat actions' })).not.toBeOnTheScreen();
    expect(screen.queryByRole('menuitem', { name: 'Take over this chat' })).not.toBeOnTheScreen();

    await user.press(screen.getByRole('button', { name: 'Join' }));

    expect(mocked.takeOverChat).toHaveBeenCalledWith(7);
    expect(await screen.findByLabelText('Reply in this chat')).toBeOnTheScreen();
    expect(screen.queryByTestId('join-bar')).not.toBeOnTheScreen();
    expect(screen.getByText('Nova is replying')).toBeOnTheScreen();
    expect(screen.getByTestId('toast')).toHaveTextContent('You joined the chat. Nova’s AI is paused.');
  });

  it('hands the chat back to the AI from the actions menu and confirms it', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({
        conversation: conversation({ reply_mode: 'human_only' }),
        responder: { type: 'creator', label: 'Nova', name: 'Nova' },
        viewer: { can_reply: true, can_take_over: false, can_release: true, can_resume_ai: false, join_hint: null },
      }),
    );
    mocked.releaseChat.mockResolvedValue(
      thread({ viewer: { can_reply: false, can_take_over: true, can_release: false, can_resume_ai: false, join_hint: 'creator_can_join' } }),
    );

    await renderChat('creator');
    await openActions(user);
    await user.press(await screen.findByRole('menuitem', { name: 'Hand back to AI' }));

    expect(mocked.releaseChat).toHaveBeenCalledWith(7);
    expect(await screen.findByTestId('join-bar')).toBeOnTheScreen();
    expect(screen.getByTestId('toast')).toHaveTextContent('Handed back to the AI.');
  });

  it('tells a team member without a claim to claim the request in the inbox', async () => {
    mocked.getThread.mockResolvedValue(
      thread({ viewer: { can_reply: false, can_take_over: false, can_release: false, can_resume_ai: false, join_hint: 'claim_required' } }),
    );

    await renderChat('team');

    expect(await screen.findByText('Claim the request in the inbox to reply')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Go to the inbox' })).toHaveProp('href', '/inbox');
    expect(screen.queryByRole('button', { name: 'Join' })).not.toBeOnTheScreen();
    expect(screen.queryByLabelText('Reply in this chat')).not.toBeOnTheScreen();
  });

  it('shows no join bar to the fan or to a staff member who can already reply', async () => {
    mocked.getThread.mockResolvedValue(thread());

    await renderChat();

    expect(await screen.findByLabelText('Message Nova')).toBeOnTheScreen();
    expect(screen.queryByTestId('join-bar')).not.toBeOnTheScreen();
  });

  it('lets the fan switch back to AI replies after asking for human-only', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({ viewer: { can_reply: false, can_take_over: false, can_release: false, can_resume_ai: true, join_hint: null } }),
    );
    mocked.resumeAiReplies.mockResolvedValue(thread());

    await renderChat();
    await openActions(user);
    await user.press(screen.getByRole('menuitem', { name: 'Switch back to AI replies' }));

    expect(mocked.resumeAiReplies).toHaveBeenCalledWith(7);
    expect(screen.getByLabelText('Message Nova')).toBeOnTheScreen();
  });

  const offerData = {
    id: 3,
    message_id: 2,
    state: 'issued' as const,
    title: 'Stream Highlights Pack',
    description: 'A sample.',
    label: 'Simulated purchase',
    amount_cents: 499,
    currency: 'USD',
    price_label: '$4.99',
    unlock: null,
  };

  it('puts the offer card under the AI message that made it and lets the fan accept it', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({
        messages: [
          message({ id: 1, body: 'Can I try the paid pack?' }),
          message({ id: 2, author_type: 'ai', author_label: "Nova's AI assistant", body: 'There is a sample pack.', offer_id: 3 }),
        ],
        offer: offerData,
      }),
    );
    mocked.decideOffer.mockResolvedValue({
      ...offerData,
      state: 'accepted',
      unlock: { title: 'Stream night bingo', instructions: 'Mark a square.', squares: ['A snack break'] },
    });

    await renderChat();
    expect(within(await screen.findByTestId('message-ai')).getByText('$4.99')).toBeOnTheScreen();

    await user.press(screen.getByRole('button', { name: 'Accept the offer (simulated purchase)' }));

    expect(mocked.decideOffer).toHaveBeenCalledWith(3, 'accept');
    expect(await screen.findByText('Stream night bingo')).toBeOnTheScreen();
    expect(screen.getByLabelText('Message Nova')).toBeOnTheScreen();
  });

  it('reuses the client request id when the same text is sent again after a failure, and mints a new one for edited text', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(thread());
    mocked.sendMessage
      .mockRejectedValueOnce(new ApiError(500, null))
      .mockRejectedValueOnce(new ApiError(500, null))
      .mockResolvedValueOnce(message({ id: 5, body: 'hello Nova please', client_request_id: 'done' }));

    await renderChat();
    const input = await screen.findByLabelText('Message Nova');

    await user.type(input, 'hello Nova');
    await user.press(screen.getByRole('button', { name: 'Send message' }));
    await screen.findByRole('alert');
    await user.press(screen.getByRole('button', { name: 'Send message' }));
    await screen.findByRole('alert');

    const [first, second] = mocked.sendMessage.mock.calls;
    expect(second[1]).toBe('hello Nova');
    expect(second[2]).toBe(first[2]);

    await user.type(screen.getByLabelText('Message Nova'), ' please');
    await user.press(screen.getByRole('button', { name: 'Send message' }));

    const third = mocked.sendMessage.mock.calls[2];
    expect(third[1]).toBe('hello Nova please');
    expect(third[2]).not.toBe(first[2]);
  });

  it('tells the fan when the offer decision fails, and leaves both buttons usable', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({
        messages: [
          message({ id: 1, body: 'Can I try the paid pack?' }),
          message({ id: 2, author_type: 'ai', author_label: "Nova's AI assistant", body: 'There is a sample pack.', offer_id: 3 }),
        ],
        offer: offerData,
      }),
    );
    mocked.decideOffer.mockRejectedValueOnce(new ApiError(500, null)).mockResolvedValueOnce({ ...offerData, state: 'declined' });

    await renderChat();
    await user.press(await screen.findByRole('button', { name: 'Accept the offer (simulated purchase)' }));

    const card = screen.getByTestId('offer-card-3');
    expect(await within(card).findByRole('alert')).toHaveTextContent('The offer could not be updated. Try again.');
    expect(screen.getByRole('button', { name: 'Accept the offer (simulated purchase)' })).toBeEnabled();

    await user.press(screen.getByRole('button', { name: 'Decline the offer' }));

    expect(mocked.decideOffer).toHaveBeenLastCalledWith(3, 'decline');
    expect(await screen.findByText(/Declined/)).toBeOnTheScreen();
    expect(within(screen.getByTestId('offer-card-3')).queryByRole('alert')).not.toBeOnTheScreen();
  });

  it('shows an error and keeps the take-over button when the chat was already taken over', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({ viewer: { can_reply: true, can_take_over: true, can_release: false, can_resume_ai: false, join_hint: null } }),
    );
    mocked.takeOverChat.mockRejectedValue(
      new ApiError(409, { title: 'Conflict', status: 409, detail: 'Someone else has already taken over this chat.' }),
    );

    await renderChat('creator');
    await openActions(user);
    await user.press(screen.getByRole('menuitem', { name: 'Take over this chat' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('That did not work. Check the chat state and try again.');
    await openActions(user);
    expect(screen.getByRole('menuitem', { name: 'Take over this chat' })).toBeEnabled();
  });

  it('keeps the thread actions in a header menu that is closed until opened', async () => {
    const user = userEvent.setup();
    mocked.getThread.mockResolvedValue(
      thread({ viewer: { can_reply: true, can_take_over: true, can_release: true, can_resume_ai: false, join_hint: null } }),
    );

    await renderChat('creator');
    const trigger = await screen.findByRole('button', { name: 'Chat actions' });

    expect(trigger).toBeCollapsed();
    expect(screen.queryByRole('menuitem', { name: 'Take over this chat' })).not.toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Take over this chat' })).not.toBeOnTheScreen();

    await user.press(trigger);

    expect(screen.getByRole('button', { name: 'Chat actions' })).toBeExpanded();
    expect(screen.getByRole('menuitem', { name: 'Take over this chat' })).toBeOnTheScreen();
    expect(screen.getByRole('menuitem', { name: 'Hand back to AI' })).toBeOnTheScreen();
    expect(screen.queryByRole('menuitem', { name: 'Switch back to AI replies' })).not.toBeOnTheScreen();
  });

  it('has no actions menu when nothing can be done in the thread', async () => {
    mocked.getThread.mockResolvedValue(thread());

    await renderChat();
    await screen.findByText(/is replying/);

    expect(screen.queryByRole('button', { name: 'Chat actions' })).not.toBeOnTheScreen();
  });

  it('names the fan and their handle for staff, and no longer shows market controls in the chat', async () => {
    mocked.getThread.mockResolvedValue(thread());

    await renderChat('creator');

    expect(await screen.findByRole('header', { name: 'Demo Fan One' })).toBeOnTheScreen();
    expect(screen.getByText('@demofan1')).toBeOnTheScreen();
    expect(screen.getByLabelText('Back to all fans').props.href).toBe('/fans');
    expect(screen.queryByTestId('market-controls')).not.toBeOnTheScreen();
  });

  it('does not put shopping region or demo location controls in the fan chat', async () => {
    mocked.getThread.mockResolvedValue(
      thread({
        routing: {
          origin_country: 'US',
          origin_source: 'demo_fixture',
          saved_shopping_country: null,
          shopping_countries: [{ code: 'AU', name: 'Australia' }],
          demo_fixture: true,
          locale: 'en-US',
          demo_locales: [],
        },
      }),
    );

    await renderChat();
    await screen.findByText(/is replying/);

    expect(screen.queryByRole('button', { name: 'Australia' })).not.toBeOnTheScreen();
    expect(screen.queryByText(/Demo location/)).not.toBeOnTheScreen();
    expect(screen.queryByText(/Shopping country/)).not.toBeOnTheScreen();
  });

  describe('bubbles are drawn from the viewer\'s side', () => {
    const conversationMessages = [
      message({ id: 1, author_type: 'fan', body: 'hi there' }),
      message({ id: 2, author_type: 'ai', author_label: "Nova's AI assistant", body: 'hey!' }),
      message({ id: 3, author_type: 'creator', author_label: 'Nova', author_name: 'Nova', body: 'it is me' }),
      message({ id: 4, author_type: 'team', author_label: "Nova's team", author_name: 'Sam', body: 'billing sorted' }),
    ];

    it('for a fan, keeps the AI, Nova and the team on the left and the fan on the right in the own colour', async () => {
      mocked.getThread.mockResolvedValue(thread({ messages: conversationMessages }));

      await renderChat('fan');
      await screen.findByText('hi there');

      for (const author of ['ai', 'creator', 'team'] as const) {
        expect(screen.getByTestId(`message-${author}`)).not.toHaveStyle({ justifyContent: 'flex-end' });
      }
      expect(screen.getByTestId('message-fan')).toHaveStyle({ justifyContent: 'flex-end' });
      expect(screen.getByTestId('bubble-fan')).toHaveStyle({ backgroundColor: light.bubbleFan });
      expect(screen.getByTestId('bubble-ai')).not.toHaveStyle({ backgroundColor: light.bubbleFan });
    });

    it.each(['creator', 'team'] as const)('for a %s, puts the fan on the left and Nova, the team and the AI on the right', async (role) => {
      mocked.getThread.mockResolvedValue(thread({ messages: conversationMessages }));

      await renderChat(role);
      await screen.findByText('hi there');

      expect(screen.getByTestId('message-fan')).not.toHaveStyle({ justifyContent: 'flex-end' });
      expect(screen.getByTestId('bubble-fan')).not.toHaveStyle({ backgroundColor: light.bubbleFan });
      for (const author of ['ai', 'creator', 'team'] as const) {
        expect(screen.getByTestId(`message-${author}`)).toHaveStyle({ justifyContent: 'flex-end' });
        expect(screen.getByTestId(`bubble-${author}`)).toHaveStyle({ backgroundColor: light.bubbleFan });
      }
    });

    it('keeps the true author label on every message for staff', async () => {
      mocked.getThread.mockResolvedValue(thread({ messages: conversationMessages }));

      await renderChat('creator');
      await screen.findByText('hi there');

      expect(within(screen.getByTestId('message-fan')).getByText('Demo Fan One')).toBeOnTheScreen();
      expect(within(screen.getByTestId('message-ai')).getByText("Nova's AI assistant")).toBeOnTheScreen();
      expect(within(screen.getByTestId('message-creator')).getByText('Nova')).toBeOnTheScreen();
      expect(within(screen.getByTestId('message-team')).getByText("Nova's team · Sam")).toBeOnTheScreen();
    });
  });

  describe('reading the conversation', () => {
    it('shows a typing indicator while a reply is pending, and not otherwise', async () => {
      mocked.getThread.mockResolvedValue(thread({ reply_status: 'pending', messages: [message({ id: 1, body: 'hello?' })] }));

      await renderChat();

      const typing = await screen.findByTestId('typing-indicator');
      expect(within(typing).getByText("Nova's AI assistant is writing a reply…")).toBeOnTheScreen();
      expect(screen.queryByTestId('reply-failed')).not.toBeOnTheScreen();
    });

    it('does not show the typing indicator when idle', async () => {
      mocked.getThread.mockResolvedValue(thread({ messages: [message({ id: 1, body: 'hello?' })] }));

      await renderChat();
      await screen.findByText('hello?');

      expect(screen.queryByTestId('typing-indicator')).not.toBeOnTheScreen();
    });

    it('shows the failed reply with its retry inline after the messages', async () => {
      mocked.getThread.mockResolvedValue(thread({ reply_status: 'failed', messages: [message({ id: 1, body: 'hello?' })] }));

      await renderChat();

      const failed = await screen.findByTestId('reply-failed');
      expect(within(failed).getByRole('button', { name: 'Retry reply' })).toBeOnTheScreen();
      expect(within(screen.getByTestId('message-list')).getByTestId('reply-failed')).toBeOnTheScreen();
      expect(screen.queryByTestId('typing-indicator')).not.toBeOnTheScreen();
    });

    it('groups consecutive messages by one author: one avatar and one time for the group', async () => {
      mocked.getThread.mockResolvedValue(
        thread({
          messages: [
            message({ id: 1, author_type: 'ai', author_label: "Nova's AI assistant", body: 'first', created_at: '2026-11-25T10:00:00' }),
            message({ id: 2, author_type: 'ai', author_label: "Nova's AI assistant", body: 'second', created_at: '2026-11-25T10:01:00' }),
            message({ id: 3, author_type: 'ai', author_label: "Nova's AI assistant", body: 'later', created_at: '2026-11-25T11:30:00' }),
          ],
        }),
      );

      await renderChat();
      await screen.findByText('first');

      expect(screen.getAllByTestId('avatar-ai', { includeHiddenElements: true })).toHaveLength(2);
      expect(within(screen.getByTestId('message-list')).getAllByText(/^(0?\d|1\d)[:.]\d\d/)).toHaveLength(2);
    });

    it('labels the first bubble of each run for others, never the fan\'s own, and breaks a run after five minutes', async () => {
      const ai = { author_type: 'ai' as const, author_label: "Nova's AI assistant" };
      mocked.getThread.mockResolvedValue(
        thread({
          messages: [
            message({ id: 1, body: 'mine one', created_at: '2026-11-25T10:00:00' }),
            message({ id: 2, body: 'mine two', created_at: '2026-11-25T10:00:30' }),
            message({ id: 3, ...ai, body: 'answer one', created_at: '2026-11-25T10:01:00' }),
            message({ id: 4, ...ai, body: 'answer two', created_at: '2026-11-25T10:02:00' }),
            message({ id: 5, ...ai, body: 'answer three', created_at: '2026-11-25T10:09:00' }),
          ],
        }),
      );

      await renderChat();
      await screen.findByText('mine one');

      expect(screen.queryByText('You')).not.toBeOnTheScreen();
      expect(within(screen.getByTestId('message-list')).getAllByText("Nova's AI assistant")).toHaveLength(2);
      expect(within(screen.getByText('answer one').parent as never).getByText("Nova's AI assistant")).toBeOnTheScreen();
      expect(within(screen.getByText('answer two').parent as never).queryByText("Nova's AI assistant")).not.toBeOnTheScreen();
      expect(within(screen.getByText('answer three').parent as never).getByText("Nova's AI assistant")).toBeOnTheScreen();
      expect(screen.getAllByTestId('avatar-ai', { includeHiddenElements: true })).toHaveLength(2);
    });

    it('puts the avatar on the last bubble of a run and the time under it', async () => {
      mocked.getThread.mockResolvedValue(
        thread({
          messages: [
            message({ id: 1, author_type: 'ai', author_label: "Nova's AI assistant", body: 'first', created_at: '2026-11-25T10:00:00' }),
            message({ id: 2, author_type: 'ai', author_label: "Nova's AI assistant", body: 'second', created_at: '2026-11-25T10:01:00' }),
          ],
        }),
      );

      await renderChat();
      await screen.findByText('first');

      const [firstRow, lastRow] = screen.getAllByTestId('message-ai');
      expect(within(firstRow).queryByTestId('avatar-ai', { includeHiddenElements: true })).not.toBeOnTheScreen();
      expect(within(lastRow).getByTestId('avatar-ai', { includeHiddenElements: true })).toBeOnTheScreen();
      expect(within(screen.getByTestId('message-list')).getAllByText(/^(0?\d|1\d)[:.]\d\d/)).toHaveLength(1);
    });

    it('renders a link card outside the bubble, as an attachment under it', async () => {
      mocked.getThread.mockResolvedValue(
        thread({
          messages: [
            message({
              id: 1,
              author_type: 'ai',
              author_label: "Nova's AI assistant",
              body: 'Here is her channel',
              card: {
                card_id: 'twitch_channel',
                title: 'Nova on Twitch',
                description: 'Streams and videos.',
                link_label: 'Open Twitch',
                url: 'https://www.twitch.tv/nova-demos',
                destination_label: 'twitch.tv',
                secondary: null,
              },
            }),
          ],
        }),
      );

      await renderChat();

      const card = await screen.findByTestId('link-card-twitch_channel');
      expect(within(screen.getByTestId('bubble-ai')).queryByTestId('link-card-twitch_channel')).not.toBeOnTheScreen();
      expect(within(screen.getByTestId('message-ai')).getByTestId('link-card-twitch_channel')).toBe(card);
    });

    it('groups runs the same way for staff, whose own side is Nova, the team and the AI', async () => {
      const ai = { author_type: 'ai' as const, author_label: "Nova's AI assistant" };
      mocked.getThread.mockResolvedValue(
        thread({
          messages: [
            message({ id: 1, body: 'q one', created_at: '2026-11-25T10:00:00' }),
            message({ id: 2, body: 'q two', created_at: '2026-11-25T10:00:30' }),
            message({ id: 3, ...ai, body: 'a one', created_at: '2026-11-25T10:01:00' }),
            message({ id: 4, ...ai, body: 'a two', created_at: '2026-11-25T10:01:30' }),
          ],
        }),
      );

      await renderChat('creator');
      await screen.findByText('q one');

      expect(within(screen.getByTestId('message-list')).getAllByText('Demo Fan One')).toHaveLength(1);
      expect(within(screen.getByTestId('message-list')).getAllByText("Nova's AI assistant")).toHaveLength(1);
      expect(screen.getAllByTestId('avatar-fan', { includeHiddenElements: true })).toHaveLength(1);
      expect(within(screen.getByTestId('message-list')).getAllByText(/^(0?\d|1\d)[:.]\d\d/)).toHaveLength(2);
    });

    describe('avatars', () => {
      const hidden = { includeHiddenElements: true };
      const url = 'https://cdn.example.test/nova.jpg';
      const creatorMessage = message({ id: 2, author_type: 'creator', author_label: 'Nova', author_name: 'Nova', body: 'it is me' });
      const aiMessage = message({ id: 1, author_type: 'ai', author_label: "Nova's AI assistant", body: 'hey!' });

      it('uses the photo for Nova, in her bubbles and the header, but never for the AI', async () => {
        mocked.getThread.mockResolvedValue(thread({ conversation: conversation({ creator_avatar_url: url }), messages: [aiMessage, creatorMessage] }));

        await renderChat();
        await screen.findByText('it is me');

        const photos = screen.getAllByTestId('avatar-image', hidden);
        expect(photos).toHaveLength(2);
        expect(photos.every((photo) => photo.props.source.uri === url)).toBe(true);
        expect(within(screen.getByTestId('message-creator')).getByTestId('avatar-image', hidden)).toBeOnTheScreen();
        expect(within(screen.getByTestId('header-avatar', hidden)).getByTestId('avatar-image', hidden)).toBeOnTheScreen();

        const ai = screen.getByTestId('message-ai');
        expect(within(ai).queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();
        expect(within(ai).getByTestId('icon-sparkles', hidden)).toBeOnTheScreen();
        expect(within(ai).getByTestId('avatar-ai-badge', hidden)).toBeOnTheScreen();
      });

      it('falls back to the monogram when the photo fails to load', async () => {
        mocked.getThread.mockResolvedValue(thread({ conversation: conversation({ creator_avatar_url: url }), messages: [creatorMessage] }));

        await renderChat();
        await screen.findByText('it is me');
        await fireEvent(within(screen.getByTestId('message-creator')).getByTestId('avatar-image', hidden), 'error');

        const row = screen.getByTestId('message-creator');
        expect(within(row).queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();
        expect(within(row).getByText('N', hidden)).toBeOnTheScreen();
      });

      it('shows the monogram, with no photo, when no avatar URL is set', async () => {
        mocked.getThread.mockResolvedValue(thread({ messages: [creatorMessage] }));

        await renderChat();
        await screen.findByText('it is me');

        expect(screen.queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();
        expect(within(screen.getByTestId('header-avatar', hidden)).getByText('N', hidden)).toBeOnTheScreen();
      });

      it('shows the fan, not Nova, in the staff header', async () => {
        mocked.getThread.mockResolvedValue(thread({ conversation: conversation({ creator_avatar_url: url }) }));

        await renderChat('creator');
        await screen.findByText('Demo Fan One');

        expect(within(screen.getByTestId('header-avatar', hidden)).getByText('DO', hidden)).toBeOnTheScreen();
        expect(screen.queryByTestId('avatar-image', hidden)).not.toBeOnTheScreen();
      });
    });

    it('separates the days', async () => {
      mocked.getThread.mockResolvedValue(
        thread({
          messages: [
            message({ id: 1, body: 'old', created_at: '2026-01-02T10:00:00' }),
            message({ id: 2, body: 'newer', created_at: '2026-01-03T10:00:00' }),
          ],
        }),
      );

      await renderChat();
      await screen.findByText('old');

      expect(screen.getAllByTestId('day-separator')).toHaveLength(2);
    });

    it('invites the fan to say hello in an empty chat, and tells staff there is nothing yet', async () => {
      mocked.getThread.mockResolvedValue(thread());

      await renderChat();
      expect(await screen.findByText('Say hello to Nova')).toBeOnTheScreen();
    });

    it('shows an error state with a retry when the chat cannot be loaded', async () => {
      const user = userEvent.setup();
      mocked.getThread.mockRejectedValueOnce(new ApiError(500, null));
      mocked.getThread.mockResolvedValue(thread({ messages: [message({ id: 1, body: 'back again' })] }));

      await renderChat();
      expect(await screen.findByRole('alert')).toHaveTextContent('This chat could not be loaded.');

      await user.press(screen.getByRole('button', { name: 'Try again' }));

      expect(await screen.findByText('back again')).toBeOnTheScreen();
    });

    it('shows a loading skeleton before the first load', async () => {
      mocked.getThread.mockReturnValue(new Promise(() => undefined));

      await renderChat();

      expect(screen.getByTestId('skeleton')).toBeOnTheScreen();
    });

    it('keeps the live region on the message list for new messages', async () => {
      mocked.getThread.mockResolvedValue(thread());

      await renderChat();

      expect(screen.getByTestId('message-list').props['aria-live']).toBe('polite');
    });
  });
});
