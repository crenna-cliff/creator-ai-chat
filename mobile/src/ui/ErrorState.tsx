import { Ionicons } from '@expo/vector-icons';
import { StyleSheet, View } from 'react-native';

import { Button } from './Button';
import { Text } from './Text';
import { spacing, useTheme } from './tokens';

interface Props {
  message: string;
  onRetry?: () => void;
  retrying?: boolean;
}

export function ErrorState({ message, onRetry, retrying = false }: Props) {
  const theme = useTheme();

  return (
    <View style={styles.box}>
      <Ionicons name="alert-circle-outline" size={36} color={theme.danger} accessibilityElementsHidden importantForAccessibility="no" />
      <Text accessibilityRole="alert" variant="bodyStrong" tone="danger" style={styles.message}>
        {message}
      </Text>
      {onRetry ? <Button label="Try again" variant="secondary" loading={retrying} onPress={onRetry} /> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { alignItems: 'center', gap: spacing.md, padding: spacing.xxl },
  message: { textAlign: 'center' },
});
