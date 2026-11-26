import { Link } from 'expo-router';
import { StyleSheet, View } from 'react-native';

import { Button } from '@/ui/Button';
import { Text } from '@/ui/Text';
import { spacing } from '@/ui/tokens';

export function NotFoundScreen() {
  return (
    <View style={styles.container}>
      <Text accessibilityRole="header" aria-level={1} variant="title">
        Page not found
      </Text>
      <Text tone="muted">There is nothing at this address, or you do not have access to it.</Text>
      <Link href="/" asChild>
        <Button label="Go to the start page" />
      </Link>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, justifyContent: 'center', padding: spacing.xl, gap: spacing.md, maxWidth: 420, width: '100%', alignSelf: 'center' },
});
