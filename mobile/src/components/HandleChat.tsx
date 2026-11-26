import { useQuery } from '@tanstack/react-query';

import { getConversationByHandle } from '@/api/chat';
import { ApiError } from '@/api/client';
import type { Role } from '@/api/types';
import { deviceLocale } from '@/chat/locale';
import { ErrorState } from '@/ui/ErrorState';
import { SkeletonList } from '@/ui/Skeleton';

import { ChatScreen } from './ChatScreen';
import { NotFoundScreen } from './NotFoundScreen';

const UNKNOWN_HANDLE = [404, 422];

interface Props {
  handle: string;
  viewerRole: Role;
}

export function HandleChat({ handle, viewerRole }: Props) {
  const conversation = useQuery({
    queryKey: ['conversation', viewerRole, handle],
    queryFn: () => getConversationByHandle(handle, viewerRole === 'fan' ? deviceLocale() : undefined),
    retry: false,
  });

  if (conversation.data) {
    return <ChatScreen conversationId={conversation.data.id} viewerRole={viewerRole} />;
  }
  if (conversation.error instanceof ApiError && UNKNOWN_HANDLE.includes(conversation.error.status)) {
    return <NotFoundScreen />;
  }
  if (conversation.isError) {
    return <ErrorState message="This chat could not be loaded." onRetry={() => void conversation.refetch()} retrying={conversation.isFetching} />;
  }
  return <SkeletonList rows={3} label="Opening the chat" />;
}
