import { Ionicons } from '@expo/vector-icons';
import { Link, type Href } from 'expo-router';
import type { ReactNode } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';

import { Text } from './Text';
import { MAX_CONTENT_WIDTH, MIN_TARGET, spacing, useTheme } from './tokens';

interface Props {
  title: string;
  subtitle?: string;
  back?: { href: Href; label: string } | null;
  leading?: ReactNode;
  trailing?: ReactNode;
  footer?: ReactNode;
}

export function ScreenHeader({ title, subtitle, back = null, leading = null, trailing = null, footer = null }: Props) {
  const theme = useTheme();

  return (
    <View style={[styles.bar, { borderBottomColor: theme.border, backgroundColor: theme.surface }]}>
      <View style={styles.inner}>
        {back ? (
          <Link href={back.href} asChild>
            <Pressable accessibilityRole="link" accessibilityLabel={back.label} style={styles.back}>
              <Ionicons name="chevron-back" size={24} color={theme.primary} />
            </Pressable>
          </Link>
        ) : null}
        {leading}
        <View style={styles.titles}>
          <Text accessibilityRole="header" aria-level={1} variant="heading" numberOfLines={1}>
            {title}
          </Text>
          {subtitle ? (
            <Text variant="small" tone="muted" numberOfLines={2}>
              {subtitle}
            </Text>
          ) : null}
        </View>
        {trailing}
      </View>
      {footer ? <View style={styles.footer}>{footer}</View> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  bar: { borderBottomWidth: 1 },
  inner: {
    minHeight: 56,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.xs,
    maxWidth: MAX_CONTENT_WIDTH + 2 * spacing.lg,
    width: '100%',
    alignSelf: 'center',
  },
  back: { width: MIN_TARGET, height: MIN_TARGET, alignItems: 'center', justifyContent: 'center', marginLeft: -spacing.sm },
  footer: { maxWidth: MAX_CONTENT_WIDTH + 2 * spacing.lg, width: '100%', alignSelf: 'center', paddingHorizontal: spacing.md, paddingBottom: spacing.sm },
  titles: { flex: 1, minWidth: 0 },
});
