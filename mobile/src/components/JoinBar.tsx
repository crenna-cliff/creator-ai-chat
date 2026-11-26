import { Link } from 'expo-router';
import { StyleSheet, View } from 'react-native';

import type { JoinHint } from '@/api/types';
import { Button } from '@/ui/Button';
import { Text } from '@/ui/Text';
import { MAX_CONTENT_WIDTH, spacing, useTheme } from '@/ui/tokens';

interface Props {
  hint: JoinHint;
  busy: boolean;
  onJoin: () => void;
}

export function JoinBar({ hint, busy, onJoin }: Props) {
  const theme = useTheme();

  return (
    <View testID="join-bar" style={[styles.container, { borderTopColor: theme.border, backgroundColor: theme.surface }]}>
      <View style={styles.column}>
        {hint === 'creator_can_join' ? (
          <>
            <Text variant="small" style={styles.text}>
              Join this chat — Nova’s AI will pause while you reply
            </Text>
            <Button label="Join" icon="chatbubble-ellipses-outline" onPress={onJoin} loading={busy} />
          </>
        ) : (
          <>
            <Text variant="small" style={styles.text}>
              Claim the request in the inbox to reply
            </Text>
            <Link href="/inbox" asChild>
              <Button label="Go to the inbox" variant="secondary" icon="mail-open-outline" />
            </Link>
          </>
        )}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { paddingVertical: spacing.md, paddingHorizontal: spacing.lg, borderTopWidth: 1 },
  column: {
    maxWidth: MAX_CONTENT_WIDTH,
    width: '100%',
    alignSelf: 'center',
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.md,
  },
  text: { flexShrink: 1, flexGrow: 1, flexBasis: 220 },
});
