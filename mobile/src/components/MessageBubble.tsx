import { StyleSheet, View } from 'react-native';

import type { AuthorType, LinkCard as LinkCardData, Offer, Role, ThreadRequest } from '@/api/types';
import { isOwnMessage, showsAuthorLabel } from '@/chat/bubbles';
import { clockTime } from '@/chat/time';
import { Avatar } from '@/ui/Avatar';
import { Text } from '@/ui/Text';
import { radius, spacing, useTheme } from '@/ui/tokens';

import { LinkCard } from './LinkCard';
import { OfferCard } from './OfferCard';
import { RequestStatusChip } from './RequestStatusChip';

const AVATAR = 32;

interface Props {
  authorType: AuthorType;
  viewerRole: Role;
  label: string;
  body: string;
  authorName?: string | null;
  authorHandle?: string;
  avatarUrl?: string | null;
  createdAt?: string | null;
  first?: boolean;
  last?: boolean;
  sending?: boolean;
  card?: LinkCardData | null;
  request?: ThreadRequest | null;
  offer?: { offer: Offer; canDecide: boolean; busy: boolean; error?: string | null; onAccept: () => void; onDecline: () => void } | null;
}

export function MessageBubble({
  authorType,
  viewerRole,
  label,
  body,
  authorName = null,
  authorHandle,
  avatarUrl = null,
  createdAt = null,
  first = true,
  last = true,
  sending = false,
  card = null,
  request = null,
  offer = null,
}: Props) {
  const theme = useTheme();
  const own = isOwnMessage(viewerRole, authorType);
  const incoming = { fan: theme.bubbleAi, ai: theme.bubbleAi, creator: theme.bubbleCreator, team: theme.bubbleTeam }[authorType];
  const background = own ? theme.bubbleFan : incoming;
  const color = own ? theme.onBubbleFan : theme.onBubble;
  const time = clockTime(createdAt);

  const showLabel = first && showsAuthorLabel(viewerRole, authorType);

  return (
    <View style={{ paddingTop: first ? spacing.sm : 2 }}>
      <View style={[styles.row, own ? styles.rowOwn : null]} testID={`message-${authorType}`}>
        {own ? null : <View style={styles.avatarSlot}>{last ? <Avatar name={authorName ?? label} kind={authorType} size={AVATAR} seed={authorHandle} imageUrl={avatarUrl} /> : null}</View>}
        <View style={[styles.column, own ? styles.columnOwn : null]}>
          <View
            accessible
            accessibilityLabel={`${label}: ${body}`}
            style={[styles.bubble, { backgroundColor: background }]}
            testID={`bubble-${authorType}`}
          >
            {showLabel ? (
              <Text variant="captionStrong" style={{ color, marginBottom: 2 }}>
                {label}
              </Text>
            ) : null}
            <Text style={{ color }}>{body}</Text>
            {sending ? (
              <Text variant="caption" style={{ color, marginTop: 2 }}>
                Sending…
              </Text>
            ) : null}
          </View>
          {card ? (
            <View style={styles.attachment}>
              <LinkCard card={card} />
            </View>
          ) : null}
          {offer ? (
            <View style={styles.attachment}>
              <OfferCard {...offer} />
            </View>
          ) : null}
          {request ? (
            <View style={[styles.attachment, own ? styles.chipOwn : styles.chip]}>
              <RequestStatusChip request={request} />
            </View>
          ) : null}
        </View>
      </View>
      {last && time ? (
        <Text variant="caption" tone="muted" style={[styles.time, own ? styles.timeOwn : null]}>
          {time}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { paddingHorizontal: spacing.lg, flexDirection: 'row', alignItems: 'flex-end', gap: spacing.sm },
  rowOwn: { justifyContent: 'flex-end' },
  avatarSlot: { width: AVATAR },
  column: { maxWidth: '82%', flexShrink: 1, alignItems: 'flex-start' },
  columnOwn: { alignItems: 'flex-end' },
  bubble: { borderRadius: radius.md, paddingVertical: spacing.sm, paddingHorizontal: spacing.md },
  attachment: { marginTop: spacing.xs, alignSelf: 'stretch' },
  chip: { alignItems: 'flex-start' },
  chipOwn: { alignItems: 'flex-end' },
  time: { marginTop: 2, marginLeft: spacing.lg + AVATAR + spacing.sm },
  timeOwn: { marginLeft: 0, marginRight: spacing.lg, alignSelf: 'flex-end' },
});
