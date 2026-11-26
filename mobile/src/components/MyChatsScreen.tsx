import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, View } from 'react-native';

import { listMyCreators } from '@/api/chat';
import type { MyCreatorChat } from '@/api/types';
import { creatorPath, displayHandle } from '@/chat/handles';
import { relativeTime } from '@/chat/time';
import { Avatar } from '@/ui/Avatar';
import { Chip } from '@/ui/Chip';
import { EmptyState } from '@/ui/EmptyState';
import { ErrorState } from '@/ui/ErrorState';
import { ListItem } from '@/ui/ListItem';
import { ScreenHeader } from '@/ui/ScreenHeader';
import { SkeletonList } from '@/ui/Skeleton';
import { MAX_CONTENT_WIDTH, spacing } from '@/ui/tokens';

const PREFIX: Record<string, string> = { fan: 'You: ', ai: '', creator: '', team: '' };

function StatusBadge({ chat }: { chat: MyCreatorChat }) {
  if (chat.open_request_status === 'queued') {
    return <Chip label="Waiting for a person" tone="warning" icon="time-outline" />;
  }
  if (chat.open_request_status === 'claimed') {
    return <Chip label="A person is on it" tone="primary" icon="person" />;
  }
  return null;
}

export function MyChatsScreen() {
  const [refreshing, setRefreshing] = useState(false);
  const chats = useQuery({ queryKey: ['my-creators'], queryFn: listMyCreators });
  const all = chats.data ?? [];

  return (
    <View style={styles.screen}>
      <ScreenHeader title="My chats" />
      <ScrollView
        contentContainerStyle={styles.container}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void chats.refetch().finally(() => setRefreshing(false));
            }}
          />
        }
      >
        {chats.isPending ? <SkeletonList rows={3} label="Loading your chats" /> : null}
        {chats.isError ? (
          <ErrorState message="Your chats could not be loaded." onRetry={() => void chats.refetch()} retrying={chats.isFetching} />
        ) : null}
        {chats.data && all.length === 0 ? (
          <>
            <EmptyState icon="chatbubbles-outline" title="No chats yet." message="Start one with a creator." />
            <ListItem
              href={creatorPath('nova')}
              label="Chat with Nova"
              title="Chat with Nova"
              subtitle="Say hello and ask anything."
              leading={<Avatar name="Nova" kind="creator" size={44} />}
            />
          </>
        ) : null}
        {all.map((chat) => {
          const last = chat.last_message;
          return (
            <ListItem
              key={chat.id}
              href={creatorPath(chat.creator_handle)}
              label={`Open chat with ${chat.creator_name}`}
              title={`${chat.creator_name} (${displayHandle(chat.creator_handle)})`}
              subtitle={last ? `${PREFIX[last.author_type] ?? ''}${last.preview}` : 'No messages yet'}
              detail={relativeTime(last?.created_at ?? chat.updated_at)}
              leading={<Avatar name={chat.creator_name} kind="creator" size={44} imageUrl={chat.creator_avatar_url} />}
              trailing={<StatusBadge chat={chat} />}
            />
          );
        })}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  container: { padding: spacing.lg, gap: spacing.sm, maxWidth: MAX_CONTENT_WIDTH, width: '100%', alignSelf: 'center' },
});
