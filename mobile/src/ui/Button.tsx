import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, type PressableProps } from 'react-native';

import { Text } from './Text';
import { MIN_TARGET, radius, spacing, useTheme } from './tokens';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger';

interface Props extends Omit<PressableProps, 'children' | 'style'> {
  label: string;
  text?: string;
  variant?: Variant;
  icon?: keyof typeof Ionicons.glyphMap;
  loading?: boolean;
  alignSelf?: 'flex-start' | 'stretch';
}

export function Button({ label, text, variant = 'primary', icon, loading = false, disabled, alignSelf = 'flex-start', onPress, ...rest }: Props) {
  const theme = useTheme();
  const [pressed, setPressed] = useState(false);
  const off = disabled === true || loading;
  const filled = variant === 'primary';
  const foreground = filled ? theme.onPrimary : variant === 'danger' ? theme.danger : theme.primary;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: off, busy: loading }}
      disabled={off}
      onPress={onPress}
      onPressIn={() => setPressed(true)}
      onPressOut={() => setPressed(false)}
      {...rest}
      style={StyleSheet.flatten([
        styles.base,
        { alignSelf },
        filled ? { backgroundColor: theme.primary } : null,
        variant === 'secondary' ? { borderWidth: 1, borderColor: theme.primary } : null,
        variant === 'danger' ? { borderWidth: 1, borderColor: theme.danger } : null,
        off ? styles.off : null,
        pressed ? styles.pressed : null,
      ])}
    >
      {loading ? <ActivityIndicator size="small" color={foreground} /> : icon ? <Ionicons name={icon} size={18} color={foreground} /> : null}
      <Text variant="smallStrong" style={{ color: foreground }}>
        {text ?? label}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  base: {
    minHeight: MIN_TARGET,
    minWidth: MIN_TARGET,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.lg,
    borderRadius: radius.sm,
  },
  off: { opacity: 0.55 },
  pressed: { opacity: 0.8 },
});
