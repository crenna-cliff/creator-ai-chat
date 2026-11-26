import { useEffect, useState } from 'react';
import { Animated, StyleSheet, View } from 'react-native';

import { Avatar } from '@/ui/Avatar';
import { Text } from '@/ui/Text';
import { radius, spacing, useTheme } from '@/ui/tokens';

function Dot({ delay }: { delay: number }) {
  const theme = useTheme();
  const [opacity] = useState(() => new Animated.Value(0.3));

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.delay(delay),
        Animated.timing(opacity, { toValue: 1, duration: 350, useNativeDriver: true }),
        Animated.timing(opacity, { toValue: 0.3, duration: 350, useNativeDriver: true }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [delay, opacity]);

  return <Animated.View style={[styles.dot, { opacity, backgroundColor: theme.muted }]} />;
}

interface Props {
  label: string;
  own: boolean;
}

export function TypingIndicator({ label, own }: Props) {
  const theme = useTheme();

  return (
    <View style={[styles.row, own ? styles.rowOwn : null]} testID="typing-indicator">
      {own ? null : <Avatar name={label} kind="ai" size={32} />}
      <View style={[styles.bubble, { backgroundColor: theme.bubbleAi }]}>
        <View style={styles.dots} accessibilityElementsHidden importantForAccessibility="no">
          <Dot delay={0} />
          <Dot delay={150} />
          <Dot delay={300} />
        </View>
        <Text variant="small" tone="muted">
          {label} is writing a reply…
        </Text>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'flex-end', gap: spacing.sm, paddingHorizontal: spacing.lg, paddingVertical: spacing.xs },
  rowOwn: { justifyContent: 'flex-end' },
  bubble: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, borderRadius: radius.md, paddingVertical: spacing.sm, paddingHorizontal: spacing.md, flexShrink: 1 },
  dots: { flexDirection: 'row', gap: 4 },
  dot: { width: 6, height: 6, borderRadius: 3 },
});
