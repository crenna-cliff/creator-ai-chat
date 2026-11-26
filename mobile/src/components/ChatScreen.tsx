import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRef, useState, type ComponentRef } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';

import {
  decideOffer,
  getThread,
  releaseChat,
  resumeAiReplies,
  retryReply,
  sendMessage,
  takeOverChat,
} from '@/api/chat';
import { newRequestId } from '@/api/id';
import type { Message, Role, Thread } from '@/api/types';
import { isOwnMessage } from '@/chat/bubbles';
import { authorLabel, mergeThread } from '@/chat/labels';
import { buildTimeline } from '@/chat/timeline';
import { EmptyState } from '@/ui/EmptyState';
import { ErrorState } from '@/ui/ErrorState';
import { SkeletonList } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { useToast } from '@/ui/Toast';
import { MAX_CONTENT_WIDTH, spacing } from '@/ui/tokens';

import { ChatActionsMenu } from './ChatActionsMenu';
import { ChatHeader } from './ChatHeader';
import { Composer } from './Composer';
import { DaySeparator } from './DaySeparator';
import { JoinBar } from './JoinBar';
import { MessageBubble } from './MessageBubble';
import { ReplyFailed } from './ReplyFailed';
import { TypingIndicator } from './TypingIndicator';

export const POLL_INTERVAL_MS = 2000;

const JOINED = 'You joined the chat. Nova’s AI is paused.';
const HANDED_BACK = 'Handed back to the AI.';

interface Props {
  conversationId: number;
  viewerRole: Role;
}

interface PendingMessage {
  requestId: string;
  body: string;
}

