import { Ionicons } from '@expo/vector-icons';
import { useCallback, useEffect, useRef, useState, type ReactElement } from 'react';
import { StyleSheet, View } from 'react-native';

import { Text } from './Text';
import { MIN_TARGET, radius, spacing, useTheme } from './tokens';

export type ToastTone = 'success' | 'error';

interface ToastState {
  id: number;
  message: string;
  tone: ToastTone;
}

const VISIBLE_MS = 4000;

function ToastBubble({ message, tone }: { message: string; tone: ToastTone }) {
  const theme = useTheme();
  const error = tone === 'error';

  return (
    <View style={[styles.bubble, { backgroundColor: error ? theme.dangerSoft : theme.successSoft }]} testID="toast">
      <Ionicons
        name={error ? 'alert-circle' : 'checkmark-circle'}
        size={20}
        color={error ? theme.danger : theme.success}
        accessibilityElementsHidden
        importantForAccessibility="no"
      />
      <Text variant="smallStrong" style={{ color: error ? theme.danger : theme.success, flexShrink: 1 }}>
        {message}
      </Text>
    </View>
  );
}

export function useToast(): { toast: ReactElement; show: (message: string, tone?: ToastTone) => void } {
  const [current, setCurrent] = useState<ToastState | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(
    () => () => {
      if (timer.current) {
        clearTimeout(timer.current);
      }
    },
    [],
  );

  const show = useCallback((message: string, tone: ToastTone = 'success') => {
    if (timer.current) {
      clearTimeout(timer.current);
    }
    setCurrent((previous) => ({ id: (previous?.id ?? 0) + 1, message, tone }));
    timer.current = setTimeout(() => setCurrent(null), VISIBLE_MS);
  }, []);

  const toast = (
    <View style={styles.region} testID="toast-region" pointerEvents="none" role="status" aria-live="polite" aria-atomic>
      {current ? <ToastBubble key={current.id} message={current.message} tone={current.tone} /> : null}
    </View>
  );

  return { toast, show };
}

const styles = StyleSheet.create({
  region: { position: 'absolute', left: 0, right: 0, bottom: spacing.lg, alignItems: 'center', paddingHorizontal: spacing.lg },
  bubble: {
    minHeight: MIN_TARGET,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.lg,
    borderRadius: radius.md,
    maxWidth: 480,
  },
});
