import { useQuery } from '@tanstack/react-query';
import { ScrollView, StyleSheet, View } from 'react-native';

import { startConversation } from '@/api/chat';
import type { User } from '@/api/types';
import { creatorPath, displayHandle } from '@/chat/handles';
import { deviceLocale } from '@/chat/locale';
import { ScreenHeader } from '@/ui/ScreenHeader';
import { Text } from '@/ui/Text';
import { useToast } from '@/ui/Toast';
import { MAX_CONTENT_WIDTH, spacing } from '@/ui/tokens';

import { AiRepliesSetting } from './AiRepliesSetting';
import { FanSettings } from './FanSettings';
import { SignOutButton } from './SignOutButton';

export function SettingsScreen({ user }: { user: User }) {
  const { toast, show } = useToast();
  const isFan = user.role === 'fan';
  const conversation = useQuery({
    queryKey: ['my-conversation'],
    queryFn: () => startConversation(deviceLocale()),
    enabled: isFan,
  });
  const back = isFan
    ? { href: conversation.data ? creatorPath(conversation.data.creator_handle) : ('/' as const), label: 'Back to the chat' }
    : null;

  return (
    <View style={styles.screen}>
      <ScreenHeader title="Settings" back={back} />
      <ScrollView contentContainerStyle={styles.container}>
        <Text variant="small" tone="muted">
          Signed in as {user.name} ({displayHandle(user.handle)})
        </Text>
        {isFan ? <FanSettings user={user} conversationId={conversation.data?.id} failed={conversation.isError} onSaved={show} /> : null}
        {user.role === 'creator' ? <AiRepliesSetting user={user} onSaved={show} /> : null}
        <SignOutButton />
      </ScrollView>
      {toast}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1 },
  container: { padding: spacing.lg, gap: spacing.xl, maxWidth: MAX_CONTENT_WIDTH, width: '100%', alignSelf: 'center' },
});
