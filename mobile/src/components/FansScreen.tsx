import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, TextInput, View } from 'react-native';

import { listConversations } from '@/api/chat';
import type { ConversationSummary } from '@/api/types';
import { displayHandle, fanPath } from '@/chat/handles';
import { relativeTime } from '@/chat/time';
import { Avatar } from '@/ui/Avatar';
import { Chip } from '@/ui/Chip';
import { EmptyState } from '@/ui/EmptyState';
import { ErrorState } from '@/ui/ErrorState';
import { ListItem } from '@/ui/ListItem';
import { ScreenHeader } from '@/ui/ScreenHeader';
import { SkeletonList } from '@/ui/Skeleton';
import { MAX_CONTENT_WIDTH, MIN_TARGET, radius, spacing, type, useTheme } from '@/ui/tokens';

const PREFIX: Record<string, string> = { fan: '', ai: 'AI: ', creator: 'Nova: ', team: 'Team: ' };

function matches(conversation: ConversationSummary, query: string): boolean {
  const needle = query.trim().toLowerCase().replace(/^@/, '');
  return needle === '' || conversation.fan_name.toLowerCase().includes(needle) || conversation.fan_handle.toLowerCase().includes(needle);
}

function StatusBadge({ conversation }: { conversation: ConversationSummary }) {
  if (conversation.open_request_status === 'queued') {
    return <Chip label="Needs a reply" tone="warning" icon="time-outline" />;
  }
  if (conversation.open_request_status === 'claimed') {
    return <Chip label="Claimed" tone="primary" icon="person" />;
  }
  if (conversation.reply_mode === 'human_only') {
    return <Chip label="Human replies" tone="primary" icon="person" />;
  }
  return <Chip label="AI replies" tone="neutral" icon="sparkles" />;
}

export function FansScreen() {
  const theme = useTheme();
  const [query, setQuery] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const conversations = useQuery({ queryKey: ['conversations'], queryFn: listConversations, refetchInterval: 5000 });
  const all = conversations.data ?? [];
  const shown = all.filter((conversation) => matches(conversation, query));

  return (
    <View style={styles.screen}>
      <ScreenHeader title="Fans" />
      <ScrollView
        contentContainerStyle={styles.container}
        keyboardShouldPersistTaps="handled"
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void conversations.refetch().finally(() => setRefreshing(false));
            }}
          />
        }
      >
        <View style={[styles.search, { borderColor: theme.borderStrong, backgroundColor: theme.surface }]}>
          <Ionicons name="search" size={18} color={theme.muted} />
          <TextInput
            accessibilityLabel="Search fans"
            style={[styles.searchInput, type.body, { color: theme.text }]}
            value={query}
            onChangeText={setQuery}
            placeholder="Search by name or @handle"
            placeholderTextColor={theme.muted}
            autoCapitalize="none"
            autoCorrect={false}
            clearButtonMode="while-editing"
          />
        </View>
        {conversations.isPending ? <SkeletonList rows={4} label="Loading the fans" /> : null}
        {conversations.isError ? (
          <ErrorState message="The fans could not be loaded." onRetry={() => void conversations.refetch()} retrying={conversations.isFetching} />
        ) : null}
        {conversations.data && all.length === 0 ? <EmptyState icon="people-outline" title="No conversations yet." message="Fans who start a chat will appear here." /> : null}
        {conversations.data && all.length > 0 && shown.length === 0 ? (
          <EmptyState icon="search-outline" title="No fans match your search." message="Try a name or a handle." />
        ) : null}
        {shown.map((conversation) => {
          const last = conversation.last_message;
          return (
            <ListItem
              key={conversation.id}
              href={fanPath(conversation.fan_handle)}
              label={`Open conversation with ${conversation.fan_name}`}
              title={`${conversation.fan_name} (${displayHandle(conversation.fan_handle)})`}
              subtitle={last ? `${PREFIX[last.author_type] ?? ''}${last.preview}` : 'No messages yet'}
              detail={relativeTime(last?.created_at ?? conversation.updated_at)}
              leading={<Avatar name={conversation.fan_name} seed={conversation.fan_handle} size={44} />}
              trailing={<StatusBadge conversation={conversation} />}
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
  search: { minHeight: MIN_TARGET, flexDirection: 'row', alignItems: 'center', gap: spacing.sm, paddingHorizontal: spacing.md, borderWidth: 1, borderRadius: radius.sm, marginBottom: spacing.sm },
  searchInput: { flex: 1, minHeight: MIN_TARGET },
});
