import { Ionicons } from '@expo/vector-icons';
import { Link, type Href } from 'expo-router';
import { useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';

import { Text } from './Text';
import { MIN_TARGET, radius, spacing, useTheme } from './tokens';

interface Props {
  href: Href;
  label: string;
  title: string;
  subtitle?: string;
  detail?: string;
  leading?: ReactNode;
  trailing?: ReactNode;
}

export function ListItem({ href, label, title, subtitle, detail, leading, trailing }: Props) {
  const theme = useTheme();
  const [pressed, setPressed] = useState(false);

  return (
    <Link href={href} asChild>
      <Pressable
        accessibilityRole="link"
        accessibilityLabel={label}
        onPressIn={() => setPressed(true)}
        onPressOut={() => setPressed(false)}
        style={StyleSheet.flatten([styles.row, { backgroundColor: pressed ? theme.surfaceAlt : theme.surface, borderColor: theme.border }])}
      >
        {leading}
        <View style={styles.body}>
          <View style={styles.top}>
            <Text variant="bodyStrong" numberOfLines={1} style={styles.title}>
              {title}
            </Text>
            {detail ? (
              <Text variant="caption" tone="muted">
                {detail}
              </Text>
            ) : null}
          </View>
          {subtitle ? (
            <Text variant="small" tone="muted" numberOfLines={1}>
              {subtitle}
            </Text>
          ) : null}
        </View>
        {trailing}
        <Ionicons name="chevron-forward" size={18} color={theme.muted} />
      </Pressable>
    </Link>
  );
}

const styles = StyleSheet.create({
  row: {
    minHeight: MIN_TARGET + spacing.lg,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.md,
    borderWidth: 1,
    borderRadius: radius.md,
  },
  body: { flex: 1, minWidth: 0, gap: 2 },
  top: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', gap: spacing.sm },
  title: { flexShrink: 1 },
});
