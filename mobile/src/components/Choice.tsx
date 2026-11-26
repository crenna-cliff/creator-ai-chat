import { Ionicons } from '@expo/vector-icons';
import { Pressable, StyleSheet, View } from 'react-native';

import { Text } from '@/ui/Text';
import { MIN_TARGET, radius, spacing, useTheme } from '@/ui/tokens';

interface Props {
  label: string;
  text?: string;
  selected: boolean;
  onPress: () => void;
  disabled?: boolean;
}

export function Choice({ label, text, selected, onPress, disabled = false }: Props) {
  const theme = useTheme();

  return (
    <Pressable
      accessibilityRole="radio"
      accessibilityLabel={label}
      accessibilityState={{ checked: selected, selected, disabled }}
      disabled={disabled}
      onPress={onPress}
      style={[
        styles.row,
        { borderColor: selected ? theme.primary : theme.border, backgroundColor: selected ? theme.primarySoft : theme.surface },
        disabled ? styles.disabled : null,
      ]}
    >
      <Text variant={selected ? 'bodyStrong' : 'body'} style={[styles.text, { color: selected ? theme.onPrimarySoft : theme.text }]}>
        {text ?? label}
      </Text>
      <View style={styles.mark}>
        {selected ? <Ionicons name="checkmark" size={20} color={theme.onPrimarySoft} accessibilityElementsHidden importantForAccessibility="no" /> : null}
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: {
    minHeight: MIN_TARGET,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingHorizontal: spacing.md,
    borderRadius: radius.sm,
    borderWidth: 1,
  },
  text: { flex: 1 },
  mark: { width: 20, alignItems: 'center' },
  disabled: { opacity: 0.6 },
});
