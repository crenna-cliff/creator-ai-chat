import { Link } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';

import type { InboxItem, ReplyKind } from '@/api/types';
import { displayHandle, fanPath } from '@/chat/handles';
import { relativeTime } from '@/chat/time';
import { Avatar } from '@/ui/Avatar';
import { Button } from '@/ui/Button';
import { Card } from '@/ui/Card';
import { Chip, type ChipTone } from '@/ui/Chip';
import { Text } from '@/ui/Text';
import { MIN_TARGET, radius, spacing, type, useTheme } from '@/ui/tokens';

interface Props {
  item: InboxItem;
  busy: boolean;
  error: string | null;
  onClaim: (id: number) => void;
  onReply: (id: number, body: string, kind: ReplyKind) => Promise<void>;
  onAnswer: (id: number) => void;
}

const STATUS: Record<InboxItem['status'], { text: string; tone: ChipTone; icon: 'time-outline' | 'person' | 'checkmark-circle' }> = {
  queued: { text: 'Queued', tone: 'warning', icon: 'time-outline' },
  claimed: { text: 'Claimed', tone: 'primary', icon: 'person' },
  answered: { text: 'Answered', tone: 'success', icon: 'checkmark-circle' },
};

export function InboxItemCard({ item, busy, error, onClaim, onReply, onAnswer }: Props) {
  const theme = useTheme();
  const [draft, setDraft] = useState('');
  const fan = item.conversation.fan_name;
  const status = STATUS[item.status];
  const statusText = item.assignee && item.status !== 'queued' ? `${status.text} by ${item.assignee.name}` : status.text;
  const triggerIndex = item.context.findLastIndex((message) => message.author_type === 'fan' && message.body === item.question);
  const context = item.context.filter((_, index) => index !== triggerIndex);
  const when = relativeTime(item.status === 'answered' ? item.answered_at : item.queued_at);

  async function send(kind: ReplyKind) {
    const body = draft.trim();
    if (!body) {
      return;
    }
    const sent = await onReply(item.id, body, kind).then(
      () => true,
      () => false,
    );
    if (sent) {
      setDraft('');
    }
  }

  return (
    <Card testID={`inbox-item-${item.id}`} accessibilityLabel={`Request from ${fan}`}>
      <View style={styles.header}>
        <Avatar name={fan} seed={item.conversation.fan_handle} size={40} />
        <View style={styles.who}>
          <Text variant="subheading">{item.reason_label}</Text>
          <Text variant="small" tone="muted">
            From {fan} ({displayHandle(item.conversation.fan_handle)}){when ? ` · ${when}` : ''}
          </Text>
        </View>
        <Chip label={statusText} tone={status.tone} icon={status.icon} />
      </View>
      <Text>{item.question}</Text>

      {item.conversation.fan_requested_human_only ? (
        <Text variant="small" tone="danger">
          The fan asked for human-only replies, so AI replies are off in this chat.
        </Text>
      ) : null}

      {context.length > 0 ? (
        <Text variant="captionStrong" tone="muted" style={styles.contextTitle}>
          Context
        </Text>
      ) : null}
      {context.map((message) => (
        <Text key={message.id} variant="small" tone="muted">
          {message.author_type === 'fan' ? fan : message.author_label}: {message.body}
        </Text>
      ))}

      {item.can_claim ? <Button label="Claim request" icon="hand-left-outline" onPress={() => onClaim(item.id)} disabled={busy} /> : null}

      {item.status === 'claimed' && item.mine ? (
        <View style={styles.reply}>
          <TextInput
            accessibilityLabel={`Reply to ${fan}`}
            style={[styles.input, type.body, { borderColor: theme.borderStrong, color: theme.text, backgroundColor: theme.background }]}
            value={draft}
            onChangeText={setDraft}
            placeholder="Write to the fan in this chat"
            placeholderTextColor={theme.muted}
            multiline
            maxLength={2000}
          />
          <View style={styles.actions}>
            <Button label="Ask for detail" variant="secondary" onPress={() => void send('detail')} disabled={busy} />
            <Button label="Send answer" icon="send" onPress={() => void send('answer')} disabled={busy} />
            <Button label="Mark answered" variant="secondary" icon="checkmark" onPress={() => onAnswer(item.id)} disabled={busy} />
          </View>
        </View>
      ) : null}

      <Link href={fanPath(item.conversation.fan_handle)} asChild>
        <Button label={`Open chat with ${fan}`} text="Open chat" variant="ghost" icon="chatbubble-outline" />
      </Link>

      {error ? (
        <Text accessibilityRole="alert" variant="small" tone="danger">
          {error}
        </Text>
      ) : null}
    </Card>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.md, flexWrap: 'wrap' },
  who: { flex: 1, minWidth: 160, gap: 2 },
  contextTitle: { marginTop: spacing.xs },
  reply: { gap: spacing.sm, marginTop: spacing.xs },
  input: { minHeight: MIN_TARGET, maxHeight: 120, borderWidth: 1, borderRadius: radius.sm, paddingHorizontal: spacing.md, paddingVertical: spacing.sm },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
});
