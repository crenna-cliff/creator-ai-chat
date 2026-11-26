import { useColorScheme } from 'react-native';

export interface Theme {
  background: string;
  surface: string;
  surfaceAlt: string;
  text: string;
  muted: string;
  border: string;
  borderStrong: string;
  primary: string;
  onPrimary: string;
  primarySoft: string;
  onPrimarySoft: string;
  danger: string;
  dangerSoft: string;
  success: string;
  successSoft: string;
  warning: string;
  bubbleFan: string;
  onBubbleFan: string;
  bubbleAi: string;
  bubbleCreator: string;
  bubbleTeam: string;
  onBubble: string;
}

export const light: Theme = {
  background: '#ffffff',
  surface: '#ffffff',
  surfaceAlt: '#f1f5f9',
  text: '#0f172a',
  muted: '#475569',
  border: '#e2e8f0',
  borderStrong: '#64748b',
  primary: '#4338ca',
  onPrimary: '#ffffff',
  primarySoft: '#e0e7ff',
  onPrimarySoft: '#312e81',
  danger: '#b91c1c',
  dangerSoft: '#fee2e2',
  success: '#047857',
  successSoft: '#d1fae5',
  warning: '#92400e',
  bubbleFan: '#4338ca',
  onBubbleFan: '#ffffff',
  bubbleAi: '#f1f5f9',
  bubbleCreator: '#fce7f3',
  bubbleTeam: '#d1fae5',
  onBubble: '#0f172a',
};

export const dark: Theme = {
  background: '#0b1020',
  surface: '#131a2e',
  surfaceAlt: '#1e293b',
  text: '#f1f5f9',
  muted: '#cbd5e1',
  border: '#334155',
  borderStrong: '#94a3b8',
  primary: '#a5b4fc',
  onPrimary: '#0b1020',
  primarySoft: '#312e81',
  onPrimarySoft: '#e0e7ff',
  danger: '#fca5a5',
  dangerSoft: '#7f1d1d',
  success: '#6ee7b7',
  successSoft: '#064e3b',
  warning: '#fcd34d',
  bubbleFan: '#4f46e5',
  onBubbleFan: '#ffffff',
  bubbleAi: '#1e293b',
  bubbleCreator: '#831843',
  bubbleTeam: '#064e3b',
  onBubble: '#f1f5f9',
};

export const avatarPalette = {
  onAvatar: '#ffffff',
  creator: '#9d174d',
  team: '#047857',
  fans: ['#4338ca', '#0f766e', '#a21caf', '#b45309', '#1d4ed8', '#15803d', '#6d28d9', '#0e7490'],
} as const;

export function useTheme(): Theme {
  return useColorScheme() === 'dark' ? dark : light;
}

export const spacing = { xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32 } as const;

export const radius = { sm: 8, md: 12, lg: 16, pill: 999 } as const;

export const MIN_TARGET = 44;

export const MAX_CONTENT_WIDTH = 720;

export const type = {
  title: { fontSize: 22, lineHeight: 28, fontWeight: '700' },
  heading: { fontSize: 18, lineHeight: 24, fontWeight: '700' },
  subheading: { fontSize: 16, lineHeight: 22, fontWeight: '700' },
  body: { fontSize: 16, lineHeight: 22, fontWeight: '400' },
  bodyStrong: { fontSize: 16, lineHeight: 22, fontWeight: '600' },
  small: { fontSize: 14, lineHeight: 20, fontWeight: '400' },
  smallStrong: { fontSize: 14, lineHeight: 20, fontWeight: '700' },
  caption: { fontSize: 12, lineHeight: 16, fontWeight: '400' },
  captionStrong: { fontSize: 12, lineHeight: 16, fontWeight: '700' },
  metric: { fontSize: 28, lineHeight: 34, fontWeight: '700' },
} as const;

export type TypeVariant = keyof typeof type;
