import { Ionicons } from '@expo/vector-icons';
import { StyleSheet, View } from 'react-native';

import { Text } from './Text';
import { spacing, useTheme } from './tokens';

interface Props {
  icon: keyof typeof Ionicons.glyphMap;
  title: string;
  message?: string;
}

export function EmptyState({ icon, title, message }: Props) {
  const theme = useTheme();

  return (
    <View style={styles.box}>
      <Ionicons name={icon} size={36} color={theme.muted} accessibilityElementsHidden importantForAccessibility="no" />
      <Text variant="subheading">{title}</Text>
      {message ? (
        <Text variant="small" tone="muted" style={styles.message}>
          {message}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { alignItems: 'center', gap: spacing.sm, padding: spacing.xxl },
  message: { textAlign: 'center' },
});
