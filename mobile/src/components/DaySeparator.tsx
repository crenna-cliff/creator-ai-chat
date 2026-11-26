import { StyleSheet, View } from 'react-native';

import { Text } from '@/ui/Text';
import { radius, spacing, useTheme } from '@/ui/tokens';

export function DaySeparator({ label }: { label: string }) {
  const theme = useTheme();

  return (
    <View style={styles.row} testID="day-separator">
      <View style={[styles.pill, { backgroundColor: theme.surfaceAlt }]}>
        <Text accessibilityRole="header" aria-level={3} variant="captionStrong" tone="muted">
          {label}
        </Text>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { alignItems: 'center', paddingVertical: spacing.md },
  pill: { paddingHorizontal: spacing.md, paddingVertical: spacing.xs, borderRadius: radius.pill },
});
