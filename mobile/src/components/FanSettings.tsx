import { useQuery } from '@tanstack/react-query';

import { getThread } from '@/api/chat';
import type { User } from '@/api/types';
import { Text } from '@/ui/Text';
import type { ToastTone } from '@/ui/Toast';

import { DemoTools } from './DemoTools';
import { ShoppingRegionSettings } from './ShoppingRegionSettings';

interface Props {
  user: User;
  conversationId: number | undefined;
  failed: boolean;
  onSaved: (message: string, tone?: ToastTone) => void;
}

export function FanSettings({ user, conversationId, failed, onSaved }: Props) {
  const thread = useQuery({
    queryKey: ['settings-thread', conversationId],
    queryFn: () => getThread(conversationId ?? 0),
    enabled: conversationId !== undefined,
  });

  if (failed || thread.isError) {
    return (
      <Text accessibilityRole="alert" tone="danger">
        Your settings could not be loaded.
      </Text>
    );
  }
  if (conversationId === undefined || !thread.data) {
    return <Text accessibilityRole="text">Loading your settings…</Text>;
  }

  const { routing } = thread.data;

  return (
    <>
      <ShoppingRegionSettings conversationId={conversationId} routing={routing} onSaved={onSaved} />
      {user.demo_fixture_enabled && routing.demo_fixture ? <DemoTools conversationId={conversationId} routing={routing} /> : null}
    </>
  );
}
