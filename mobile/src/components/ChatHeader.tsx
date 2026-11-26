import { Ionicons } from '@expo/vector-icons';
import { Link } from 'expo-router';
import type { ReactNode } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';

import type { Role, Thread } from '@/api/types';
import { displayHandle } from '@/chat/handles';
import { DISCLOSURE, responderStatus } from '@/chat/labels';
import { Avatar } from '@/ui/Avatar';
import { ScreenHeader } from '@/ui/ScreenHeader';
import { Text } from '@/ui/Text';
import { MIN_TARGET, useTheme } from '@/ui/tokens';

interface Props {
  viewerRole: Role;
  responder: Thread['responder'] | null;
  fan?: { name: string; handle: string } | null;
  creatorAvatarUrl?: string | null;
  actions?: ReactNode;
}

function SettingsLink() {
  const theme = useTheme();

  return (
    <Link href="/settings" asChild>
      <Pressable accessibilityRole="link" accessibilityLabel="Settings" style={styles.icon}>
        <Ionicons name="settings-outline" size={24} color={theme.primary} />
      </Pressable>
    </Link>
  );
}

export function ChatHeader({ viewerRole, responder, fan = null, creatorAvatarUrl = null, actions = null }: Props) {
  const staff = viewerRole !== 'fan';
  const status = responder ? responderStatus(responder) : null;
  const caption = staff ? status : DISCLOSURE;

  const headerAvatar = staff ? (
    fan ? <Avatar name={fan.name} seed={fan.handle} size={36} testID="header-avatar" /> : null
  ) : (
    <Avatar name="Nova" kind="creator" size={36} imageUrl={creatorAvatarUrl} testID="header-avatar" />
  );

  return (
    <View style={styles.wrap}>
      <ScreenHeader
        title={staff && fan ? fan.name : 'Nova'}
        subtitle={staff && fan ? displayHandle(fan.handle) : (status ?? undefined)}
        back={staff ? { href: '/fans', label: 'Back to all fans' } : { href: '/', label: 'Back to my chats' }}
        leading={headerAvatar}
        trailing={
          <>
            {actions}
            {staff ? null : <SettingsLink />}
          </>
        }
        footer={
          caption ? (
            <Text variant="caption" tone="muted" testID="disclosure-caption">
              {caption}
            </Text>
          ) : null
        }
      />
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { zIndex: 10 },
  icon: { width: MIN_TARGET, height: MIN_TARGET, alignItems: 'center', justifyContent: 'center' },
});
