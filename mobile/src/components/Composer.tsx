import { Ionicons } from '@expo/vector-icons';
import { useEffect, useRef, type ComponentRef } from 'react';
import { Platform, Pressable, StyleSheet, TextInput, View } from 'react-native';

import { Text } from '@/ui/Text';
import { MAX_CONTENT_WIDTH, MIN_TARGET, spacing, type, useTheme } from '@/ui/tokens';

const MAX_LINES = 4;
const INPUT_PADDING = 10;
const MAX_INPUT_HEIGHT = INPUT_PADDING * 2 + MAX_LINES * type.body.lineHeight + 2;

interface GrowingNode {
  style: { height: string };
  scrollHeight: number;
}

interface Props {
  value: string;
  onChangeText: (text: string) => void;
  onSubmit: () => void;
  error: string | null;
  label: string;
}

export function Composer({ value, onChangeText, onSubmit, error, label }: Props) {
  const theme = useTheme();
  const empty = value.trim().length === 0;
  const input = useRef<ComponentRef<typeof TextInput>>(null);

  useEffect(() => {
    if (Platform.OS !== 'web') {
      return;
    }
    const node = input.current as unknown as GrowingNode | null;
    if (node) {
      node.style.height = 'auto';
      node.style.height = `${Math.min(Math.max(node.scrollHeight + 2, MIN_TARGET), MAX_INPUT_HEIGHT)}px`;
    }
  }, [value]);

  return (
    <View style={[styles.container, { borderTopColor: theme.border, backgroundColor: theme.surface }]}>
      <View style={styles.column}>
        {error ? (
          <Text accessibilityRole="alert" variant="small" tone="danger" style={styles.error}>
            {error}
          </Text>
        ) : null}
        <View style={styles.row}>
          <TextInput
            ref={input}
            accessibilityLabel={label}
            style={[styles.input, type.body, { borderColor: theme.borderStrong, color: theme.text, backgroundColor: theme.background }]}
            value={value}
            onChangeText={onChangeText}
            placeholder="Write a message"
            placeholderTextColor={theme.muted}
            multiline
            numberOfLines={1}
            maxLength={2000}
          />
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Send message"
            disabled={empty}
            onPress={onSubmit}
            style={[styles.send, { backgroundColor: theme.primary }, empty ? styles.sendOff : null]}
          >
            <Ionicons name="send" size={20} color={theme.onPrimary} />
          </Pressable>
        </View>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { paddingVertical: spacing.sm, paddingHorizontal: spacing.lg, borderTopWidth: 1 },
  column: { maxWidth: MAX_CONTENT_WIDTH, width: '100%', alignSelf: 'center' },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  input: {
    flex: 1,
    minHeight: MIN_TARGET,
    maxHeight: MAX_INPUT_HEIGHT,
    borderWidth: 1,
    borderRadius: MIN_TARGET / 2,
    paddingHorizontal: spacing.lg,
    paddingVertical: INPUT_PADDING,
  },
  send: { width: MIN_TARGET, height: MIN_TARGET, borderRadius: MIN_TARGET / 2, alignItems: 'center', justifyContent: 'center' },
  sendOff: { opacity: 0.5 },
  error: { marginBottom: spacing.sm },
});
