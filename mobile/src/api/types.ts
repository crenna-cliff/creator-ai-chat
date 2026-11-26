export type Role = 'fan' | 'creator' | 'team';
export type AuthorType = 'fan' | 'ai' | 'creator' | 'team';
export type ReplyStatus = 'idle' | 'pending' | 'failed';

export type RequestStatus = 'queued' | 'claimed' | 'answered';

export interface User {
  id: number;
  name: string;
  handle: string;
  role: Role;
  avatar_url?: string | null;
  ai_paused?: boolean | null;
  demo_fixture_enabled: boolean;
}

export interface ConversationSummary {
  id: number;
  fan_name: string;
  fan_handle: string;
  creator_handle: string;
  creator_avatar_url?: string | null;
  reply_mode: 'ai' | 'human_only';
  updated_at: string | null;
  last_message?: { preview: string; author_type: AuthorType; created_at: string | null } | null;
  open_request_status?: 'queued' | 'claimed' | null;
}

export interface MyCreatorChat extends ConversationSummary {
  creator_name: string;
}

export interface LinkCard {
  card_id: string;
  title: string;
  description: string;
  link_label: string;
  url: string;
  destination_label: string;
  secondary: { link_label: string; url: string; destination_label: string } | null;
}

export type OfferState = 'issued' | 'accepted' | 'declined';

export interface Offer {
  id: number;
  message_id: number | null;
  state: OfferState;
  title: string;
  description: string;
  label: string;
  amount_cents: number;
  currency: string;
  price_label: string;
  unlock: { title: string; instructions: string; squares: string[] } | null;
}

export interface ShoppingCountryOption {
  code: string;
  name: string;
}

export interface DemoLocale {
  code: string;
  name: string;
}

export interface Routing {
  origin_country: string | null;
  origin_source: string | null;
  saved_shopping_country: string | null;
  shopping_countries: ShoppingCountryOption[];
  demo_fixture: boolean;
  locale: string;
  demo_locales: DemoLocale[];
}

export interface Message {
  id: number;
  author_type: AuthorType;
  author_label: string;
  author_name: string | null;
  body: string;
  client_request_id: string | null;
  created_at: string | null;
  request_id?: number | null;
  card?: LinkCard | null;
  offer_id?: number | null;
}

export interface ThreadRequest {
  id: number;
  status: RequestStatus;
  status_label: string;
  target_role: 'creator' | 'team';
  trigger_message_id: number;
}

export type JoinHint = 'creator_can_join' | 'claim_required';

export interface Viewer {
  can_reply: boolean;
  can_take_over: boolean;
  can_release: boolean;
  can_resume_ai: boolean;
  join_hint: JoinHint | null;
}

export interface Thread {
  conversation: {
    id: number;
    fan_name: string;
    fan_handle: string;
    creator_handle: string;
    creator_avatar_url?: string | null;
    reply_mode: 'ai' | 'human_only';
    ai_paused: boolean;
  };
  responder: { type: AuthorType | 'paused'; label: string; name: string | null };
  reply_status: ReplyStatus;
  requests: ThreadRequest[];
  offer: Offer | null;
  routing: Routing;
  viewer: Viewer;
  messages: Message[];
}

export type ReplyKind = 'answer' | 'detail';

export interface InboxContextMessage {
  id: number;
  author_type: AuthorType;
  author_label: string;
  author_name: string | null;
  body: string;
}

export interface InboxItem {
  id: number;
  status: RequestStatus;
  reason: string;
  reason_label: string;
  target_role: 'creator' | 'team';
  question: string | null;
  context: InboxContextMessage[];
  conversation: {
    id: number;
    fan_name: string;
    fan_handle: string;
    reply_mode: 'ai' | 'human_only';
    fan_requested_human_only: boolean;
  };
  assignee: { id: number; name: string } | null;
  mine: boolean;
  can_claim: boolean;
  queued_at: string;
  claimed_at: string | null;
  answered_at: string | null;
}

export interface Ratio {
  count: number;
  denominator: number;
  rate: number | null;
}

export interface Bucket {
  key: string;
  count: number;
}

export interface MetricsSnapshot {
  events: number;
  engaged_conversations: number;
  handoff: Ratio & { requests: number };
  offers: Ratio & { issued: number; accepted: number; declined: number; silent: number };
  shares: { total: number; by_market: Bucket[]; by_origin: Bucket[] };
  latency: { median_ms: number | null; samples: number };
  generation: Ratio & { successful: number; failed: number; routed_to_human: number; cancelled_by_pause: number };
}

export interface MetricsSource {
  source: 'live' | 'seeded';
  label: string;
  simulated: boolean;
  metrics: MetricsSnapshot;
}

export interface MetricsReport {
  sources: MetricsSource[];
}
