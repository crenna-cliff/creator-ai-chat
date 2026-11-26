import { avatarPalette, dark, light, MIN_TARGET, type Theme } from '../tokens';

function channel(value: number): number {
  const v = value / 255;
  return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
}

function luminance(hex: string): number {
  const n = parseInt(hex.slice(1), 16);
  return 0.2126 * channel((n >> 16) & 255) + 0.7152 * channel((n >> 8) & 255) + 0.0722 * channel(n & 255);
}

export function contrast(a: string, b: string): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return ((hi ?? 0) + 0.05) / ((lo ?? 0) + 0.05);
}

const TEXT_PAIRS: [keyof Theme, keyof Theme][] = [
  ['text', 'background'],
  ['text', 'surface'],
  ['text', 'surfaceAlt'],
  ['muted', 'background'],
  ['muted', 'surface'],
  ['muted', 'surfaceAlt'],
  ['primary', 'background'],
  ['primary', 'surface'],
  ['onPrimary', 'primary'],
  ['onPrimarySoft', 'primarySoft'],
  ['danger', 'background'],
  ['danger', 'surface'],
  ['danger', 'dangerSoft'],
  ['success', 'background'],
  ['success', 'successSoft'],
  ['warning', 'surfaceAlt'],
  ['warning', 'background'],
  ['onBubbleFan', 'bubbleFan'],
  ['onBubble', 'bubbleAi'],
  ['onBubble', 'bubbleCreator'],
  ['onBubble', 'bubbleTeam'],
];

describe.each([
  ['light', light],
  ['dark', dark],
] as const)('%s theme', (_name, theme) => {
  it.each(TEXT_PAIRS)('keeps %s on %s at 4.5:1 or better (WCAG 2.2 AA)', (foreground, background) => {
    expect(contrast(theme[foreground], theme[background])).toBeGreaterThanOrEqual(4.5);
  });

  it('keeps control borders at 3:1 against the page', () => {
    expect(contrast(theme.borderStrong, theme.background)).toBeGreaterThanOrEqual(3);
    expect(contrast(theme.borderStrong, theme.surface)).toBeGreaterThanOrEqual(3);
  });
});

describe('avatar palette', () => {
  const colours = [avatarPalette.creator, avatarPalette.team, ...avatarPalette.fans];

  it.each(colours)('keeps white initials on %s at 4.5:1 or better (WCAG 2.2 AA)', (colour) => {
    expect(contrast(avatarPalette.onAvatar, colour)).toBeGreaterThanOrEqual(4.5);
  });

  it('keeps the Nova and team colours out of the fan palette, so a fan never looks like her', () => {
    expect(avatarPalette.fans).not.toContain(avatarPalette.creator);
    expect(avatarPalette.fans).not.toContain(avatarPalette.team);
  });
});

describe('touch targets', () => {
  it('is 44pt', () => {
    expect(MIN_TARGET).toBe(44);
  });
});
