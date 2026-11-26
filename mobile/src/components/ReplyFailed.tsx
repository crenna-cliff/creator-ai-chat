import { StyleSheet, View } from 'react-native';

import { Button } from '@/ui/Button';
import { Text } from '@/ui/Text';
import { radius, spacing, useTheme } from '@/ui/tokens';

interface Props {
  onRetry: () => void;
  retrying: boolean;
}

export function ReplyFailed({ onRetry, retrying }: Props) {
  const theme = useTheme();

  return (
    <View style={[styles.box, { backgroundColor: theme.dangerSoft }]} testID="reply-failed">
      <Text accessibilityRole="alert" variant="smallStrong" tone="danger" style={styles.text}>
        The reply did not arrive. Your message was saved.
      </Text>
      <Button label="Retry reply" text={retrying ? 'Retrying…' : 'Retry'} icon="refresh" variant="danger" disabled={retrying} onPress={onRetry} />
    </View>
  );
}

const styles = StyleSheet.create({
  box: {
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: spacing.md,
    marginHorizontal: spacing.lg,
    marginVertical: spacing.sm,
    padding: spacing.md,
    borderRadius: radius.md,
  },
  text: { flexShrink: 1 },
});
