import { Ionicons } from '@expo/vector-icons';
import { StyleSheet, View } from 'react-native';

import { Text } from './Text';
import { radius, spacing, useTheme } from './tokens';

export type ChipTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

interface Props {
  label: string;
  tone?: ChipTone;
  icon?: keyof typeof Ionicons.glyphMap;
  testID?: string;
  accessibilityLabel?: string;
}

export function Chip({ label, tone = 'neutral', icon, testID, accessibilityLabel }: Props) {
  const theme = useTheme();
  const colours = {
    neutral: { background: theme.surfaceAlt, foreground: theme.text },
    primary: { background: theme.primarySoft, foreground: theme.onPrimarySoft },
    success: { background: theme.successSoft, foreground: theme.success },
    warning: { background: theme.surfaceAlt, foreground: theme.warning },
    danger: { background: theme.dangerSoft, foreground: theme.danger },
  }[tone];

  return (
    <View
      accessible
      accessibilityRole="text"
      accessibilityLabel={accessibilityLabel ?? label}
      style={[styles.chip, { backgroundColor: colours.background }]}
      testID={testID}
    >
      {icon ? <Ionicons name={icon} size={12} color={colours.foreground} /> : null}
      <Text variant="captionStrong" style={{ color: colours.foreground }}>
        {label}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  chip: {
    alignSelf: 'flex-start',
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    paddingVertical: 2,
    paddingHorizontal: spacing.sm,
    borderRadius: radius.pill,
  },
});
