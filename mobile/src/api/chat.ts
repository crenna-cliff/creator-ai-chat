import { Platform } from 'react-native';

import { ApiError, apiJson } from './client';
import { clearToken, getToken, isNative, saveToken } from './token';
import type { ConversationSummary, InboxItem, Message, MetricsReport, MyCreatorChat, Offer, ReplyKind, Thread, User } from './types';

interface Wrapped<T> {
  data: T;
}

export async function getMe(): Promise<User | null> {
  if (isNative() && !(await getToken())) {
    return null;
  }
  try {
    return (await apiJson<Wrapped<User>>('/api/me')).data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      if (isNative()) {
        await clearToken();
      }
      return null;
    }
    throw error;
  }
}

export async function login(email: string, password: string): Promise<User> {
  if (isNative()) {
    const body = JSON.stringify({ email, password, device_name: `${Platform.OS} app` });
    const { data, token } = await apiJson<Wrapped<User> & { token: string }>('/api/login/token', { method: 'POST', body });
    await saveToken(token);
    return data;
  }
  const body = JSON.stringify({ email, password });
  return (await apiJson<Wrapped<User>>('/api/login', { method: 'POST', body })).data;
}

export async function logout(): Promise<void> {
  try {
    await apiJson<void>('/api/logout', { method: 'POST' });
  } finally {
    if (isNative()) {
      await clearToken();
    }
  }
}

export async function startConversation(locale: string): Promise<ConversationSummary> {
  const body = JSON.stringify({ locale });
  return (await apiJson<Wrapped<ConversationSummary>>('/api/conversations', { method: 'POST', body })).data;
}

export async function getConversationByHandle(handle: string, locale?: string): Promise<ConversationSummary> {
  const query = locale ? `?locale=${encodeURIComponent(locale)}` : '';
  return (await apiJson<Wrapped<ConversationSummary>>(`/api/conversations/by-handle/${encodeURIComponent(handle)}${query}`)).data;
}

export async function listConversations(): Promise<ConversationSummary[]> {
  return (await apiJson<Wrapped<ConversationSummary[]>>('/api/conversations')).data;
}

export async function listMyCreators(): Promise<MyCreatorChat[]> {
  return (await apiJson<Wrapped<MyCreatorChat[]>>('/api/me/creators')).data;
}

export async function getThread(conversationId: number, after?: number): Promise<Thread> {
  const query = after ? `?after=${after}` : '';
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}${query}`)).data;
}

export async function sendMessage(conversationId: number, body: string, clientRequestId: string): Promise<Message> {
  const payload = JSON.stringify({ body, client_request_id: clientRequestId });
  return (await apiJson<Wrapped<Message>>(`/api/threads/${conversationId}/messages`, { method: 'POST', body: payload }))
    .data;
}

export async function retryReply(conversationId: number): Promise<Thread> {
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}/retry`, { method: 'POST' })).data;
}

export async function getInbox(): Promise<InboxItem[]> {
  return (await apiJson<Wrapped<InboxItem[]>>('/api/inbox')).data;
}

export async function claimRequest(requestId: number): Promise<InboxItem> {
  return (await apiJson<Wrapped<InboxItem>>(`/api/handoffs/${requestId}/claim`, { method: 'POST' })).data;
}

export async function replyToRequest(requestId: number, body: string, kind: ReplyKind): Promise<Message> {
  const payload = JSON.stringify({ body, kind });
  return (await apiJson<Wrapped<Message>>(`/api/handoffs/${requestId}/reply`, { method: 'POST', body: payload })).data;
}

export async function answerRequest(requestId: number): Promise<InboxItem> {
  return (await apiJson<Wrapped<InboxItem>>(`/api/handoffs/${requestId}/answer`, { method: 'POST' })).data;
}

export async function takeOverChat(conversationId: number): Promise<Thread> {
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}/takeover`, { method: 'POST' })).data;
}

export async function releaseChat(conversationId: number): Promise<Thread> {
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}/release`, { method: 'POST' })).data;
}

export async function resumeAiReplies(conversationId: number): Promise<Thread> {
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}/resume-ai`, { method: 'POST' })).data;
}

export async function setAiPaused(paused: boolean): Promise<User> {
  const body = JSON.stringify({ paused });
  return (await apiJson<Wrapped<User>>('/api/creator/ai-pause', { method: 'PUT', body })).data;
}

export async function decideOffer(offerId: number, decision: 'accept' | 'decline'): Promise<Offer> {
  return (await apiJson<Wrapped<Offer>>(`/api/offers/${offerId}/${decision}`, { method: 'POST' })).data;
}

export async function saveShoppingCountry(conversationId: number, country: string | null): Promise<Thread> {
  const body = JSON.stringify({ shopping_country: country });
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}/shopping-country`, { method: 'PUT', body })).data;
}

export async function setDemoLocation(conversationId: number, country: string | null, locale?: string): Promise<Thread> {
  const body = JSON.stringify(locale === undefined ? { country } : { country, locale });
  return (await apiJson<Wrapped<Thread>>(`/api/threads/${conversationId}/demo-location`, { method: 'PUT', body })).data;
}

export async function getMetrics(): Promise<MetricsReport> {
  return (await apiJson<Wrapped<MetricsReport>>('/api/metrics')).data;
}
