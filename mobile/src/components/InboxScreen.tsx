import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, View } from 'react-native';

import { answerRequest, claimRequest, getInbox, replyToRequest } from '@/api/chat';
import { ApiError } from '@/api/client';
import type { InboxItem, ReplyKind, User } from '@/api/types';
import { EmptyState } from '@/ui/EmptyState';
import { ErrorState } from '@/ui/ErrorState';
import { ScreenHeader } from '@/ui/ScreenHeader';
import { SkeletonList } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { useToast } from '@/ui/Toast';
import { MAX_CONTENT_WIDTH, spacing } from '@/ui/tokens';

import { InboxItemCard } from './InboxItemCard';

export const INBOX_POLL_MS = 3000;

function problem(error: unknown): string {
  return error instanceof ApiError ? error.message : 'Something went wrong. Try again.';
}

const SECTIONS: { title: string; pick: (item: InboxItem) => boolean }[] = [
  { title: 'Queued', pick: (item) => item.status === 'queued' },
  { title: 'Claimed by me', pick: (item) => item.status === 'claimed' && item.mine },
  { title: 'Claimed by others', pick: (item) => item.status === 'claimed' && !item.mine },
  { title: 'Answered', pick: (item) => item.status === 'answered' },
];

export function InboxScreen({ user }: { user: User }) {
  const queryClient = useQueryClient();
  const { toast, show } = useToast();
  const [errors, setErrors] = useState<Record<number, string>>({});
  const [refreshing, setRefreshing] = useState(false);
  const inbox = useQuery({ queryKey: ['inbox'], queryFn: getInbox, refetchInterval: INBOX_POLL_MS });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['inbox'] });
  const succeed = (message: string) => () => {
    show(message);
    return refresh();
  };
  const fail = (id: number) => (error: unknown) => {
    setErrors((current) => ({ ...current, [id]: problem(error) }));
    show('That did not work.', 'error');
  };
  const clear = (id: number) =>
    setErrors((current) => {
      const next = { ...current };
      delete next[id];
      return next;
    });

  const claim = useMutation({ mutationFn: (id: number) => claimRequest(id) });
  const answer = useMutation({ mutationFn: (id: number) => answerRequest(id) });
  const reply = useMutation({
    mutationFn: ({ id, body, kind }: { id: number; body: string; kind: ReplyKind }) => replyToRequest(id, body, kind),
  });
  const busy = claim.isPending || answer.isPending || reply.isPending;
  const items = inbox.data ?? [];
  const nothingOpen = inbox.data !== undefined && items.length > 0 && !items.some((item) => item.status !== 'answered');

  return (
    <View style={styles.screen}>
      <ScreenHeader title={user.role === 'creator' ? 'Nova’s inbox' : 'Team inbox'} />
      <ScrollView
        contentContainerStyle={styles.container}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void inbox.refetch().finally(() => setRefreshing(false));
            }}
          />
        }
      >
        {inbox.isPending ? <SkeletonList rows={3} label="Loading the inbox" /> : null}
        {inbox.isError ? <ErrorState message="The inbox could not be loaded." onRetry={() => void inbox.refetch()} retrying={inbox.isFetching} /> : null}
        {inbox.data && items.length === 0 ? <EmptyState icon="mail-open-outline" title="No requests waiting." message="Requests the AI hands over will show up here." /> : null}

        {nothingOpen ? <EmptyState icon="checkmark-done-outline" title="All caught up" message="No requests are waiting or claimed." /> : null}

        {SECTIONS.map((section) => {
          const rows = items.filter(section.pick);
          if (rows.length === 0) {
            return null;
          }
          return (
            <View key={section.title} style={styles.section} testID={`inbox-section-${section.title}`}>
              <Text accessibilityRole="header" aria-level={2} variant="subheading">
                {section.title} ({rows.length})
              </Text>
              {rows.map((item) => (
                <InboxItemCard
                  key={item.id}
                  item={item}
                  busy={busy}
                  error={errors[item.id] ?? null}
                  onClaim={(id) => {
                    clear(id);
                    claim.mutate(id, { onSuccess: succeed('Request claimed'), onError: fail(id) });
                  }}
                  onReply={(id, body, kind) => {
                    clear(id);
                    return reply.mutateAsync({ id, body, kind }).then(succeed(kind === 'detail' ? 'Question sent to the fan' : 'Answer sent to the fan'), (error: unknown) => {
                      fail(id)(error);
                      throw error;
                    });
                  }}
                  onAnswer={(id) => {
                    clear(id);
                    answer.mutate(id, { onSuccess: succeed('Marked as answered'), onError: fail(id) });
                  }}
                />
              ))}
            </View>
          );
        })}
      </ScrollView>
      {toast}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  container: { padding: spacing.lg, gap: spacing.xl, maxWidth: MAX_CONTENT_WIDTH, width: '100%', alignSelf: 'center' },
  section: { gap: spacing.md },
});
