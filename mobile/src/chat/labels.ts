import type { Message, Role, Thread } from '@/api/types';

export const DISCLOSURE = 'Replies are written by Nova’s AI. Nova can join this chat.';

export function responderStatus(responder: Thread['responder']): string {
  if (responder.type === 'paused') {
    return responder.label;
  }
  const who = responder.name && responder.name !== responder.label ? `${responder.label} · ${responder.name}` : responder.label;
  return `${who} is replying`;
}

export function authorLabel(message: Message, viewerRole: Role, thread: Thread): string {
  switch (message.author_type) {
    case 'fan':
      return viewerRole === 'fan' ? 'You' : thread.conversation.fan_name;
    case 'team':
      return message.author_name ? `${message.author_label} · ${message.author_name}` : message.author_label;
    default:
      return message.author_label;
  }
}

export function mergeThread(previous: Thread | undefined, next: Thread): Thread {
  if (!previous) {
    return next;
  }
  const known = new Set(previous.messages.map((message) => message.id));
  const added = next.messages.filter((message) => !known.has(message.id));
  return { ...next, messages: [...previous.messages, ...added] };
}
