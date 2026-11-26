import { Ionicons } from '@expo/vector-icons';
import { Linking, Pressable, StyleSheet, View } from 'react-native';

import type { LinkCard as LinkCardData } from '@/api/types';
import { Text } from '@/ui/Text';
import { MIN_TARGET, radius, spacing, useTheme } from '@/ui/tokens';

interface Props {
  card: LinkCardData;
}

export function LinkCard({ card }: Props) {
  const theme = useTheme();

  return (
    <View style={[styles.card, { borderColor: theme.border, backgroundColor: theme.surface }]} testID={`link-card-${card.card_id}`}>
      <Pressable
        accessibilityRole="link"
        accessibilityLabel={`${card.title}. ${card.link_label}, opens ${card.destination_label}`}
        onPress={() => void Linking.openURL(card.url)}
        style={({ pressed }) => [styles.primary, pressed ? styles.pressed : null]}
      >
        <Text variant="subheading">{card.title}</Text>
        <Text variant="small" tone="muted">
          {card.description}
        </Text>
        <View style={styles.action}>
          <Ionicons name="open-outline" size={16} color={theme.primary} />
          <Text variant="smallStrong" tone="primary">
            {card.link_label}
          </Text>
        </View>
        <Text variant="caption" tone="muted">
          Opens {card.destination_label}
        </Text>
      </Pressable>
      {card.secondary ? (
        <Pressable
          accessibilityRole="link"
          accessibilityLabel={`${card.secondary.link_label}, opens ${card.secondary.destination_label}`}
          onPress={() => void Linking.openURL(card.secondary?.url ?? card.url)}
          style={({ pressed }) => [styles.secondary, { borderTopColor: theme.border }, pressed ? styles.pressed : null]}
          testID="link-card-secondary"
        >
          <Text variant="smallStrong" tone="primary">
            {card.secondary.link_label}
          </Text>
          <Text variant="caption" tone="muted">
            Opens {card.secondary.destination_label}
          </Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, borderRadius: radius.md, overflow: 'hidden' },
  primary: { minHeight: MIN_TARGET, padding: spacing.md, gap: 2 },
  secondary: { minHeight: MIN_TARGET, padding: spacing.md, borderTopWidth: 1, gap: 2 },
  pressed: { opacity: 0.7 },
  action: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs, marginTop: spacing.xs },
});
