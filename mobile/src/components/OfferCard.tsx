import { StyleSheet, View } from 'react-native';

import type { Offer } from '@/api/types';
import { Button } from '@/ui/Button';
import { Chip } from '@/ui/Chip';
import { Text } from '@/ui/Text';
import { radius, spacing, useTheme } from '@/ui/tokens';

interface Props {
  offer: Offer;
  canDecide: boolean;
  busy: boolean;
  error?: string | null;
  onAccept: () => void;
  onDecline: () => void;
}

export function OfferCard({ offer, canDecide, busy, error = null, onAccept, onDecline }: Props) {
  const theme = useTheme();

  return (
    <View style={[styles.card, { borderColor: theme.border, backgroundColor: theme.surface }]} testID={`offer-card-${offer.id}`}>
      <View style={styles.badge}>
        <Chip label={offer.label} tone="danger" icon="flask-outline" />
      </View>
      <Text variant="subheading">{offer.title}</Text>
      <Text variant="small" tone="muted">
        {offer.description}
      </Text>
      <Text variant="heading">{offer.price_label}</Text>

      {offer.state === 'issued' && canDecide ? (
        <View style={styles.actions}>
          <Button label="Accept the offer (simulated purchase)" text="Accept" icon="checkmark" disabled={busy} onPress={onAccept} />
          <Button label="Decline the offer" text="No thanks" variant="secondary" disabled={busy} onPress={onDecline} />
        </View>
      ) : null}

      {error ? (
        <Text accessibilityRole="alert" variant="small" tone="danger">
          {error}
        </Text>
      ) : null}

      {offer.state === 'issued' && !canDecide ? (
        <Text accessibilityRole="text" variant="smallStrong">
          Waiting for the fan to decide.
        </Text>
      ) : null}

      {offer.state === 'declined' ? (
        <Text accessibilityRole="text" variant="smallStrong">
          Declined. No problem, the chat stays open.
        </Text>
      ) : null}

      {offer.state === 'accepted' ? (
        <View accessibilityRole="summary" style={styles.accepted}>
          <Text accessibilityRole="text" variant="smallStrong">
            Accepted. This was a simulated purchase, nothing was charged.
          </Text>
          {offer.unlock ? (
            <View style={[styles.unlock, { borderTopColor: theme.border }]} testID="offer-unlock">
              <Text variant="subheading">{offer.unlock.title}</Text>
              <Text variant="small" tone="muted">
                {offer.unlock.instructions}
              </Text>
              {offer.unlock.squares.map((square) => (
                <Text key={square} variant="small">
                  {`• ${square}`}
                </Text>
              ))}
            </View>
          ) : null}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, borderRadius: radius.md, padding: spacing.md, gap: spacing.xs },
  badge: { alignItems: 'flex-start' },
  actions: { flexDirection: 'row', gap: spacing.sm, marginTop: spacing.sm, flexWrap: 'wrap' },
  accepted: { gap: spacing.sm },
  unlock: { borderTopWidth: 1, paddingTop: spacing.sm, gap: 2 },
});