export function ChatScreen({ conversationId, viewerRole }: Props) {
  const queryClient = useQueryClient();
  const queryKey = ['thread', conversationId];
  const { toast, show } = useToast();
  const isFan = viewerRole === 'fan';

  const [draft, setDraft] = useState('');
  const [sendError, setSendError] = useState<string | null>(null);
  const [pending, setPending] = useState<PendingMessage[]>([]);
  const failedRequest = useRef<{ text: string; requestId: string } | null>(null);
  const scroller = useRef<ComponentRef<typeof ScrollView>>(null);

  const thread = useQuery({
    queryKey,
    queryFn: async () => {
      const previous = queryClient.getQueryData<Thread>(queryKey);
      const lastId = previous?.messages.at(-1)?.id;
      return mergeThread(previous, await getThread(conversationId, lastId));
    },
    refetchInterval: POLL_INTERVAL_MS,
  });

  const retry = useMutation({
    mutationFn: () => retryReply(conversationId),
    onSuccess: (next) => queryClient.setQueryData<Thread>(queryKey, (previous) => mergeThread(previous, next)),
  });

  const control = useMutation({
    mutationFn: (action: (conversationId: number) => Promise<Thread>) => action(conversationId),
    onSuccess: (next) => queryClient.setQueryData<Thread>(queryKey, (previous) => mergeThread(previous, next)),
  });

  function runControl(action: (conversationId: number) => Promise<Thread>, done: string | null = null) {
    control.mutate(action, { onSuccess: () => (done ? show(done) : undefined) });
  }

  const offerDecision = useMutation({
    mutationFn: ({ offerId, decision }: { offerId: number; decision: 'accept' | 'decline' }) => decideOffer(offerId, decision),
    onSuccess: (offer) =>
      queryClient.setQueryData<Thread>(queryKey, (previous) => (previous ? { ...previous, offer } : previous)),
  });

  async function submit() {
    const text = draft.trim();
    if (!text) {
      return;
    }
    const reuse = failedRequest.current?.text === text ? failedRequest.current.requestId : null;
    const requestId = reuse ?? newRequestId();

    setDraft('');
    setSendError(null);
    setPending((items) => [...items, { requestId, body: text }]);

    try {
      const message = await sendMessage(conversationId, text, requestId);
      failedRequest.current = null;
      queryClient.setQueryData<Thread>(queryKey, (previous) =>
        previous ? mergeThread(previous, { ...previous, messages: [message] }) : previous,
      );
      await queryClient.invalidateQueries({ queryKey });
    } catch {
      failedRequest.current = { text, requestId };
      setDraft((current) => (current ? `${text}\n${current}` : text));
      setSendError('Your message was not sent. It is back in the box so you can try again.');
    } finally {
      setPending((items) => items.filter((item) => item.requestId !== requestId));
    }
  }

  const data = thread.data;
  const messages: Message[] = data?.messages ?? [];
  const canWrite = isFan || data?.viewer.can_reply === true;
  const timeline = buildTimeline(messages);
  const unconfirmed = pending.filter((item) => !messages.some((message) => message.client_request_id === item.requestId));

  return (
    <View style={styles.container}>
      <ChatHeader
        viewerRole={viewerRole}
        responder={data?.responder ?? null}
        creatorAvatarUrl={data?.conversation.creator_avatar_url ?? null}
        fan={data ? { name: data.conversation.fan_name, handle: data.conversation.fan_handle } : null}
        actions={
          data ? (
            <ChatActionsMenu
              viewer={data.viewer}
              busy={control.isPending}
              onTakeOver={() => runControl(takeOverChat, JOINED)}
              onRelease={() => runControl(releaseChat, HANDED_BACK)}
              onResumeAi={() => runControl(resumeAiReplies)}
            />
          ) : null
        }
      />
      {control.isError ? (
        <Text accessibilityRole="alert" variant="small" tone="danger" style={styles.error}>
          That did not work. Check the chat state and try again.
        </Text>
      ) : null}
      <ScrollView
        ref={scroller}
        style={styles.list}
        contentContainerStyle={styles.listContent}
        aria-live="polite"
        accessibilityLabel="Conversation"
        testID="message-list"
        onContentSizeChange={() => scroller.current?.scrollToEnd({ animated: false })}
      >
        {thread.isPending ? <SkeletonList rows={4} label="Loading the chat" /> : null}
        {thread.isError && !data ? <ErrorState message="This chat could not be loaded." onRetry={() => void thread.refetch()} retrying={thread.isFetching} /> : null}
        {data && timeline.length === 0 && unconfirmed.length === 0 ? (
          <EmptyState
            icon="chatbubbles-outline"
            title={isFan ? 'Say hello to Nova' : 'No messages yet'}
            message={isFan ? 'Her AI assistant replies here, and Nova can join the chat.' : 'Messages from this fan will show up here.'}
          />
        ) : null}
        {data
          ? timeline.map((entry) => {
              if (entry.kind === 'day') {
                return <DaySeparator key={entry.key} label={entry.label} />;
              }
              const { message } = entry;
              return (
                <MessageBubble
                  key={entry.key}
                  authorType={message.author_type}
                  viewerRole={viewerRole}
                  label={authorLabel(message, viewerRole, data)}
                  authorName={message.author_name ?? (message.author_type === 'fan' ? data.conversation.fan_name : null)}
                  authorHandle={message.author_type === 'fan' ? data.conversation.fan_handle : undefined}
                  avatarUrl={data.conversation.creator_avatar_url}
                  body={message.body}
                  createdAt={message.created_at}
                  first={entry.first}
                  last={entry.last}
                  card={message.card}
                  request={data.requests.find((request) => request.trigger_message_id === message.id) ?? null}
                  offer={
                    data.offer && message.offer_id === data.offer.id
                      ? {
                          offer: data.offer,
                          canDecide: isFan,
                          busy: offerDecision.isPending,
                          error: offerDecision.isError ? 'The offer could not be updated. Try again.' : null,
                          onAccept: () => offerDecision.mutate({ offerId: data.offer?.id ?? 0, decision: 'accept' }),
                          onDecline: () => offerDecision.mutate({ offerId: data.offer?.id ?? 0, decision: 'decline' }),
                        }
                      : null
                  }
                />
              );
            })
          : null}
        {unconfirmed.map((item) => (
          <MessageBubble key={item.requestId} authorType="fan" viewerRole={viewerRole} label="You" body={item.body} sending />
        ))}
        {data?.reply_status === 'pending' ? (
          <TypingIndicator label={data.responder.label} own={isOwnMessage(viewerRole, 'ai')} />
        ) : null}
        {data?.reply_status === 'failed' ? <ReplyFailed onRetry={() => retry.mutate()} retrying={retry.isPending} /> : null}
      </ScrollView>
      {canWrite ? (
        <Composer
          value={draft}
          onChangeText={setDraft}
          onSubmit={submit}
          error={sendError}
          label={isFan ? 'Message Nova' : 'Reply in this chat'}
        />
      ) : data?.viewer.join_hint ? (
        <JoinBar hint={data.viewer.join_hint} busy={control.isPending} onJoin={() => runControl(takeOverChat, JOINED)} />
      ) : null}
      {toast}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1 },
  list: { flex: 1 },
  listContent: { paddingVertical: spacing.sm, maxWidth: MAX_CONTENT_WIDTH + 2 * spacing.lg, width: '100%', alignSelf: 'center', flexGrow: 1 },
  error: { paddingHorizontal: spacing.lg, paddingVertical: spacing.sm },
});
