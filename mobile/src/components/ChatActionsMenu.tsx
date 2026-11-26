import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';

import type { Viewer } from '@/api/types';
import { Text } from '@/ui/Text';
import { MIN_TARGET, radius, spacing, useTheme } from '@/ui/tokens';

interface Props {
  viewer: Viewer;
  busy: boolean;
  onTakeOver: () => void;
  onRelease: () => void;
  onResumeAi: () => void;
}

function MenuItem({ label, onPress, disabled }: { label: string; onPress: () => void; disabled: boolean }) {
  return (
    <Pressable accessibilityRole="menuitem" accessibilityLabel={label} onPress={onPress} disabled={disabled} style={styles.item}>
      <Text variant="bodyStrong">{label}</Text>
    </Pressable>
  );
}

export function ChatActionsMenu({ viewer, busy, onTakeOver, onRelease, onResumeAi }: Props) {
  const theme = useTheme();
  const [open, setOpen] = useState(false);

  const canTakeOver = viewer.can_take_over && viewer.join_hint === null;

  if (!canTakeOver && !viewer.can_release && !viewer.can_resume_ai) {
    return null;
  }

  const choose = (action: () => void) => () => {
    setOpen(false);
    action();
  };

  return (
    <View style={styles.container}>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel="Chat actions"
        accessibilityState={{ expanded: open }}
        onPress={() => setOpen((value) => !value)}
        style={styles.trigger}
      >
        <Ionicons name="ellipsis-vertical" size={22} color={theme.primary} />
      </Pressable>
      {open ? (
        <View accessibilityRole="menu" style={[styles.menu, { backgroundColor: theme.surface, borderColor: theme.border }]}>
          {canTakeOver ? <MenuItem label="Take over this chat" onPress={choose(onTakeOver)} disabled={busy} /> : null}
          {viewer.can_release ? <MenuItem label="Hand back to AI" onPress={choose(onRelease)} disabled={busy} /> : null}
          {viewer.can_resume_ai ? <MenuItem label="Switch back to AI replies" onPress={choose(onResumeAi)} disabled={busy} /> : null}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { zIndex: 10 },
  trigger: { width: MIN_TARGET, height: MIN_TARGET, alignItems: 'center', justifyContent: 'center' },
  menu: {
    position: 'absolute',
    top: MIN_TARGET,
    right: 0,
    minWidth: 240,
    borderRadius: radius.sm,
    borderWidth: 1,
    overflow: 'hidden',
    elevation: 6,
    shadowColor: '#000',
    shadowOpacity: 0.2,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 2 },
  },
  item: { minHeight: MIN_TARGET, justifyContent: 'center', paddingHorizontal: spacing.lg },
});
