import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Pressable, StyleSheet, View } from 'react-native';

import { setAiPaused } from '@/api/chat';
import type { User } from '@/api/types';
import { Text } from '@/ui/Text';
import type { ToastTone } from '@/ui/Toast';
import { MIN_TARGET, radius, spacing, useTheme } from '@/ui/tokens';

interface Props {
  user: User;
  onSaved: (message: string, tone?: ToastTone) => void;
}

export function AiRepliesSetting({ user, onSaved }: Props) {
  const theme = useTheme();
  const queryClient = useQueryClient();
  const paused = user.ai_paused === true;

  const toggle = useMutation({
    mutationFn: (next: boolean) => setAiPaused(next),
    onSuccess: (next) => {
      queryClient.setQueryData(['me'], next);
      onSaved(next.ai_paused === true ? 'AI replies paused.' : 'AI replies are on.');
    },
  });

  return (
    <View style={styles.section}>
      <Text accessibilityRole="header" aria-level={2} variant="heading">
        AI replies
      </Text>
      <Text variant="small" tone="muted">
        {paused
          ? 'AI replies are paused in every chat. Fans can still write, and you or the team reply.'
          : 'AI replies are on in every chat. Turn them off to pause the AI everywhere.'}
      </Text>
      <Pressable
        accessibilityRole="switch"
        accessibilityLabel="AI replies"
        accessibilityState={{ checked: !paused, disabled: toggle.isPending }}
        disabled={toggle.isPending}
        onPress={() => toggle.mutate(!paused)}
        style={[styles.button, { backgroundColor: paused ? theme.surfaceAlt : theme.primary, borderColor: paused ? theme.borderStrong : theme.primary }]}
      >
        <Text variant="smallStrong" style={{ color: paused ? theme.text : theme.onPrimary }}>
          {paused ? 'Paused. Turn AI replies on' : 'On. Pause AI replies'}
        </Text>
      </Pressable>
      {toggle.isError ? (
        <Text accessibilityRole="alert" variant="small" tone="danger">
          The setting could not be changed. Try again.
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  section: { gap: spacing.sm },
  button: {
    minHeight: MIN_TARGET,
    justifyContent: 'center',
    paddingHorizontal: spacing.lg,
    borderRadius: radius.sm,
    borderWidth: 1,
    alignSelf: 'flex-start',
  },
});
