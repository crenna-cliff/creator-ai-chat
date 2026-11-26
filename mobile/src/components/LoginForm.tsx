import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';

import { Button } from '@/ui/Button';
import { Text } from '@/ui/Text';
import { MIN_TARGET, radius, spacing, type, useTheme } from '@/ui/tokens';

interface Props {
  onSubmit: (email: string, password: string) => void;
  error: string | null;
  busy: boolean;
}

export function LoginForm({ onSubmit, error, busy }: Props) {
  const theme = useTheme();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const field = [styles.input, type.body, { borderColor: theme.borderStrong, color: theme.text, backgroundColor: theme.surface }];

  return (
    <View style={styles.container}>
      <View style={[styles.logo, { backgroundColor: theme.primarySoft }]}>
        <Ionicons name="chatbubbles" size={28} color={theme.onPrimarySoft} />
      </View>
      <Text accessibilityRole="header" aria-level={1} variant="title">
        CreatorChat Chatter
      </Text>
      <Text tone="muted">Sign in to chat with Nova. Replies are written by an AI assistant.</Text>
      <TextInput
        accessibilityLabel="Email"
        style={field}
        value={email}
        onChangeText={setEmail}
        autoCapitalize="none"
        autoComplete="email"
        keyboardType="email-address"
        placeholder="Email"
        placeholderTextColor={theme.muted}
      />
      <TextInput
        accessibilityLabel="Password"
        style={field}
        value={password}
        onChangeText={setPassword}
        secureTextEntry
        autoComplete="current-password"
        onSubmitEditing={() => onSubmit(email, password)}
        placeholder="Password"
        placeholderTextColor={theme.muted}
      />
      {error ? (
        <Text accessibilityRole="alert" variant="small" tone="danger">
          {error}
        </Text>
      ) : null}
      <Button label="Sign in" text={busy ? 'Signing in…' : 'Sign in'} loading={busy} alignSelf="stretch" onPress={() => onSubmit(email, password)} />
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, justifyContent: 'center', padding: spacing.xl, gap: spacing.md, maxWidth: 420, width: '100%', alignSelf: 'center' },
  logo: { width: 56, height: 56, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center' },
  input: { minHeight: MIN_TARGET, borderWidth: 1, borderRadius: radius.sm, paddingHorizontal: spacing.md },
});
