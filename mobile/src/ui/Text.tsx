import { Text as NativeText, type TextProps } from 'react-native';

import { type TypeVariant, type Theme, type } from './tokens';
import { useTheme } from './tokens';

export type Tone = 'default' | 'muted' | 'primary' | 'onPrimary' | 'danger' | 'success' | 'warning';

interface Props extends TextProps {
  variant?: TypeVariant;
  tone?: Tone;
}

const TONES: Record<Tone, keyof Theme> = {
  default: 'text',
  muted: 'muted',
  primary: 'primary',
  onPrimary: 'onPrimary',
  danger: 'danger',
  success: 'success',
  warning: 'warning',
};

export function Text({ variant = 'body', tone = 'default', style, ...rest }: Props) {
  const theme = useTheme();

  return <NativeText {...rest} style={[type[variant], { color: theme[TONES[tone]] }, style]} />;
}
