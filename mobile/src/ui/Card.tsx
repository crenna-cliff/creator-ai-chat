import type { ReactNode } from 'react';
import { StyleSheet, View, type ViewProps } from 'react-native';

import { radius, spacing, useTheme } from './tokens';

interface Props extends ViewProps {
  children: ReactNode;
  tone?: 'default' | 'alt' | 'dashed';
}

export function Card({ children, tone = 'default', style, ...rest }: Props) {
  const theme = useTheme();

  return (
    <View
      {...rest}
      style={[
        styles.card,
        { backgroundColor: tone === 'alt' ? theme.surfaceAlt : theme.surface, borderColor: tone === 'dashed' ? theme.borderStrong : theme.border },
        tone === 'dashed' ? styles.dashed : null,
        style,
      ]}
    >
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, borderRadius: radius.md, padding: spacing.md, gap: spacing.sm },
  dashed: { borderStyle: 'dashed' },
});
